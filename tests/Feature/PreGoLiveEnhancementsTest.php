<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\User;
use App\Services\CheckinService;
use App\Services\QueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PreGoLiveEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Counter::create(['code' => 'A', 'name' => 'Sekolah Rendah', 'service_type' => 'Sekolah Rendah', 'status' => 'OPEN', 'is_active' => true, 'accepting_tickets' => true, 'tv_visible' => true]);
        DailySequence::create(['counter_code' => 'A', 'business_date' => today()->toDateString(), 'last_number' => 0]);
        $this->admin = User::factory()->create(['role' => 'admin', 'workspace_access_enabled' => true]);
        $this->staff = User::factory()->create(['role' => 'counter', 'counter_code' => 'A', 'workspace_access_enabled' => true]);
    }

    public function test_counter_ajax_next_action_and_status_return_fresh_json_state(): void
    {
        $ticket = app(QueueService::class)->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $this->actingAs($this->staff);

        $next = $this->postJson('/kaunter/A/panggil', [
            'ticket_id' => $ticket->id,
            'expected_status' => 'WAITING',
            'expected_version' => $ticket->version,
        ]);
        $next->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('state.current.ticket_no', $ticket->ticket_no)
            ->assertJsonPath('state.current.status', 'CALLED');
        $this->assertNotNull($next->json('state.current.called_at'));

        $serving = $this->postJson('/kaunter/A/tindakan/serving', [
            'ticket_id' => $ticket->id,
            'expected_status' => 'CALLED',
            'expected_version' => $next->json('state.current.version'),
        ]);
        $serving->assertOk()
            ->assertJsonPath('state.current.status', 'SERVING');
        $this->assertNotNull($serving->json('state.current.serving_at'));

        $pause = $this->postJson('/kaunter/A/status', [
            'status' => 'PAUSED',
            'status_note' => 'Waktu Solat',
        ]);
        $pause->assertOk()
            ->assertJsonPath('state.counter.status', 'PAUSED')
            ->assertJsonPath('state.counter.status_note', 'Waktu Solat');
    }

    public function test_visitor_home_and_checkin_display_live_waiting_counts(): void
    {
        app(QueueService::class)->createTicket('A', 'Sekolah Rendah', Str::random(64));
        app(QueueService::class)->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $rotated = app(CheckinService::class)->rotate($this->admin->id);

        $this->get('/')->assertOk()->assertSee('Menunggu: 2 orang');
        $this->get('/checkin/'.$rotated['token'])->assertOk()->assertSee('Menunggu: 2 orang');
    }

    public function test_admin_stats_csv_export_and_qr_poster_work_and_enforce_admin_guard(): void
    {
        $ticket = app(QueueService::class)->createTicket('A', 'Sekolah Rendah', Str::random(64));
        app(CheckinService::class)->rotate($this->admin->id);

        $this->actingAs($this->staff)->get('/admin/stats')->assertForbidden();
        $this->actingAs($this->staff)->get('/admin/history/export')->assertForbidden();
        $this->actingAs($this->staff)->get('/admin/qr-poster')->assertForbidden();

        $this->actingAs($this->admin)->getJson('/admin/stats')
            ->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.waiting', 1);

        $csv = $this->actingAs($this->admin)->get('/admin/history/export?counter=A');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $content = $csv->streamedContent();
        $this->assertStringContainsString('Nombor Tiket', $content);
        $this->assertStringContainsString($ticket->ticket_no, $content);

        $this->actingAs($this->admin)->get('/admin/qr-poster')
            ->assertOk()
            ->assertSee('AMBIL NOMBOR GILIRAN')
            ->assertSee('data-qr-url=', false);
    }

    public function test_complete_and_next_atomically_completes_serving_and_calls_next_waiting(): void
    {
        $queues = app(QueueService::class);
        $first = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $second = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $called = $queues->next('A', $this->staff->id, $first->id, 'WAITING', $first->version);

        // Streamlined flow: complete & call next directly from CALLED without Mula Melayan
        $res = $this->actingAs($this->staff)->postJson('/kaunter/A/selesai-panggil', [
            'ticket_id' => $called->id,
            'expected_status' => 'CALLED',
            'expected_version' => $called->version,
        ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('state.current.ticket_no', $second->ticket_no)
            ->assertJsonPath('state.current.status', 'CALLED')
            ->assertJsonPath('state.waiting_count', 0);

        $doneFirst = $first->fresh();
        $this->assertSame('COMPLETED', $doneFirst->status);
        $this->assertNotNull($doneFirst->serving_at);
        $this->assertSame('CALLED', $second->fresh()->status);

        // Direct complete from CALLED also works without Mula Melayan
        $doneSecond = $this->actingAs($this->staff)->postJson('/kaunter/A/tindakan/complete', [
            'ticket_id' => $second->id,
            'expected_status' => 'CALLED',
            'expected_version' => $res->json('state.current.version'),
        ]);
        $doneSecond->assertOk()->assertJsonPath('state.current', null);
        $this->assertSame('COMPLETED', $second->fresh()->status);
        $this->assertNotNull($second->fresh()->serving_at);
    }

    public function test_transfer_moves_active_ticket_to_target_counter_and_audits_event(): void
    {
        Counter::create(['code' => 'B', 'name' => 'Sekolah Menengah', 'service_type' => 'Sekolah Menengah', 'status' => 'OPEN', 'is_active' => true, 'accepting_tickets' => true, 'tv_visible' => true]);
        DailySequence::create(['counter_code' => 'B', 'business_date' => today()->toDateString(), 'last_number' => 0]);

        $queues = app(QueueService::class);
        $ticket = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $called = $queues->next('A', $this->staff->id, $ticket->id, 'WAITING', $ticket->version);

        $res = $this->actingAs($this->staff)->postJson('/kaunter/A/pindah', [
            'ticket_id' => $called->id,
            'expected_status' => 'CALLED',
            'expected_version' => $called->version,
            'target_counter' => 'B',
        ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('state.current', null);

        $moved = $ticket->fresh();
        $this->assertSame('B', $moved->counter_code);
        $this->assertSame('WAITING', $moved->status);
        $this->assertDatabaseHas('queue_events', [
            'queue_ticket_id' => $moved->id,
            'event_type' => 'ticket_transferred',
        ]);
    }

    public function test_recall_skipped_returns_skipped_ticket_to_called_and_triggers_tv_call_event(): void
    {
        $queues = app(QueueService::class);
        $ticket = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $called = $queues->next('A', $this->staff->id, $ticket->id, 'WAITING', $ticket->version);
        $skipped = $queues->act($called, 'skip', $this->staff->id, 'CALLED', $called->version, 'A');

        $res = $this->actingAs($this->staff)->postJson('/kaunter/A/panggil-langkau', [
            'ticket_id' => $skipped->id,
            'expected_version' => $skipped->version,
        ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('state.current.ticket_no', $ticket->ticket_no)
            ->assertJsonPath('state.current.status', 'CALLED');

        $this->assertSame('CALLED', $ticket->fresh()->status);
        $this->assertDatabaseHas('queue_events', [
            'queue_ticket_id' => $ticket->id,
            'event_type' => 'ticket_recalled',
        ]);
    }

    public function test_admin_bulk_cancel_requires_confirmation_and_cancels_matching_tickets_with_audit(): void
    {
        $queues = app(QueueService::class);
        $t1 = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $t2 = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));

        $this->actingAs($this->staff)->post('/admin/tickets/bulk-cancel', [
            'reason' => 'UAT cleanup',
            'confirm_text' => 'BATAL',
        ])->assertForbidden();

        $this->actingAs($this->admin)->post('/admin/tickets/bulk-cancel', [
            'reason' => 'UAT cleanup',
            'confirm_text' => 'WRONG',
        ])->assertSessionHasErrors('confirm_text');
        $this->assertSame('WAITING', $t1->fresh()->status);

        $this->actingAs($this->admin)->post('/admin/tickets/bulk-cancel', [
            'counter' => 'A',
            'reason' => 'Bersihkan tiket ujian UAT',
            'confirm_text' => 'BATAL',
        ])->assertRedirect(route('admin').'#ticket-history');

        $this->assertSame('CANCELLED', $t1->fresh()->status);
        $this->assertSame('CANCELLED', $t2->fresh()->status);
        $this->assertDatabaseHas('queue_events', [
            'queue_ticket_id' => $t1->id,
            'event_type' => 'ticket_cancelled',
        ]);
    }

    public function test_counter_staff_can_clear_own_waiting_queue_only(): void
    {
        Counter::create(['code' => 'B', 'name' => 'Sekolah Menengah', 'service_type' => 'Sekolah Menengah', 'status' => 'OPEN', 'is_active' => true, 'accepting_tickets' => true, 'tv_visible' => true]);
        DailySequence::create(['counter_code' => 'B', 'business_date' => today()->toDateString(), 'last_number' => 0]);

        $queues = app(QueueService::class);
        $a1 = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $a2 = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $b1 = $queues->createTicket('B', 'Sekolah Menengah', Str::random(64));
        $queues->next('A', $this->staff->id, $a1->id, 'WAITING', $a1->version);

        $this->actingAs($this->staff)->postJson('/kaunter/B/kosongkan-menunggu')->assertForbidden();

        $res = $this->actingAs($this->staff)->postJson('/kaunter/A/kosongkan-menunggu');
        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('state.waiting_count', 0);

        $this->assertSame('CALLED', $a1->fresh()->status);
        $this->assertSame('CANCELLED', $a2->fresh()->status);
        $this->assertSame('WAITING', $b1->fresh()->status);
    }

    public function test_admin_analytics_json_and_pdf_report_work_with_date_filters(): void
    {
        $queues = app(QueueService::class);
        $t1 = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $called = $queues->next('A', $this->staff->id, $t1->id, 'WAITING', $t1->version);
        $queues->act($called, 'complete', $this->staff->id, 'CALLED', $called->version, 'A');
        $today = today()->toDateString();

        $this->actingAs($this->staff)->get('/admin/analytics')->assertForbidden();
        $this->actingAs($this->staff)->get('/admin/report/pdf')->assertForbidden();

        $this->actingAs($this->admin)->getJson("/admin/analytics?from={$today}&to={$today}&counter=A")
            ->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.completed', 1)
            ->assertJsonPath('summary.completion_rate', 100);

        $this->actingAs($this->admin)->get("/admin/report/pdf?from={$today}&to={$today}")
            ->assertOk()
            ->assertSee(strtoupper((string) config('qms.org_name')))
            ->assertSee('LAPORAN PRESTASI HARIAN SISTEM GILIRAN DIGITAL')
            ->assertSee('Laporan ini dijana secara automatik daripada Sistem Giliran Digital 1Stop QMS')
            ->assertSee('ppdku-crest-cropped.png');
    }

    public function test_staff_can_view_read_only_performance_and_history_reports(): void
    {
        Counter::create(['code' => 'B', 'name' => 'Sekolah Menengah', 'service_type' => 'Sekolah Menengah', 'status' => 'OPEN', 'is_active' => true, 'accepting_tickets' => true, 'tv_visible' => true]);
        DailySequence::create(['counter_code' => 'B', 'business_date' => today()->toDateString(), 'last_number' => 0]);

        $queues = app(QueueService::class);
        $a1 = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $b1 = $queues->createTicket('B', 'Sekolah Menengah', Str::random(64));
        $today = today()->toDateString();

        // Staff still blocked from /admin
        $this->actingAs($this->staff)->get('/admin')->assertForbidden();

        // Staff can view read-only /laporan with both counters, without admin cancel controls
        $this->actingAs($this->staff)->get('/laporan')
            ->assertOk()
            ->assertSee('Prestasi Kaunter')
            ->assertSee('Sejarah Giliran')
            ->assertSee($a1->ticket_no)
            ->assertSee($b1->ticket_no)
            ->assertDontSee('Batal Kelompok');

        $this->actingAs($this->staff)->getJson("/laporan/analytics?from={$today}&to={$today}")
            ->assertOk()
            ->assertJsonPath('summary.total', 2);

        $this->actingAs($this->staff)->get("/laporan/pdf?from={$today}&to={$today}")
            ->assertOk()
            ->assertSee(strtoupper((string) config('qms.org_name')))
            ->assertSee('Kembali ke Laporan');

        $csv = $this->actingAs($this->staff)->get("/laporan/export?date={$today}");
        $csv->assertOk();
        $this->assertStringContainsString($a1->ticket_no, $csv->streamedContent());
        $this->assertStringContainsString($b1->ticket_no, $csv->streamedContent());
    }

    public function test_kiosk_api_reports_closed_counters_and_blocks_issuing(): void
    {
        $token = app(\App\Services\KioskConnectorToken::class)->generate();
        Counter::query()->where('code', 'A')->update(['status' => 'CLOSED', 'status_note' => 'Tutup Hari Ini']);

        $this->withHeader('X-QMS-Kiosk-Token', $token)
            ->getJson('/api/kiosk/counters')
            ->assertOk()
            ->assertJsonPath('counters.A.available', false)
            ->assertJsonPath('counters.A.status', 'CLOSED');

        $this->withHeader('X-QMS-Kiosk-Token', $token)
            ->postJson('/api/kiosk/tickets', [
                'counter' => 'A',
                'request_id' => str_repeat('a', 64),
            ])
            ->assertStatus(422);
    }

    public function test_transfer_succeeds_when_both_counters_already_issued_same_sequence_number(): void
    {
        Counter::create(['code' => 'B', 'name' => 'Sekolah Menengah', 'service_type' => 'Sekolah Menengah', 'status' => 'OPEN', 'is_active' => true, 'accepting_tickets' => true, 'tv_visible' => true]);
        DailySequence::create(['counter_code' => 'B', 'business_date' => today()->toDateString(), 'last_number' => 0]);

        $queues = app(QueueService::class);
        $a1 = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $b1 = $queues->createTicket('B', 'Sekolah Menengah', Str::random(64));
        $this->assertSame(1, $a1->sequence_number);
        $this->assertSame(1, $b1->sequence_number);

        $called = $queues->next('A', $this->staff->id, $a1->id, 'WAITING', $a1->version);
        $this->actingAs($this->staff)->postJson('/kaunter/A/pindah', [
            'ticket_id' => $called->id,
            'expected_status' => 'CALLED',
            'expected_version' => $called->version,
            'target_counter' => 'B',
        ])->assertOk()->assertJsonPath('ok', true);

        $moved = $a1->fresh();
        $this->assertSame('B', $moved->counter_code);
        $this->assertSame('1001', $moved->ticket_no);
        $this->assertSame(2, $moved->sequence_number);

        // Next ticket on A continues cleanly at 1002 without jumping
        $a2 = $queues->createTicket('A', 'Sekolah Rendah', Str::random(64));
        $this->assertSame('1002', $a2->ticket_no);
    }

    public function test_security_headers_are_sent_on_web_responses(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
