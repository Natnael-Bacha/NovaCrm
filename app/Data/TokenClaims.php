<?php

namespace App\Data;

final readonly class TokenClaims
{
    public function __construct(
        public string $issuer,
        public string $audience,
        public int $subject,
        public string $jti,
        public string $family,
        public string $sid,
        public int $authAt,
    ) {}
}
