<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\InitializationService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class InitializeQms extends Command
{
    protected $signature = 'qms:initialize {--email= : E-mel pentadbir pertama} {--name= : Nama pentadbir pertama}';

    protected $description = 'Sediakan pentadbir pertama dan kaunter/jujukan yang belum wujud tanpa menetapkan semula data';

    public function handle(InitializationService $initialization): int
    {
        $account = null;
        if (! User::query()->where('role', 'admin')->exists()) {
            if (! $this->input->isInteractive()) {
                $this->error('Pentadbir pertama memerlukan nama dan e-mel MOE yang diluluskan.');

                return self::FAILURE;
            }
            $account = [
                'name' => $this->option('name') ?: $this->ask('Nama pentadbir'),
                'email' => $this->option('email') ?: $this->ask('E-mel pentadbir'),
            ];
        }
        try {
            $created = $initialization->initialize($account);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        }
        $this->info($created ? 'Pentadbir pertama berjaya diwujudkan.' : 'Akaun pentadbir sedia ada dikekalkan.');
        $this->info('Kaunter dan jujukan yang belum wujud telah disediakan. Data operasi dikekalkan.');

        return self::SUCCESS;
    }
}
