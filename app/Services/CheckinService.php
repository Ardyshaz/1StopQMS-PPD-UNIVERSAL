<?php

namespace App\Services;

use App\Models\CheckinToken;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CheckinService
{
    /** @return array{token: string, record: CheckinToken} */
    public function rotate(int $userId): array
    {
        $token = Str::random(48);
        $expiresAt = now()->addDay()->startOfDay();
        $record = DB::transaction(function () use ($token, $userId, $expiresAt): CheckinToken {
            CheckinToken::query()->whereNull('revoked_at')->update(['revoked_at' => now()]);

            return CheckinToken::query()->create([
                'token_hash' => hash('sha256', $token),
                'token_ciphertext' => Crypt::encryptString($token),
                'expires_at' => $expiresAt,
                'created_by' => $userId,
            ]);
        });

        return ['token' => $token, 'record' => $record];
    }

    public function findActive(string $token): ?CheckinToken
    {
        $record = CheckinToken::query()->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();

        return $record?->isActive() ? $record : null;
    }
}
