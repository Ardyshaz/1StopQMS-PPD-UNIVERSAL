<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CounterCatalogue;
use App\Services\InitializationService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateQmsStaff extends Command
{
    protected $signature = 'qms:staff {email : E-mel petugas} {counter : Kod kaunter} {--name= : Nama petugas}';

    protected $description = 'Wujudkan akaun petugas untuk kaunter tanpa mengubah akaun sedia ada';

    public function handle(InitializationService $initialization, CounterCatalogue $catalogue): int
    {
        $email = strtolower(trim($this->argument('email')));
        $code = $catalogue->normalizeCode($this->argument('counter'));
        $existing = User::query()->where('email', $email)->first();
        $account = ['email' => $email];
        if ($existing === null) {
            if (! $catalogue->query()->whereKey($code)->exists()) {
                $this->error('Kaunter tidak wujud.');

                return self::FAILURE;
            }
            if (! $this->input->isInteractive()) {
                $this->error('Akaun baharu memerlukan nama petugas.');

                return self::FAILURE;
            }
            $account += [
                'name' => $this->option('name') ?: $this->ask('Nama petugas'),
            ];
        }
        try {
            $staff = $initialization->createStaff($account, $code);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        }
        $this->info($staff->wasRecentlyCreated ? 'Akaun petugas berjaya diwujudkan.' : 'Akaun petugas sedia ada dikekalkan.');

        return self::SUCCESS;
    }
}
