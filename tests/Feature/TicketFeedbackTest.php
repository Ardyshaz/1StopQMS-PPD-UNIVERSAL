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

class TicketFeedbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(InitializationService::class)->initialize([
            'name' => 'Admin', 'email' => 'fb-admin@test.local',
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
        return User::query()->where('email', 'fb-admin@test.local')->firstOrFail();
    }

    public function test_kiosk_issue_returns_unique_status_url_and_allows_rating_after_called(): void
    {
        $kioskToken = app(KioskConnectorToken::class)->generate();
        $res = $this->withHeader('X-QMS-Kiosk-Token', $kioskToken)
            ->postJson('/api/kiosk/tickets', ['counter' => 'A', 'request_id' => str_repeat('a', 64)])
            ->assertOk();

        $statusUrl = $res->json('ticket.status_url');
        $this->assertIsString($statusUrl);
        $this->assertStringContainsString('/queue/', $statusUrl);
        $token = basename((string) parse_url($statusUrl, PHP_URL_PATH));

        // While still WAITING, status page shows locked rating hint and rejects direct rating POST
        $waitingHtml = $this->get('/queue/'.$token)
            ->assertOk()
            ->assertSee('Penilaian perkhidmatan (1 – 5 emoji) akan dibuka secara automatik')
            ->getContent();
        $this->assertMatchesRegularExpression('/data-feedback-card\s+hidden/', (string) $waitingHtml);
        $this->assertDoesNotMatchRegularExpression('/data-status-live-section\s+hidden/', (string) $waitingHtml);
        $this->postJson('/queue/'.$token.'/nilai', ['rating' => 5])->assertStatus(422);
        $this->assertDatabaseCount('ticket_feedbacks', 0);

        // Once COMPLETED, waiting metrics hide so rating card sits at top, and visitor can submit 1-5 rating once
        $ticket = QueueTicket::query()->firstOrFail();
        $ticket->update(['status' => 'COMPLETED']);

        $doneHtml = $this->get('/queue/'.$token)
            ->assertOk()
            ->assertSee('Urusan giliran telah selesai.')
            ->getContent();
        $this->assertMatchesRegularExpression('/data-status-live-section\s+hidden/', (string) $doneHtml);
        $this->assertMatchesRegularExpression('/data-feedback-locked\s+hidden/', (string) $doneHtml);
        $this->assertDoesNotMatchRegularExpression('/data-feedback-card\s+hidden/', (string) $doneHtml);

        $this->postJson('/queue/'.$token.'/nilai', ['rating' => 5, 'comment' => 'Pantas dan mesra'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('rating', 5);
        $this->postJson('/queue/'.$token.'/nilai', ['rating' => 1])
            ->assertOk()->assertJsonPath('already_rated', true)->assertJsonPath('rating', 5);

        $this->assertDatabaseCount('ticket_feedbacks', 1);
        $this->assertSame('ticket_qr', TicketFeedback::query()->firstOrFail()->source);
    }

    public function test_public_counter_desk_qr_form_accepts_1_to_5_rating_and_updates_analytics(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 10, 0, 0, 'Asia/Kuala_Lumpur'));

        $this->get('/nilai/A')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Kaunter A')->assertSee('Sangat Puas');
        $this->get('/nilai')->assertOk()->assertSee('Pilih Kaunter yang Dikunjungi');

        $formToken = Crypt::encryptString((string) now()->subSeconds(5)->timestamp);
        $this->post('/nilai', ['counter_code' => 'A', 'rating' => 6, '_ft' => $formToken])->assertSessionHasErrors('rating');
        $this->post('/nilai', ['counter_code' => 'A', 'rating' => 4, 'comment' => 'Bagus', '_ft' => $formToken])->assertRedirect();

        // Advance past 10-minute session cooldown for a second visitor submission
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 10, 15, 0, 'Asia/Kuala_Lumpur'));
        $secondToken = Crypt::encryptString((string) now()->subSeconds(5)->timestamp);
        $this->post('/nilai', ['counter_code' => 'A', 'rating' => 5, '_ft' => $secondToken])->assertRedirect();

        $this->actingAs($this->admin())
            ->getJson('/admin/analytics?from='.today()->toDateString().'&to='.today()->toDateString().'&counter=A')
            ->assertOk()
            ->assertJsonPath('feedback.count', 2)
            ->assertJsonPath('feedback.avg_rating', 4.5)
            ->assertJsonPath('feedback.csat_rate', 100);

        $this->get('/admin/report/pdf?from='.today()->toDateString().'&to='.today()->toDateString())
            ->assertOk()
            ->assertSee('4.50 / 5.00');
    }

    public function test_public_feedback_blocks_honeypot_cooldown_and_after_hours_spam(): void
    {
        // Outside operating hours (11:00 PM)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 23, 0, 0, 'Asia/Kuala_Lumpur'));
        $this->get('/nilai/A')->assertOk()->assertSee('Di Luar Waktu Operasi Pejabat');
        $this->postJson('/nilai', ['counter_code' => 'A', 'rating' => 5])->assertStatus(422);
        $this->assertDatabaseCount('ticket_feedbacks', 0);

        // Inside operating hours: honeypot filled -> silently dropped without DB insert
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 10, 0, 0, 'Asia/Kuala_Lumpur'));
        $validToken = Crypt::encryptString((string) now()->subSeconds(5)->timestamp);
        $this->postJson('/nilai', ['counter_code' => 'A', 'rating' => 1, 'website' => 'https://spam.example', '_ft' => $validToken])->assertOk();
        $this->assertDatabaseCount('ticket_feedbacks', 0);

        // Legit rating succeeds, immediate repeat in same session hits 10-minute cooldown
        $this->postJson('/nilai', ['counter_code' => 'A', 'rating' => 5, '_ft' => $validToken])->assertOk();
        $this->postJson('/nilai', ['counter_code' => 'A', 'rating' => 1, '_ft' => $validToken])->assertStatus(429);
        $this->assertDatabaseCount('ticket_feedbacks', 1);
    }

    public function test_public_feedback_requires_form_token_and_drops_subsecond_bots(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 10, 0, 0, 'Asia/Kuala_Lumpur'));

        // Missing _ft token is rejected (blocks raw bot POSTs)
        $this->postJson('/nilai', ['counter_code' => 'A', 'rating' => 5])->assertStatus(422);
        $this->assertDatabaseCount('ticket_feedbacks', 0);

        // Tampered _ft token is rejected
        $this->postJson('/nilai', ['counter_code' => 'A', 'rating' => 5, '_ft' => 'invalid-token'])->assertStatus(422);
        $this->assertDatabaseCount('ticket_feedbacks', 0);

        // Instant submission (< 1s after form render) is silently dropped without saving
        $instantToken = Crypt::encryptString((string) now()->timestamp);
        $this->postJson('/nilai', ['counter_code' => 'A', 'rating' => 1, '_ft' => $instantToken])->assertOk();
        $this->assertDatabaseCount('ticket_feedbacks', 0);
    }

    public function test_admin_can_view_feedback_qr_standee_poster_and_non_admin_is_forbidden(): void
    {
        $op = User::query()->create(['name' => 'Petugas', 'email' => 'fb-op@test.local', 'password' => 'test-password', 'role' => 'counter', 'counter_code' => 'A']);
        $this->actingAs($op)->get('/admin/feedback-qr-poster/A')->assertForbidden();

        $this->actingAs($this->admin())
            ->get('/admin/feedback-qr-poster/A')
            ->assertOk()
            ->assertSee('Nilai Perkhidmatan Kami')
            ->assertSee('Kaunter A')
            ->assertSee('data-poster-size="a6"', false)
            ->assertSee('data-poster-size="a4"', false);
    }
}
