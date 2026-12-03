<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\QueueEvent;
use App\Models\QueueTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BackupService;
use App\Services\CheckinService;
use App\Services\InitializationService;
use App\Services\QueueService;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class BackupRecoveryTest extends TestCase
{
    private string $directory;

    private BackupService $backups;

    private string $password = 'TestOnlyBackupPassphrase2026!';

    private string $envContent;

    private string $visitorToken;

    private array $qr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'qms-recovery-'.Str::random(20);
        File::makeDirectory($this->directory, 0700);
        File::makeDirectory($this->directory.'/media', 0700);
        touch($this->directory.'/source.sqlite');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => $this->directory.'/source.sqlite',
            'app.key' => 'base64:'.base64_encode(str_repeat('r', 32))]);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        app(InitializationService::class)->initialize(['name' => 'Admin Recovery', 'email' => 'recovery@test.local',
            'password' => 'TestOnlySecure123!', 'password_confirmation' => 'TestOnlySecure123!']);
        $this->visitorToken = Str::random(64);
        app(QueueService::class)->createTicket('A', 'Lain-lain', $this->visitorToken, User::firstOrFail()->id);
        DailySequence::findOrFail('B')->update(['last_number' => 75]);
        Counter::findOrFail('B')->update(['accepting_tickets' => false, 'tv_visible' => false]);
        SystemSetting::set('ticker_text', 'Makluman pemulihan');
        $this->qr = app(CheckinService::class)->rotate(User::firstOrFail()->id);
        file_put_contents($this->directory.'/media/poster.txt', 'private media fixture');
        file_put_contents($this->directory.'/credential.json', '{"private_key":"test-only-fake-key"}');
        $this->envContent = 'APP_KEY='.config('app.key')."\nAPP_URL=http://192.168.1.50\nDB_DATABASE=C:/production/queue.sqlite\nDB_CONNECTION=sqlite\nAZURE_SPEECH_KEY=test-only-provider-key\nGOOGLE_APPLICATION_CREDENTIALS=storage/keys/gcp-tts.json\n";
        file_put_contents($this->directory.'/source.env', $this->envContent);
        $this->backups = app(BackupService::class);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if (isset($this->directory) && str_starts_with(basename($this->directory), 'qms-recovery-') && realpath(dirname($this->directory)) === realpath(sys_get_temp_dir())) {
            File::deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    private function backup(): string
    {
        return $this->backups->backup($this->directory.'/source.sqlite', $this->directory.'/media', $this->directory.'/source.env',
            $this->directory.'/bundle', $this->password, [$this->directory.'/credential.json']);
    }

    private function rejected(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected non-destructive rejection.');
        } catch (RuntimeException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
    }

    public function test_backup_restore_in_separate_environment_preserves_numbers_accounts_settings_media_and_keys(): void
    {
        $ticketBefore = QueueTicket::firstOrFail()->getAttributes();
        $bundle = $this->backup();
        $encrypted = file_get_contents($bundle.'/configuration.enc');
        $this->assertStringNotContainsString(config('app.key'), $encrypted);
        $this->assertStringNotContainsString('test-only-provider-key', $encrypted);
        $this->assertStringNotContainsString('test-only-fake-key', $encrypted);
        $restored = $this->backups->restore($bundle, $this->directory.'/restored', $this->password);
        $restoredEnv = Dotenv::parse(file_get_contents($restored.'/.env'));
        $this->assertSame(config('app.key'), $restoredEnv['APP_KEY']);
        $this->assertSame(str_replace('\\', '/', $restored).'/database/database.sqlite', $restoredEnv['DB_DATABASE']);
        $this->assertSame('false', $restoredEnv['APP_DEBUG']);
        $this->assertSame('private media fixture', file_get_contents($restored.'/storage/app/private/poster.txt'));
        $this->assertSame('{"private_key":"test-only-fake-key"}', file_get_contents($restored.'/storage/keys/recovery-0.json'));
        config(['database.connections.sqlite.database' => $restored.'/database/database.sqlite']);
        DB::purge('sqlite');
        $this->assertSame('ok', DB::selectOne('PRAGMA integrity_check')->integrity_check);
        $this->assertSame($ticketBefore, QueueTicket::firstOrFail()->getAttributes());
        $this->assertSame(75, DailySequence::findOrFail('B')->last_number);
        $this->assertFalse(Counter::findOrFail('B')->accepting_tickets);
        $this->assertFalse(Counter::findOrFail('B')->tv_visible);
        $this->assertSame('Makluman pemulihan', SystemSetting::get('ticker_text'));
        $this->assertSame(1, QueueEvent::count());
        $this->assertNotEmpty(User::firstOrFail()->password);
        $this->assertTrue(User::firstOrFail()->workspace_access_enabled);
        $this->assertSame($this->qr['token'], Crypt::decryptString($this->qr['record']->fresh()->token_ciphertext));
        $this->get('/queue/'.$this->visitorToken)->assertOk()->assertSee('1001');
        $new = app(QueueService::class)->createTicket('A', 'Lain-lain', Str::random(64), User::firstOrFail()->id);
        $this->assertSame('1002', $new->ticket_no);
        $this->assertSame(2, DailySequence::findOrFail('A')->last_number);
        // Source environment remains unchanged by restored operations.
        $source = new \SQLite3($this->directory.'/source.sqlite', SQLITE3_OPEN_READONLY);
        $this->assertSame(1, $source->querySingle("SELECT last_number FROM daily_sequences WHERE counter_code = 'A'"));
        $source->close();
        $this->assertSame($this->envContent, file_get_contents($this->directory.'/source.env'));
    }

    public function test_wrong_password_tampering_and_existing_targets_fail_without_overwriting(): void
    {
        $bundle = $this->backup();
        $this->rejected(fn () => $this->backups->restore($bundle, $this->directory.'/wrong', 'wrong-password'));
        $this->assertDirectoryDoesNotExist($this->directory.'/wrong');
        File::makeDirectory($this->directory.'/occupied');
        file_put_contents($this->directory.'/occupied/keep.txt', 'keep');
        $this->rejected(fn () => $this->backups->restore($bundle, $this->directory.'/occupied', $this->password));
        $this->assertSame('keep', file_get_contents($this->directory.'/occupied/keep.txt'));
        file_put_contents($bundle.'/storage/app/private/poster.txt', 'tampered');
        $this->rejected(fn () => $this->backups->restore($bundle, $this->directory.'/tampered', $this->password));
        $this->assertDirectoryDoesNotExist($this->directory.'/tampered');
        $this->assertDatabaseCount('queue_tickets', 1);
    }

    public function test_backup_does_not_overwrite_and_restore_cannot_target_operational_workspace(): void
    {
        $bundle = $this->backup();
        $before = hash_file('sha256', $bundle.'/configuration.enc');
        $this->rejected(fn () => $this->backup());
        $this->assertSame($before, hash_file('sha256', $bundle.'/configuration.enc'));
        $this->rejected(fn () => $this->backups->restore($bundle, base_path('restore-must-not-be-created'), $this->password));
        $this->assertDirectoryDoesNotExist(base_path('restore-must-not-be-created'));
        $this->rejected(fn () => $this->backups->backup($this->directory.'/source.sqlite', $this->directory.'/media',
            $this->directory.'/source.env', $this->directory.'/media/nested-backup', $this->password));
        $this->assertDirectoryDoesNotExist($this->directory.'/media/nested-backup');
    }

    public function test_cli_refuses_unattended_backup_restore_and_backup_without_maintenance(): void
    {
        $this->artisan('qms:backup', ['output' => $this->directory.'/unattended', '--no-interaction' => true])->assertFailed();
        $this->artisan('qms:restore', ['bundle' => $this->directory, 'target' => $this->directory.'/unattended', '--no-interaction' => true])->assertFailed();
        $this->assertDirectoryDoesNotExist($this->directory.'/unattended');
    }
}
