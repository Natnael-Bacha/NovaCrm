<?php

namespace App\Data;

final readonly class RotatedTokenPair
{
    public function __construct(
        public int $userId,
        public string $family,
        public string $accessToken,
        public string $refreshToken,
        public int $authAt,
    ) {}
}
