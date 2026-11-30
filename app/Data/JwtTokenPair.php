<?php

namespace App\Data;

final readonly class JwtTokenPair
{
    public function __construct(
        public string $family,
        public string $accessToken,
        public string $refreshToken,
    ) {}
}
