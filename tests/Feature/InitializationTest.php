<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\QueueTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CounterCatalogue;
use App\Services\InitializationService;
use App\Services\QueueService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class InitializationTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $email = 'admin@initialization.test'): array
    {
        return ['name' => 'Pentadbir', 'email' => $email, 'password' => 'TestOnlySecure123!', 'password_confirmation' => 'TestOnlySecure123!'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('i', 32))]);
    }

    public function test_fresh_database_becomes_operational_with_an_approved_workspace_admin(): void
    {
        $this->assertTrue(app(InitializationService::class)->initialize($this->account()));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('counters', 2);
        $this->assertDatabaseCount('daily_sequences', 2);
        $admin = User::query()->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->workspace_access_enabled);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Daftar Kaunter Baharu')->assertDontSee('counter123');
        $ticket = app(QueueService::class)->createTicket('A', 'Lain-lain', Str::random(64), $admin->id);
        $this->assertSame('1001', $ticket->ticket_no);
    }

    public function test_first_admin_command_creates_workspace_admin_without_password_prompt(): void
    {
        $this->artisan('qms:initialize', ['--email' => 'admin@command.test', '--name' => 'Pentadbir'])
            ->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'admin@command.test', 'role' => 'admin', 'workspace_access_enabled' => true]);
    }

    public function test_noninteractive_fresh_initialization_refuses_default_credentials(): void
    {
        $this->artisan('qms:initialize', ['--no-interaction' => true])->assertFailed();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('counters', 0);
    }

    public function test_repeated_initialization_and_seeding_preserve_operational_data(): void
    {
        $initialization = app(InitializationService::class);
        $initialization->initialize($this->account());
        $admin = User::query()->firstOrFail();
        app(QueueService::class)->createTicket('A', 'Lain-lain', Str::random(64), $admin->id);
        Counter::query()->whereKey('A')->update(['name' => 'Nama Operasi', 'staff_name' => 'Petugas Operasi', 'status' => 'PAUSED', 'is_active' => false]);
        DailySequence::query()->whereKey('B')->update(['business_date' => today()->subDay()->toDateString(), 'last_number' => 75]);
        SystemSetting::set('ticker_text', 'Tetapan operasi');
        $before = [$admin->getAttributes(), Counter::query()->findOrFail('A')->getAttributes(), DailySequence::query()->findOrFail('B')->getAttributes(), QueueTicket::query()->firstOrFail()->getAttributes()];
        $this->assertFalse($initialization->initialize($this->account('other@initialization.test')));
        $this->seed(DatabaseSeeder::class);
        $this->artisan('qms:initialize', ['--no-interaction' => true])->assertSuccessful();
        $this->assertSame($before, [$admin->fresh()->getAttributes(), Counter::query()->findOrFail('A')->getAttributes(), DailySequence::query()->findOrFail('B')->getAttributes(), QueueTicket::query()->firstOrFail()->getAttributes()]);
        $this->assertSame('Tetapan operasi', SystemSetting::get('ticker_text'));
        $this->assertSame(1, (int) DailySequence::query()->findOrFail('A')->last_number);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('queue_events', 1);
    }

    public function test_missing_sequence_resumes_numbering_and_includes_additional_counters(): void
    {
        app(InitializationService::class)->initialize($this->account());
        $catalogue = app(CounterCatalogue::class);
        $catalogue->create(['code' => 'C', 'name' => 'Kaunter C', 'service_type' => 'Lain-lain']);
        $ticket = app(QueueService::class)->createTicket('C', 'Lain-lain', Str::random(64), User::query()->firstOrFail()->id);
        $ticket->update(['status' => 'COMPLETED', 'completed_at' => now()]);
        DailySequence::query()->whereKey('C')->delete();
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(1, (int) DailySequence::query()->findOrFail('C')->last_number);
        $next = app(QueueService::class)->createTicket('C', 'Lain-lain', Str::random(64), User::query()->firstOrFail()->id);
        $this->assertSame('C-002', $next->ticket_no);
    }

    public function test_operational_seed_creates_no_default_accounts(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('counters', 2);
        $this->assertDatabaseCount('daily_sequences', 2);
    }

    public function test_invalid_first_admin_rolls_back_everything(): void
    {
        $account = $this->account();
        unset($account['name']);
        try {
            app(InitializationService::class)->initialize($account);
            $this->fail('Missing administrator name was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name', $e->errors());
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('counters', 0);
        $this->assertDatabaseCount('daily_sequences', 0);
    }

    public function test_invalid_administrator_email_is_rejected_before_provisioning(): void
    {
        $account = $this->account();
        $account['email'] = 'not-an-email';
        try {
            app(InitializationService::class)->initialize($account);
            $this->fail('Invalid email was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('counters', 0);
        $this->assertDatabaseCount('daily_sequences', 0);
    }

    public function test_sequence_failure_rolls_back_admin_and_all_initial_counters(): void
    {
        DB::unprepared("CREATE TEMP TRIGGER fail_initial_sequence BEFORE INSERT ON daily_sequences WHEN NEW.counter_code = 'B' BEGIN SELECT RAISE(ABORT, 'initial sequence unavailable'); END");
        try {
            try {
                app(InitializationService::class)->initialize($this->account());
                $this->fail('Expected initialization failure.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('initial sequence unavailable', $e->getMessage());
            }
            $this->assertDatabaseCount('users', 0);
            $this->assertDatabaseCount('counters', 0);
            $this->assertDatabaseCount('daily_sequences', 0);
        } finally {
            DB::unprepared('DROP TRIGGER fail_initial_sequence');
        }
    }

    public function test_existing_nonadmin_email_cannot_be_promoted_or_reset(): void
    {
        $user = User::query()->create(['name' => 'Existing', 'email' => 'admin@initialization.test', 'role' => 'counter', 'counter_code' => 'A', 'password' => 'ExistingSecure123!']);
        $before = $user->fresh()->getAttributes();
        try {
            app(InitializationService::class)->initialize($this->account());
            $this->fail('Existing email was overwritten.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }
        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->assertDatabaseCount('counters', 0);
    }

    public function test_demo_seed_has_no_accounts_and_refuses_existing_installation(): void
    {
        $this->seed(DemoSeeder::class);
        $this->assertDatabaseCount('users', 0);
        $this->assertSame('Petugas Demo Rendah', Counter::query()->findOrFail('A')->staff_name);
        $before = Counter::query()->findOrFail('A')->getAttributes();
        try {
            $this->seed(DemoSeeder::class);
            $this->fail('Demo seeding overwrote an existing installation.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('data sedia ada', $e->getMessage());
        }
        $this->assertSame($before, Counter::query()->findOrFail('A')->getAttributes());
    }

    public function test_demo_seed_refuses_production_even_when_database_is_empty(): void
    {
        $this->app->instance('env', 'production');
        $this->expectException(RuntimeException::class);
        app(DemoSeeder::class)->run();
    }
}
