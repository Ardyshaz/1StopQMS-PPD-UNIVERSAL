<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\QueueEvent;
use App\Models\QueueTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CheckinService;
use App\Services\CounterCatalogue;
use App\Services\QueueService;
use App\Services\VisitorUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private QueueService $queues;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->setTime(12, 0));
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32)), 'qms.visitor_base_url' => 'http://192.168.1.50:8000']);
        app(CounterCatalogue::class)->initialize();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'pilot@test.local', 'password' => 'test-only-password', 'role' => 'admin']);
        $this->queues = app(QueueService::class);
    }

    private function ticket(string $status = 'WAITING', int $number = 1, array $attributes = []): QueueTicket
    {
        return QueueTicket::create($attributes + ['ticket_no' => 'A-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT),
            'counter_code' => 'A', 'service_type' => 'Lain-lain', 'status' => $status, 'visitor_token_hash' => hash('sha256', 'pilot-'.$number),
            'sequence_number' => $number, 'business_date' => today()->toDateString()]);
    }

    private function samples(): void
    {
        foreach ([4, 6, 8] as $i => $duration) {
            $this->ticket('COMPLETED', 100 + $i, ['created_at' => now()->subHours(4), 'called_at' => now()->subHour(),
                'serving_at' => now()->subMinutes(30 + $duration), 'completed_at' => now()->subMinutes(30)]);
        }
    }

    public function test_estimate_uses_service_duration_and_active_progress_instead_of_historical_wait(): void
    {
        $this->samples();
        $this->ticket('SERVING', 1, ['serving_at' => now()->subMinutes(3)]);
        $this->ticket('WAITING', 2);
        $target = $this->ticket('WAITING', 3);
        $this->getJson('/queue/pilot-3/state')->assertOk()->assertJsonPath('ahead', 1)
            ->assertJsonPath('estimate.range', [5, 13])->assertJsonPath('estimate.samples', 3);
        $this->get('/queue/pilot-3')->assertOk()->assertSee('5–13')->assertSee('data-status-estimate', false);
        $this->assertSame(1, $this->queues->waitingAhead($target));
    }

    public function test_insufficient_data_pauses_and_overdue_service_have_explicit_estimates(): void
    {
        $this->ticket();
        $this->getJson('/queue/pilot-1/state')->assertJsonPath('estimate.range', null)->assertJsonPath('estimate.samples', 0);
        $this->samples();
        Counter::findOrFail('A')->update(['status' => 'PAUSED']);
        $response = $this->getJson('/queue/pilot-1/state')->assertJsonPath('estimate.range', null)->assertJsonPath('counter_status', 'Sedang Rehat');
        $this->assertStringContainsString('ditangguh', $response->json('estimate.reason'));
        Counter::findOrFail('A')->update(['status' => 'OPEN']);
        $this->ticket('SERVING', 2, ['serving_at' => now()->subHour()]);
        $this->getJson('/queue/pilot-1/state')->assertJsonPath('estimate.range', [0, 1]);
    }

    public function test_old_samples_are_excluded_and_order_uses_issue_date_then_sequence_then_id(): void
    {
        $old = $this->ticket('WAITING', 8, ['business_date' => today()->subDay()->toDateString()]);
        $first = $this->ticket('WAITING', 1);
        $target = $this->ticket('WAITING', 2);
        $this->ticket('COMPLETED', 100, ['serving_at' => now()->subDays(8)->subMinutes(5), 'completed_at' => now()->subDays(8)]);
        $this->getJson('/queue/pilot-2/state')->assertJsonPath('ahead', 2)->assertJsonPath('estimate.samples', 0);
        $this->assertSame([$old->id, $first->id, $target->id], $this->queues->waiting('A')->modelKeys());
        $this->assertSame(0, $this->queues->waitingAhead($old->fresh()));
    }

    public function test_recall_preserves_first_call_timestamp_but_creates_fresh_audit_event(): void
    {
        $ticket = $this->queues->createTicket('A', 'Lain-lain', Str::random(64), $this->admin->id);
        $called = $this->queues->next('A', $this->admin->id, $ticket->id, 'WAITING', 0);
        $original = $called->called_at->toIso8601String();
        $this->travel(5)->minutes();
        $recalled = $this->queues->act($called, 'recall', $this->admin->id, 'CALLED', $called->version);
        $this->assertSame($original, $recalled->called_at->toIso8601String());
        $this->assertSame(now()->toIso8601String(), QueueEvent::where('event_type', 'ticket_recalled')->firstOrFail()->created_at->toIso8601String());
        $this->assertSame($called->version + 1, $recalled->version);
    }

    public function test_disabled_intake_rejects_stale_forms_but_drains_queue_and_reuses_existing_submission(): void
    {
        $qr = app(CheckinService::class)->rotate($this->admin->id);
        $form = $this->get('/checkin/'.$qr['token'])->assertOk();
        $token = Str::random(64);
        $ticket = $this->queues->createTicket('A', 'Lain-lain', $token, $this->admin->id);
        Counter::findOrFail('A')->update(['accepting_tickets' => false]);
        $this->postJson('/checkin/'.$qr['token'].'/ticket', ['counter' => 'A', 'service_type' => 'Lain-lain', 'submission_key' => $form->viewData('submissionKey')])
            ->assertUnprocessable()->assertJsonValidationErrors('counter');
        $this->actingAs($this->admin)->postJson('/admin/ticket', ['counter' => 'A', 'service_type' => 'Lain-lain'])->assertUnprocessable();
        $this->assertSame($ticket->id, $this->queues->createTicket('A', 'Lain-lain', $token, $this->admin->id)->id);
        $called = $this->queues->next('A', $this->admin->id, $ticket->id, 'WAITING', 0);
        $serving = $this->queues->act($called, 'serving', $this->admin->id, 'CALLED', $called->version);
        $this->assertSame('COMPLETED', $this->queues->act($serving, 'complete', $this->admin->id, 'SERVING', $serving->version)->status);
        $this->assertSame(1, DailySequence::findOrFail('A')->last_number);
    }

    public function test_hidden_tv_counter_does_not_affect_intake_or_operation_and_has_no_tv_calls(): void
    {
        Counter::findOrFail('A')->update(['tv_visible' => false]);
        $ticket = $this->queues->createTicket('A', 'Lain-lain', Str::random(64), $this->admin->id);
        $this->queues->next('A', $this->admin->id, $ticket->id, 'WAITING', 0);
        $state = $this->getJson('/display/state')->assertOk();
        $this->assertArrayNotHasKey('A', $state->json('counters'));
        $this->assertArrayHasKey('B', $state->json('counters'));
        $this->getJson('/display/calls?after=0')->assertJsonCount(0, 'events');
        $this->actingAs($this->admin)->getJson('/kaunter/A/keadaan')->assertJsonPath('current.id', $ticket->id);
        Counter::findOrFail('B')->update(['tv_visible' => false]);
        $this->getJson('/display/state')->assertOk()->assertSee('"counters":{}', false);
    }

    public function test_upgrade_backfills_visibility_and_intake_without_resetting_existing_operation(): void
    {
        Counter::findOrFail('A')->update(['is_active' => false, 'name' => 'Nama Operasi']);
        DailySequence::findOrFail('B')->update(['last_number' => 75]);
        $ticket = $this->ticket();
        $migration = require database_path('migrations/2026_10_09_000001_separate_counter_intake_and_visibility.php');
        $migration->down();
        $migration->up();
        $a = Counter::findOrFail('A');
        $this->assertFalse($a->is_active);
        $this->assertFalse($a->accepting_tickets);
        $this->assertFalse($a->tv_visible);
        $this->assertSame('Nama Operasi', $a->name);
        $this->assertTrue(Counter::findOrFail('B')->tv_visible);
        $this->assertSame(75, DailySequence::findOrFail('B')->last_number);
        $this->assertSame($ticket->ticket_no, $ticket->fresh()->ticket_no);
        $this->assertSame($this->admin->password, $this->admin->fresh()->password);
    }

    public function test_qr_uses_configured_origin_and_not_host_header(): void
    {
        $qr = app(CheckinService::class)->rotate($this->admin->id);
        $response = $this->actingAs($this->admin)->get('http://attacker.invalid/admin')->assertOk();
        $this->assertSame('http://192.168.1.50:8000/checkin/'.$qr['token'], $response->viewData('activeUrl'));
        $response->assertSee('Pemilikan token QR sahaja tidak membuktikan kehadiran fizikal');
    }

    public function test_invalid_visitor_origin_suppresses_qr_and_loopback_warns(): void
    {
        app(CheckinService::class)->rotate($this->admin->id);
        foreach (['javascript:alert(1)', 'https://user:password@example.org', 'http://example.org/checkin', 'http://example.org?token=x'] as $invalid) {
            config(['qms.visitor_base_url' => $invalid]);
            $response = $this->actingAs($this->admin)->get('/admin')->assertOk();
            $this->assertNull($response->viewData('activeUrl'));
            $this->assertStringContainsString('VISITOR_BASE_URL', $response->viewData('qrWarning'));
        }
        foreach (['http://localhost:8000', 'http://127.0.0.2', 'http://[::1]', 'http://[::ffff:127.0.0.1]'] as $loopback) {
            config(['qms.visitor_base_url' => $loopback]);
            $this->assertStringContainsString('loopback', app(VisitorUrl::class)->warning());
        }
    }

    public function test_history_is_bounded_filterable_and_stats_do_not_follow_history_filters(): void
    {
        for ($i = 1; $i <= 55; $i++) {
            $this->ticket('WAITING', $i);
        }
        $this->ticket('COMPLETED', 99, ['business_date' => today()->subDay()->toDateString()]);
        $response = $this->actingAs($this->admin)->get('/admin')->assertOk();
        $this->assertSame(50, $response->viewData('tickets')->count());
        $this->assertSame(55, $response->viewData('tickets')->total());
        $this->assertSame(55, $response->viewData('stats')['waiting']);
        $response = $this->get('/admin?basis=business_date&date='.today()->subDay()->toDateString().'&status=COMPLETED&counter=A&service=Lain-lain')->assertOk();
        $this->assertSame(1, $response->viewData('tickets')->total());
        $this->assertSame(55, $response->viewData('stats')['total']);
        $this->get('/admin?date=not-a-date')->assertSessionHasErrors('date');
    }

    public function test_live_lists_and_query_counts_are_bounded_without_losing_total_count_or_snapshot(): void
    {
        for ($i = 1; $i <= 65; $i++) {
            $this->ticket('WAITING', $i);
        }
        SystemSetting::set('ticker_text', 'Snapshot pertama');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/display/state')->assertOk()->assertJsonCount(3, 'counters.A.next')->assertJsonPath('counters.A.waiting_count', 65);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $settingQueries = array_filter($queries, fn ($query) => str_contains($query['query'], 'system_settings'));
        $this->assertCount(1, $settingQueries);
        $this->assertLessThanOrEqual(20, count($queries));
        $this->actingAs($this->admin)->getJson('/kaunter/A/keadaan')->assertJsonCount(50, 'waiting')->assertJsonPath('waiting_count', 65)->assertJsonPath('waiting.0.id', 1);
        SystemSetting::set('ticker_text', 'Snapshot kedua');
        $this->getJson('/display/state')->assertJsonPath('settings.ticker_text', 'Snapshot kedua');
        $state = $this->getJson('/queue/pilot-65/state')->assertOk()->assertJsonPath('ahead', 64);
        $this->assertArrayNotHasKey('visitor_token_hash', $state->json('ticket'));
        $this->getJson('/queue/unknown/state')->assertNotFound();
    }
}
