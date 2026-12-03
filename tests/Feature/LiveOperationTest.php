<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\QueueEvent;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveOperationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Counter::create(['code' => 'A', 'name' => 'Kaunter A', 'service_type' => 'Lain-lain']);
        Counter::create(['code' => 'B', 'name' => 'Kaunter B', 'service_type' => 'Lain-lain']);
    }

    private function staff(string $role = 'counter'): User
    {
        return User::create(['name' => 'Petugas', 'email' => $role.'@test.local', 'password' => 'test-only-password', 'role' => $role, 'counter_code' => $role === 'counter' ? 'A' : null]);
    }

    private function ticket(string $status, int $number = 1): QueueTicket
    {
        return QueueTicket::create(['ticket_no' => 'A-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT), 'counter_code' => 'A', 'service_type' => 'Lain-lain', 'status' => $status, 'visitor_token_hash' => hash('sha256', 'test-'.$number), 'sequence_number' => $number, 'business_date' => today()->toDateString()]);
    }

    public function test_live_endpoint_requires_counter_permission_and_does_not_expose_visitor_tokens(): void
    {
        $this->getJson('/kaunter/A/keadaan')->assertUnauthorized();
        $this->actingAs($this->staff());
        $this->getJson('/kaunter/B/keadaan')->assertForbidden();
        $waiting = $this->ticket('WAITING');
        $response = $this->getJson('/kaunter/A/keadaan')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('waiting_count', 1)->assertJsonPath('waiting.0.id', $waiting->id)->assertJsonPath('waiting.0.version', 0)
            ->assertJsonPath('current', null)->assertJsonPath('business_day', today()->toDateString());
        $this->assertArrayNotHasKey('visitor_token_hash', $response->json('waiting.0'));
        $this->actingAs($this->staff('admin'))->getJson('/kaunter/B/keadaan')->assertOk();
    }

    public function test_legacy_counter_portal_urls_redirect_to_the_malay_portal_urls(): void
    {
        $this->actingAs($this->staff())->get('/counter/A')->assertRedirect('/kaunter/A');
        $this->get('/counter/A/state')->assertRedirect('/kaunter/A/keadaan');
    }

    public function test_state_updates_ticket_snapshot_and_availability_after_actions(): void
    {
        $this->actingAs($this->staff());
        $ticket = $this->ticket('WAITING');
        $this->post('/kaunter/A/panggil', ['ticket_id' => $ticket->id, 'expected_status' => 'WAITING', 'expected_version' => 0])->assertSessionHasNoErrors();
        $this->getJson('/kaunter/A/keadaan')->assertOk()->assertJsonPath('current.id', $ticket->id)->assertJsonPath('current.status', 'CALLED')->assertJsonPath('current.version', 1)->assertJsonPath('waiting_count', 0);
        $this->post('/kaunter/A/status', ['status' => 'PAUSED', 'status_note' => 'Rehat'])->assertSessionHasNoErrors();
        $this->getJson('/kaunter/A/keadaan')->assertJsonPath('counter.status', 'PAUSED')->assertJsonPath('counter.status_note', 'Rehat')->assertJsonPath('current.id', $ticket->id);
        Counter::findOrFail('A')->update(['status' => 'CLOSED', 'is_active' => false]);
        $this->getJson('/kaunter/A/keadaan')->assertJsonPath('counter.status', 'CLOSED')->assertJsonPath('counter.is_active', false);
        $this->get('/kaunter/A')->assertOk()->assertSee('data-counter-live', false)->assertSee('data-counter-connection', false)->assertSee('data-queue-action="recall"', false);
    }

    public function test_state_carries_prior_day_ticket_and_preserves_service(): void
    {
        $ticket = $this->ticket('SERVING');
        $ticket->update(['business_date' => today()->subDay()->toDateString(), 'queue_date' => today()->subDay()->toDateString(), 'serving_at' => now()->subHour()]);
        $this->actingAs($this->staff())->getJson('/kaunter/A/keadaan')->assertOk()->assertJsonPath('current.status', 'SERVING')->assertJsonPath('current.business_date', today()->subDay()->toDateString())->assertJsonPath('current.version', 1);
        $this->assertDatabaseHas('queue_events', ['queue_ticket_id' => $ticket->id, 'event_type' => 'ticket_carried_forward']);
        $this->assertNotNull($ticket->fresh()->serving_at);
    }

    public function test_calls_include_time_and_advance_cursor_past_terminal_events(): void
    {
        $current = $this->ticket('CALLED');
        $finished = $this->ticket('COMPLETED', 2);
        $first = QueueEvent::create(['queue_ticket_id' => $current->id, 'event_type' => 'ticket_called', 'created_at' => now()]);
        $last = QueueEvent::create(['queue_ticket_id' => $finished->id, 'event_type' => 'ticket_called', 'created_at' => now()]);
        $this->getJson('/display/calls?after=0')->assertOk()->assertJsonCount(1, 'events')->assertJsonPath('events.0.id', $first->id)->assertJsonPath('events.0.created_at', $first->created_at->toIso8601String())->assertJsonPath('cursor', $last->id);
        $this->getJson('/display/calls?after='.$last->id)->assertJsonCount(0, 'events')->assertJsonPath('cursor', $last->id);
        $this->getJson('/display/calls?after=99999')->assertJsonPath('cursor', 99999);
    }
}
