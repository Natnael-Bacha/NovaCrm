<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'user_id',
    'family_id',
    'type',
    'jti',
    'token_hash',
    'expires_at',
    'revoked_at',
    'last_used_at',
])]

#[Hidden([
    'token_hash',
])]

final class AuthToken extends Model
{
    public const TYPE_ACCESS = 'access';

    public const TYPE_REFRESH = 'refresh';

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
        ];
    }
}
