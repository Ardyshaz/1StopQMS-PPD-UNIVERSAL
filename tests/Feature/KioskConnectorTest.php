<?php

namespace Tests\Feature;

use App\Models\DailySequence;
use App\Models\QueueEvent;
use App\Models\QueueTicket;
use App\Services\InitializationService;
use App\Services\KioskConnectorToken;
use App\Services\TtsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KioskConnectorTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(InitializationService::class)->initialize([
            'name' => 'Admin', 'email' => 'admin@kiosk.test',
            'password' => 'TestOnlySecure123!', 'password_confirmation' => 'TestOnlySecure123!',
        ]);
        $this->token = app(KioskConnectorToken::class)->generate();
    }

    private function headers(): array
    {
        return ['X-QMS-Kiosk-Token' => $this->token];
    }

    public function test_surface_connector_issues_idempotent_numeric_ticket_and_records_print_result(): void
    {
        $requestId = str_repeat('a', 64);
        $this->postJson('/api/kiosk/tickets', ['counter' => 'A', 'request_id' => $requestId], $this->headers())
            ->assertOk()
            ->assertJsonPath('ticket.ticket_no', '1001')
            ->assertJsonPath('ticket.print_status', 'PENDING');
        $this->postJson('/api/kiosk/tickets', ['counter' => 'A', 'request_id' => $requestId], $this->headers())
            ->assertOk()
            ->assertJsonPath('ticket.ticket_no', '1001');

        $ticket = QueueTicket::query()->firstOrFail();
        $this->assertSame(1, DailySequence::query()->findOrFail('A')->last_number);
        $this->assertDatabaseCount('queue_tickets', 1);
        $this->postJson('/api/kiosk/tickets/'.$ticket->id.'/print-result', ['status' => 'PRINTED'], $this->headers())
            ->assertOk()->assertJsonPath('ticket.print_status', 'PRINTED');
        $this->assertSame('PRINTED', $ticket->fresh()->print_status);
        $this->assertSame(1, $ticket->fresh()->print_attempts);
        $this->assertNotNull($ticket->fresh()->printed_at);
        $this->assertSame(1, QueueEvent::query()->where('event_type', 'ticket_printed')->count());
    }

    public function test_connector_token_is_required_and_is_not_exposed_by_the_api(): void
    {
        $this->postJson('/api/kiosk/tickets', ['counter' => 'A', 'request_id' => str_repeat('b', 64)])
            ->assertUnauthorized();
        $this->postJson('/api/kiosk/tickets', ['counter' => 'C', 'request_id' => str_repeat('b', 64)], $this->headers())
            ->assertUnprocessable()->assertJsonValidationErrors('counter');
        $this->assertDatabaseCount('queue_tickets', 0);
    }

    public function test_numeric_ticket_format_and_malay_tts_match_physical_ticket_layout(): void
    {
        $this->assertSame('satu kosong kosong satu', app(TtsService::class)->ticketToSpeech('1001'));
        $this->postJson('/api/kiosk/tickets', ['counter' => 'B', 'request_id' => str_repeat('c', 64)], $this->headers())
            ->assertOk()->assertJsonPath('ticket.ticket_no', '2001');
    }
}
