<?php

namespace App\Services;

use App\Models\Counter;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InitializationService
{
    public function __construct(private CounterCatalogue $catalogue) {}

    public function initialize(?array $administrator = null): bool
    {
        return DB::transaction(function () use ($administrator): bool {
            $this->catalogue->lockForInitialization();
            $created = false;
            if (! User::query()->where('role', 'admin')->exists()) {
                $data = $this->validateAccount($administrator ?? []);
                User::query()->create($data + [
                    'password' => Str::random(64),
                    'role' => 'admin',
                    'counter_code' => null,
                    'workspace_access_enabled' => true,
                ]);
                $created = true;
            }
            $this->catalogue->initialize();

            return $created;
        }, 5);
    }

    public function createStaff(array $account, string $code): User
    {
        $code = $this->catalogue->normalizeCode($code);

        return DB::transaction(function () use ($account, $code): User {
            $this->catalogue->lockForInitialization();
            if (! Counter::query()->whereKey($code)->exists()) {
                throw ValidationException::withMessages(['counter' => 'Kaunter tidak wujud.']);
            }
            $email = strtolower(trim($account['email'] ?? ''));
            $existing = User::query()->where('email', $email)->first();
            if ($existing !== null) {
                if ($existing->role === 'counter' && $existing->counter_code === $code) {
                    return $existing;
                }
                throw ValidationException::withMessages(['email' => 'E-mel sudah digunakan oleh akaun lain.']);
            }
            $account['email'] = $email;
            $data = $this->validateAccount($account);

            return User::query()->create($data + [
                'password' => Str::random(64),
                'role' => 'counter',
                'counter_code' => $code,
                'workspace_access_enabled' => true,
            ]);
        }, 5);
    }

    private function validateAccount(array $account): array
    {
        if (isset($account['email']) && is_string($account['email'])) {
            $account['email'] = strtolower(trim($account['email']));
        }

        return Validator::make($account, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        ])->validate();
    }
}
