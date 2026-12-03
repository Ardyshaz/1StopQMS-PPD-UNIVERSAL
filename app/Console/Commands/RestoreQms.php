<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class RestoreQms extends Command
{
    protected $signature = 'qms:restore {bundle : Folder backup} {target : Folder pemulihan baharu dan berasingan}';

    protected $description = 'Pulihkan data dan kunci asal ke folder baharu tanpa migrasi, seeding atau reset nombor';

    public function handle(BackupService $backups): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Restore memerlukan prompt frasa laluan interaktif.');

            return self::FAILURE;
        }
        try {
            $backups->restore($this->argument('bundle'), $this->argument('target'), (string) $this->secret('Frasa laluan backup', false));
        } catch (\Throwable $e) {
            $this->error('Restore ditolak atau gagal. Sahkan frasa laluan, integriti backup dan folder sasaran baharu. Data operasi dikekalkan.');

            return self::FAILURE;
        }
        $this->info('Data dipulihkan ke folder berasingan. Salin kod versi sama; jangan jana APP_KEY atau seed. Sahkan URL dan uji sebelum cutover.');

        return self::SUCCESS;
    }
}
