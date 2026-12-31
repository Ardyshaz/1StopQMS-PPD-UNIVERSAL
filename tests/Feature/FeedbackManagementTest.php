<?php

namespace Tests\Feature;

use App\Models\QueueTicket;
use App\Models\TicketFeedback;
use App\Models\User;
use App\Services\InitializationService;
use App\Services\KioskConnectorToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class FeedbackManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(InitializationService::class)->initialize([
            'name' => 'Admin CSAT', 'email' => 'csat-admin@test.local',
            'password' => 'TestOnlySecure123!', 'password_confirmation' => 'TestOnlySecure123!',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::query()->where('email', 'csat-admin@test.local')->firstOrFail();
    }

    private function staff(): User
    {
        return User::query()->create([
            'name' => 'Petugas A',
            'email' => 'csat-staff@test.local',
            'password' => 'test-password',
            'role' => 'counter',
            'counter_code' => 'A',
            'workspace_access_enabled' => true,
        ]);
    }

    public function test_admin_and_staff_can_view_dashboard_csv_and_pdf_while_staff_cannot_mutate(): void
    {
        $ticket = QueueTicket::query()->create([
            'ticket_no' => '1001',
            'counter_code' => 'A',
            'service_type' => 'Sekolah Rendah',
            'status' => 'COMPLETED',
            'sequence_number' => 1,
            'business_date' => today()->toDateString(),
            'queue_date' => today()->toDateString(),
            'visitor_token_hash' => hash('sha256', 'tok-1001'),
            'created_at' => now()->subMinutes(18),
            'called_at' => now()->subMinutes(8),
            'serving_at' => now()->subMinutes(8),
            'completed_at' => now()->subMinutes(2),
        ]);

        $fb = TicketFeedback::query()->create([
            'queue_ticket_id' => $ticket->id,
            'counter_code' => 'A',
            'rating' => 5,
            'comment' => 'Sangat membantu dan pantas',
            'tags' => ['Layanan Mesra', 'Urusan Pantas'],
            'source' => 'ticket_qr',
            'feedback_date' => today()->toDateString(),
        ]);

        $admin = $this->admin();
        $staff = $this->staff();

        // Admin sees full dashboard including ticket correlation, tags, and survey settings
        $this->actingAs($admin)->get('/penilaian')
            ->assertOk()
            ->assertSee('Penilaian &amp; Indeks CSAT', false)
            ->assertSee('#1001')
            ->assertSee('Tunggu 10m')
            ->assertSee('Servis 6m')
            ->assertSee('Layanan Mesra')
            ->assertSee('Sangat membantu dan pantas')
            ->assertSee('Tetapan Borang Penilaian');

        // Staff sees read-only dashboard without admin controls
        $this->actingAs($staff)->get('/penilaian')
            ->assertOk()
            ->assertSee('Baca Sahaja')
            ->assertSee('#1001')
            ->assertSee('Sangat membantu dan pantas')
            ->assertDontSee('Tetapan Borang Penilaian')
            ->assertDontSee('Arkib / Ujian');

        // Both Admin & Staff can download CSV & view PDF CSAT report
        $csv = $this->actingAs($staff)->get('/penilaian/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('1001', $csv);
        $this->assertStringContainsString('Layanan Mesra; Urusan Pantas', $csv);
        $this->assertStringContainsString('Sangat membantu dan pantas', $csv);

        $this->actingAs($staff)->get('/penilaian/pdf')
            ->assertOk()
            ->assertSee('LAPORAN INDEKS KEPUASAN PELANGGAN (CSAT)')
            ->assertSee('5.00 / 5.00')
            ->assertSee('100%');

        // Staff cannot update review, archive, or change survey settings
        $this->actingAs($staff)->patch('/penilaian/'.$fb->id.'/review', ['review_status' => 'reviewed'])->assertForbidden();
        $this->actingAs($staff)->patch('/penilaian/'.$fb->id.'/archive')->assertForbidden();
        $this->actingAs($staff)->post('/penilaian/settings', [
            'prompt_title' => 'Cuba ubah',
            'operating_start' => '08:00',
            'operating_end' => '17:00',
        ])->assertForbidden();
    }

    public function test_admin_can_review_archive_restore_and_archived_records_are_excluded_from_csat(): void
    {
        $admin = $this->admin();

        $good = TicketFeedback::query()->create([
            'counter_code' => 'A',
            'rating' => 5,
            'comment' => 'Terbaik',
            'source' => 'counter_qr',
            'feedback_date' => today()->toDateString(),
        ]);
        $testEntry = TicketFeedback::query()->create([
            'counter_code' => 'B',
            'rating' => 1,
            'comment' => 'Ujian admin sebelum pasang standee',
            'source' => 'counter_qr',
            'feedback_date' => today()->toDateString(),
        ]);

        // Review low score
        $this->actingAs($admin)->patch('/penilaian/'.$testEntry->id.'/review', [
            'review_status' => 'actioned',
            'admin_note' => 'Ini hanya rekod ujian dalaman',
        ])->assertRedirect();

        $testEntry->refresh();
        $this->assertSame('actioned', $testEntry->review_status);
        $this->assertSame('Ini hanya rekod ujian dalaman', $testEntry->admin_note);
        $this->assertSame($admin->id, $testEntry->reviewed_by);

        // Archive test record -> excluded from live CSAT & /admin/analytics
        $this->actingAs($admin)->patch('/penilaian/'.$testEntry->id.'/archive')->assertRedirect();
        $this->assertNotNull($testEntry->fresh()->archived_at);

        $this->actingAs($admin)
            ->getJson('/admin/analytics?from='.today()->toDateString().'&to='.today()->toDateString())
            ->assertOk()
            ->assertJsonPath('feedback.count', 1)
            ->assertJsonPath('feedback.avg_rating', 5);

        $this->actingAs($admin)->get('/penilaian?status=archived')
            ->assertOk()
            ->assertSee('Ujian admin sebelum pasang standee');

        // Restore -> included again
        $this->actingAs($admin)->patch('/penilaian/'.$testEntry->id.'/archive')->assertRedirect();
        $this->assertNull($testEntry->fresh()->archived_at);
        $this->assertSame(2, TicketFeedback::query()->active()->count());
        $this->assertNotNull($good->fresh());
    }

    public function test_quick_tags_and_survey_settings_control_public_and_ticket_feedback_forms(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 31, 10, 0, 0, 'Asia/Kuala_Lumpur'));
        $admin = $this->admin();

        // Update survey settings with custom prompt & tags
        $this->actingAs($admin)->post('/penilaian/settings', [
            'public_enabled' => '1',
            'ticket_enabled' => '1',
            'prompt_title' => 'Bagaimana pengalaman anda di PPD hari ini?',
            'operating_start' => '08:00',
            'operating_end' => '17:00',
            'quick_tags' => "Mesra Pelanggan\nCepat & Cekap\nKaunter Bersih",
        ])->assertRedirect();

        $this->get('/nilai/A')->assertOk()
            ->assertSee('Bagaimana pengalaman anda di PPD hari ini?')
            ->assertSee('Mesra Pelanggan')
            ->assertSee('Cepat &amp; Cekap', false);

        // Submit public rating with 1-tap tags (only allowlisted tags are saved)
        $token = Crypt::encryptString((string) now()->subSeconds(5)->timestamp);
        $this->post('/nilai', [
            'counter_code' => 'A',
            'rating' => 5,
            'tags' => ['Mesra Pelanggan', 'Cepat & Cekap', 'Tag Tidak Sah'],
            '_ft' => $token,
        ])->assertRedirect();

        $fb = TicketFeedback::query()->firstOrFail();
        $this->assertSame(['Mesra Pelanggan', 'Cepat & Cekap'], $fb->tags);

        // Issue kiosk ticket, complete it, and submit rating with 1-tap tags
        $kioskToken = app(KioskConnectorToken::class)->generate();
        $res = $this->withHeader('X-QMS-Kiosk-Token', $kioskToken)
            ->postJson('/api/kiosk/tickets', ['counter' => 'B', 'request_id' => str_repeat('b', 64)])
            ->assertOk();
        $visitorToken = basename((string) parse_url((string) $res->json('ticket.status_url'), PHP_URL_PATH));
        QueueTicket::query()->firstOrFail()->update(['status' => 'COMPLETED']);

        $this->postJson('/queue/'.$visitorToken.'/nilai', [
            'rating' => 4,
            'tags' => ['Kaunter Bersih'],
        ])->assertOk();
        $this->assertSame(['Kaunter Bersih'], TicketFeedback::query()->where('source', 'ticket_qr')->firstOrFail()->tags);

        // Disable both channels via survey settings
        $this->actingAs($admin)->post('/penilaian/settings', [
            'prompt_title' => 'Bagaimana pengalaman anda di PPD hari ini?',
            'operating_start' => '08:00',
            'operating_end' => '17:00',
            'quick_tags' => "Mesra Pelanggan",
        ])->assertRedirect();

        $this->get('/nilai/A')->assertOk()->assertSee('Penilaian Ditutup Buat Sementara');
        $this->postJson('/nilai', ['counter_code' => 'A', 'rating' => 5, '_ft' => $token])->assertStatus(422);
    }
}
