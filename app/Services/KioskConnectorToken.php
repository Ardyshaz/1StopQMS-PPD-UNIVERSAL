<?php

namespace App\Services;

use App\Models\SystemSetting;

class KioskConnectorToken
{
    private const HASH_KEY = 'kiosk_connector_token_hash';

    public function matches(?string $token): bool
    {
        $storedHash = SystemSetting::get(self::HASH_KEY);

        return is_string($token) && $token !== ''
            && is_string($storedHash) && preg_match('/^[a-f0-9]{64}$/', $storedHash) === 1
            && hash_equals($storedHash, hash('sha256', $token));
    }

    public function exists(): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', (string) SystemSetting::get(self::HASH_KEY)) === 1;
    }

    public function generate(): string
    {
        $token = bin2hex(random_bytes(32));
        SystemSetting::set(self::HASH_KEY, hash('sha256', $token));

        return $token;
    }
}
