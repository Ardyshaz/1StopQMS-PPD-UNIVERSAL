<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CheckinToken extends Model
{
    protected $fillable = ['token_hash', 'token_ciphertext', 'expires_at', 'created_by', 'revoked_at', 'use_count', 'last_used_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_used_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
