<?php

namespace App\Services;

use App\Data\JwtTokenPair;
use App\Data\RotatedTokenPair;
use App\Data\TokenClaims;
use App\Exceptions\InvalidJwtTokenException;
use App\Exceptions\ReusedRefreshTokenException;
use App\Models\AuthToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class JwtTokenService
{
    public function issuePair(User $user, string $sessionFingerprint, int $authAt): JwtTokenPair
    {
        return $this->issuePairForFamily($user, Str::random(40), $sessionFingerprint, $authAt);
    }

    public function claimsForActiveAccessToken(string $token, string $sessionFingerprint): ?TokenClaims
    {
        $claims = $this->parseClaims($token, AuthToken::TYPE_ACCESS);

        if (! hash_equals($claims->sid, hash('sha256', $sessionFingerprint))) {
            return null;
        }

        $record = AuthToken::query()
            ->where('jti', $claims->jti)
            ->where('user_id', $claims->subject)
            ->where('type', AuthToken::TYPE_ACCESS)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $record instanceof AuthToken) {
            return null;
        }

        if (! hash_equals($record->token_hash, hash('sha256', $token))) {
            return null;
        }

        if ($this->isPastAbsoluteTimeout($claims)) {
            $this->revokeFamily($claims->family);

            return null;
        }

        $record->forceFill(['last_used_at' => now()])->save();

        return $claims;
    }

    public function rotate(string $token, string $sessionFingerprint): RotatedTokenPair
    {
        $claims = $this->parseClaims($token, AuthToken::TYPE_REFRESH);

        if (! hash_equals($claims->sid, hash('sha256', $sessionFingerprint))) {
            throw new InvalidJwtTokenException('The token is not bound to this session.');
        }

        if ($this->isPastAbsoluteTimeout($claims)) {
            $this->revokeFamily($claims->family);

            throw new InvalidJwtTokenException('The session has expired.');
        }

        $user = User::query()->find($claims->subject);

        if (! $user instanceof User) {
            throw new InvalidJwtTokenException('The token subject is invalid.');
        }

        try {
            return DB::transaction(function () use ($token, $claims, $user, $sessionFingerprint): RotatedTokenPair {
                $record = AuthToken::query()
                    ->where('jti', $claims->jti)
                    ->where('user_id', $user->id)
                    ->where('type', AuthToken::TYPE_REFRESH)
                    ->lockForUpdate()
                    ->first();

                if (! $record instanceof AuthToken || $record->revoked_at !== null) {
                    throw new ReusedRefreshTokenException('The refresh token has already been used.');
                }

                if (CarbonImmutable::parse((string) $record->expires_at)->lessThanOrEqualTo(now())) {
                    throw new InvalidJwtTokenException('The refresh token has expired.');
                }

                if (! hash_equals($record->token_hash, hash('sha256', $token))) {
                    throw new ReusedRefreshTokenException('The refresh token has already been used.');
                }

                $record->forceFill(['revoked_at' => now()])->save();

                AuthToken::query()
                    ->where('family_id', $claims->family)
                    ->where('type', AuthToken::TYPE_ACCESS)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);

                $pair = $this->issuePairForFamily(
                    $user,
                    $claims->family,
                    $sessionFingerprint,
                    $claims->authAt,
                );

                return new RotatedTokenPair(
                    $user->id,
                    $pair->family,
                    $pair->accessToken,
                    $pair->refreshToken,
                    $claims->authAt,
                );
            });
        } catch (ReusedRefreshTokenException $exception) {
            $this->revokeFamily($claims->family);

            throw $exception;
        }
    }

    public function revokeFamily(string $family): void
    {
        AuthToken::query()
            ->where('family_id', $family)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function revokeFamiliesExceptForUser(int $userId, ?string $currentFamily): void
    {
        $query = AuthToken::query()
            ->where('user_id', $userId)
            ->whereNull('revoked_at');

        if ($currentFamily !== null && $currentFamily !== '') {
            $query->where('family_id', '!=', $currentFamily);
        }

        $query->update(['revoked_at' => now()]);
    }

    public function revokeAllForUser(int $userId): void
    {
        AuthToken::query()
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    private function issuePairForFamily(User $user, string $family, string $sessionFingerprint, int $authAt): JwtTokenPair
    {
        return new JwtTokenPair(
            $family,
            $this->issue($user, AuthToken::TYPE_ACCESS, $family, $sessionFingerprint, $authAt),
            $this->issue($user, AuthToken::TYPE_REFRESH, $family, $sessionFingerprint, $authAt),
        );
    }

    private function issue(User $user, string $type, string $family, string $sessionFingerprint, int $authAt): string
    {
        $now = time();
        $ttl = (int) config('auth_tokens.'.($type === AuthToken::TYPE_ACCESS ? 'access_ttl' : 'refresh_ttl'));
        $jti = (string) Str::uuid();

        $payload = [
            'iss' => (string) config('auth_tokens.issuer'),
            'aud' => (string) config('auth_tokens.audience'),
            'sub' => (string) $user->id,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $ttl,
            'jti' => $jti,
            'typ' => $type,
            'fam' => $family,
            'sid' => hash('sha256', $sessionFingerprint),
            'auth_at' => $authAt,
        ];

        $token = JWT::encode($payload, $this->secret(), 'HS256');

        AuthToken::query()->create([
            'user_id' => $user->id,
            'family_id' => $family,
            'type' => $type,
            'jti' => $jti,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addSeconds($ttl),
        ]);

        return $token;
    }

    private function parseClaims(string $token, string $expectedType): TokenClaims
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secret(), 'HS256'));
        } catch (Throwable $exception) {
            throw new InvalidJwtTokenException('The token is invalid.', 0, $exception);
        }

        $claims = (array) $decoded;

        if (($claims['iss'] ?? null) !== config('auth_tokens.issuer')) {
            throw new InvalidJwtTokenException('The token issuer is invalid.');
        }

        $audience = (string) config('auth_tokens.audience');

        if (! in_array($audience, (array) ($claims['aud'] ?? []), true)) {
            throw new InvalidJwtTokenException('The token audience is invalid.');
        }

        if (($claims['typ'] ?? null) !== $expectedType) {
            throw new InvalidJwtTokenException('The token type is invalid.');
        }

        foreach (['sub', 'jti', 'fam', 'sid', 'auth_at'] as $claim) {
            if (! array_key_exists($claim, $claims) || ! is_scalar($claims[$claim])) {
                throw new InvalidJwtTokenException('The token claims are invalid.');
            }
        }

        if (! ctype_digit((string) $claims['sub']) || (int) $claims['sub'] <= 0) {
            throw new InvalidJwtTokenException('The token subject is invalid.');
        }

        return new TokenClaims(
            (string) $claims['iss'],
            (string) $claims['aud'],
            (int) $claims['sub'],
            (string) $claims['jti'],
            (string) $claims['fam'],
            (string) $claims['sid'],
            (int) $claims['auth_at'],
        );
    }

    private function isPastAbsoluteTimeout(TokenClaims $claims): bool
    {
        if ($claims->authAt <= 0) {
            return true;
        }

        return $claims->authAt <= time() - ((int) config('auth_tokens.absolute_timeout') * 60);
    }

    private function secret(): string
    {
        $secret = (string) config('app.key');

        if ($secret === '') {
            throw new InvalidJwtTokenException('The application key is missing.');
        }

        return $secret;
    }
}
