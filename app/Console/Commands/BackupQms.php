<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Dotenv\Dotenv;
use Illuminate\Console\Command;

class BackupQms extends Command
{
    protected $signature = 'qms:backup {output : Folder backup baharu}';

    protected $description = 'Sandarkan SQLite dan media; enkripsi konfigurasi dengan frasa laluan berasingan';

    public function handle(BackupService $backups): int
    {
        if (! $this->input->isInteractive() || ! app()->isDownForMaintenance()) {
            $this->error('Jalankan php artisan down selepas semua petugas berhenti; backup memerlukan prompt frasa laluan interaktif.');

            return self::FAILURE;
        }
        if (config('database.default') !== 'sqlite' || app()->configurationIsCached()) {
            $this->error('Backup ini memerlukan SQLite dan config tidak dicache. Jalankan config:clear dalam mod penyelenggaraan.');

            return self::FAILURE;
        }
        $environment = Dotenv::parse(file_get_contents(app()->environmentFilePath()));
        foreach (['APP_KEY' => 'app.key', 'AZURE_SPEECH_KEY' => 'services.azure_speech.key', 'ELEVENLABS_API_KEY' => 'services.elevenlabs.api_key'] as $key => $setting) {
            if ((string) ($environment[$key] ?? '') !== (string) config($setting)) {
                $this->error('Konfigurasi runtime berbeza daripada fail environment. Sediakan sumber recovery lengkap sebelum backup.');

                return self::FAILURE;
            }
        }
        $password = $this->secret('Frasa laluan backup (minimum 16 aksara)', false);
        if ($password !== $this->secret('Sahkan frasa laluan backup', false)) {
            $this->error('Frasa laluan tidak sepadan.');

            return self::FAILURE;
        }
        $credentials = config('services.google_tts.credentials_path');
        if ($credentials && ! str_starts_with($credentials, '/') && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $credentials)) {
            $credentials = base_path($credentials);
        }
        try {
            $backups->backup(config('database.connections.sqlite.database'), storage_path('app/private'), app()->environmentFilePath(),
                $this->argument('output'), (string) $password, $credentials ? [$credentials] : []);
        } catch (\Throwable $e) {
            $this->error('Backup gagal. Semak sumber, ruang storan dan kebenaran; aplikasi kekal dalam penyelenggaraan.');

            return self::FAILURE;
        }
        $this->info('Backup disahkan. Lindungi folder dan simpan frasa laluan berasingan. Jalankan artisan up apabila selamat.');

        return self::SUCCESS;
    }
}
