<?php

namespace Tests\Feature;

use App\Models\CheckinToken;
use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\QueueEvent;
use App\Models\QueueTicket;
use App\Models\User;
use App\Services\CheckinService;
use App\Services\QueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class QueueCorrectnessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $operator;
    private QueueService $queues;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('q', 32))]);
        $this->travelTo(now()->setTime(10, 0));
        foreach (['A', 'B'] as $code) {
            Counter::query()->create(['code' => $code, 'name' => 'Kaunter '.$code, 'service_type' => 'Lain-lain', 'status' => 'OPEN', 'is_active' => true]);
            DailySequence::query()->create(['counter_code' => $code, 'business_date' => today()->toDateString(), 'last_number' => 0]);
        }
        $this->admin = User::query()->create(['name' => 'Admin', 'email' => 'admin@correctness.test', 'password' => 'test-only-password', 'role' => 'admin']);
        $this->operator = User::query()->create(['name' => 'Petugas A', 'email' => 'a@correctness.test', 'password' => 'test-only-password', 'role' => 'counter', 'counter_code' => 'A']);
        $this->queues = app(QueueService::class);
    }

    private function ticket(string $counter = 'A'): QueueTicket
    {
        return $this->queues->createTicket($counter, 'Lain-lain', Str::random(64), $this->admin->id);
    }

    private function snapshot(QueueTicket $ticket): array
    {
        return ['ticket_id' => $ticket->id, 'expected_status' => $ticket->status, 'expected_version' => $ticket->version];
    }

    private function callTicket(QueueTicket $ticket): QueueTicket
    {
        return $this->queues->next($ticket->counter_code, $this->admin->id, $ticket->id, $ticket->status, $ticket->version);
    }

    private function action(QueueTicket $ticket, string $action): QueueTicket
    {
        return $this->queues->act($ticket, $action, $this->admin->id, $ticket->status, $ticket->version);
    }

    private function rejected(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected stale/unavailable queue operation to be rejected.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public static function unavailableCounters(): array
    {
        return ['closed' => ['CLOSED', true], 'paused' => ['PAUSED', true], 'inactive' => ['OPEN', false]];
    }

    #[DataProvider('unavailableCounters')]
    public function test_stale_visitor_forms_direct_intake_and_calls_obey_availability(string $status, bool $active): void
    {
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $form = $this->get('/checkin/'.$rotated['token'])->assertOk();
        $waiting = $this->ticket();
        Counter::query()->whereKey('A')->update(['status' => $status, 'is_active' => $active]);
        $payload = ['counter' => 'A', 'service_type' => 'Lain-lain', 'submission_key' => $form->viewData('submissionKey')];
        $this->postJson('/checkin/'.$rotated['token'].'/ticket', $payload)->assertUnprocessable()->assertJsonValidationErrors('counter');
        $this->actingAs($this->admin)->postJson('/admin/ticket', ['counter' => 'A', 'service_type' => 'Lain-lain'])->assertUnprocessable()->assertJsonValidationErrors('counter');
        $this->actingAs($this->operator)->postJson('/kaunter/A/panggil', $this->snapshot($waiting))->assertUnprocessable()->assertJsonValidationErrors('counter');
        $this->rejected(fn () => $this->queues->createTicket('A', 'Lain-lain', Str::random(64), $this->admin->id));
        $this->assertSame('WAITING', $waiting->fresh()->status);
        $this->assertSame(1, DailySequence::findOrFail('A')->last_number);
        $this->assertSame(0, CheckinToken::findOrFail($rotated['record']->id)->use_count);
        $this->assertDatabaseCount('queue_tickets', 1);
        $this->assertDatabaseCount('queue_events', 1);
    }

    #[DataProvider('unavailableCounters')]
    public function test_new_calls_and_service_start_are_blocked_but_existing_service_can_finish(string $status, bool $active): void
    {
        $called = $this->callTicket($this->ticket());
        Counter::query()->whereKey('A')->update(['status' => $status, 'is_active' => $active]);
        foreach (['recall', 'serving'] as $action) {
            $this->actingAs($this->operator)->postJson('/kaunter/A/tindakan/'.$action, $this->snapshot($called))
                ->assertUnprocessable()->assertJsonValidationErrors('counter');
        }
        Counter::query()->whereKey('A')->update(['status' => 'OPEN', 'is_active' => true]);
        $serving = $this->action($called, 'serving');
        Counter::query()->whereKey('A')->update(['status' => $status, 'is_active' => $active]);
        $this->actingAs($this->operator)->post('/kaunter/A/tindakan/complete', $this->snapshot($serving))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('COMPLETED', $serving->fresh()->status);
    }

    public function test_waiting_tickets_remain_in_order_during_pause_and_resume(): void
    {
        $first = $this->ticket();
        $second = $this->ticket();
        Counter::query()->whereKey('A')->update(['status' => 'PAUSED']);
        $this->assertSame([$first->id, $second->id], $this->queues->waiting('A')->modelKeys());
        $this->rejected(fn () => $this->callTicket($first));
        Counter::query()->whereKey('A')->update(['status' => 'OPEN']);
        $this->assertSame($first->id, $this->callTicket($first)->id);
        $this->assertSame('WAITING', $second->fresh()->status);
    }

    public function test_stale_staff_tab_cannot_modify_a_newer_current_ticket(): void
    {
        $first = $this->callTicket($this->ticket());
        $stale = $this->snapshot($first);
        $second = $this->ticket();
        $this->action($this->action($first, 'serving'), 'complete');
        $newCurrent = $this->callTicket($second);
        $eventCount = QueueEvent::count();
        foreach (['recall', 'serving', 'skip', 'complete'] as $action) {
            $this->actingAs($this->operator)->postJson('/kaunter/A/tindakan/'.$action, $stale)->assertUnprocessable()->assertJsonValidationErrors('queue');
        }
        $this->assertSame('CALLED', $newCurrent->fresh()->status);
        $this->assertSame($eventCount, QueueEvent::count());
    }

    public function test_recall_version_prevents_same_status_aba_and_duplicate_actions(): void
    {
        $called = $this->callTicket($this->ticket());
        $stale = $this->snapshot($called);
        $recalled = $this->action($called, 'recall');
        $this->assertSame('CALLED', $recalled->status);
        $this->assertSame($called->version + 1, $recalled->version);
        $this->actingAs($this->operator)->postJson('/kaunter/A/tindakan/serving', $stale)->assertUnprocessable();
        $this->assertSame('CALLED', $recalled->fresh()->status);
        $this->assertSame(1, QueueEvent::where('event_type', 'ticket_recalled')->count());
    }

    public function test_stale_next_form_cannot_call_a_different_waiting_head(): void
    {
        $first = $this->ticket();
        $second = $this->ticket();
        $this->queues->cancel($first, $this->admin->id, $first->status, $first->version);
        $this->actingAs($this->operator)->postJson('/kaunter/A/panggil', $this->snapshot($first))->assertUnprocessable();
        $this->assertSame('WAITING', $second->fresh()->status);
        $this->assertNull($this->queues->current('A'));
    }

    public function test_missing_snapshots_cross_counter_ids_and_reassigned_operators_are_rejected(): void
    {
        $called = $this->callTicket($this->ticket('B'));
        $this->actingAs($this->operator)->postJson('/kaunter/A/tindakan/serving', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['ticket_id', 'expected_status', 'expected_version']);
        $this->postJson('/kaunter/A/tindakan/serving', $this->snapshot($called))->assertUnprocessable();
        $this->postJson('/kaunter/B/tindakan/serving', $this->snapshot($called))->assertForbidden();
        $own = $this->ticket();
        $this->operator->update(['counter_code' => 'B']);
        try {
            $this->queues->next('A', $this->operator->id, $own->id, $own->status, $own->version);
            $this->fail('Reassigned operator must not operate A.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame('CALLED', $called->fresh()->status);
    }

    public function test_admin_recall_skip_and_cancel_use_displayed_snapshots(): void
    {
        $called = $this->callTicket($this->ticket());
        $stale = $this->snapshot($called);
        $this->action($called, 'recall');
        $this->actingAs($this->admin)->postJson('/admin/display-recall', ['counter' => 'A'] + $stale)->assertUnprocessable();
        $this->postJson('/admin/ticket/'.$called->id.'/skip', $stale)->assertUnprocessable();
        $this->postJson('/admin/ticket/'.$called->id.'/cancel', $stale)->assertUnprocessable();
        $this->assertSame('CALLED', $called->fresh()->status);
        $other = $this->ticket('B');
        $this->postJson('/admin/ticket/'.$called->id.'/cancel', $this->snapshot($other))->assertUnprocessable();
    }

    public function test_cancel_wins_and_stale_serving_transition_is_rejected(): void
    {
        $called = $this->callTicket($this->ticket());
        $this->queues->cancel($called, $this->admin->id, $called->status, $called->version);
        $this->rejected(fn () => $this->action($called, 'serving'));
        $this->assertSame('CANCELLED', $called->fresh()->status);
        $this->assertSame(1, QueueEvent::where('event_type', 'ticket_cancelled')->count());
        $this->assertSame(0, QueueEvent::where('event_type', 'ticket_serving')->count());
    }

    public function test_serving_and_completion_win_and_stale_cancellation_is_rejected(): void
    {
        $called = $this->callTicket($this->ticket());
        $serving = $this->action($called, 'serving');
        $this->rejected(fn () => $this->queues->cancel($called, $this->admin->id, $called->status, $called->version));
        $completed = $this->action($serving, 'complete');
        $this->rejected(fn () => $this->queues->cancel($serving, $this->admin->id, $serving->status, $serving->version));
        $this->assertSame('COMPLETED', $completed->status);
        $this->assertSame(0, QueueEvent::where('event_type', 'ticket_cancelled')->count());
        $this->assertSame(1, QueueEvent::where('event_type', 'ticket_completed')->count());
    }

    public function test_cancellation_rolls_back_ticket_update_when_event_write_fails(): void
    {
        $ticket = $this->ticket();
        $failing = new class extends QueueService {
            public function event(QueueTicket $ticket, string $eventType, ?int $userId, ?array $metadata = null): QueueEvent
            {
                throw new RuntimeException('Simulated audit write failure');
            }
        };
        try {
            $failing->cancel($ticket, $this->admin->id, $ticket->status, $ticket->version);
            $this->fail('Cancellation must fail when its audit write fails.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated audit write failure', $e->getMessage());
        }
        $this->assertSame('WAITING', $ticket->fresh()->status);
        $this->assertSame(0, $ticket->fresh()->version);
        $this->assertNull($ticket->fresh()->cancelled_at);
        $this->assertDatabaseCount('queue_events', 1);
    }

    public function test_duplicate_post_lost_response_retry_and_form_refresh_return_original_ticket(): void
    {
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $url = '/checkin/'.$rotated['token'];
        $key = $this->get($url)->assertOk()->viewData('submissionKey');
        $this->assertSame($key, $this->get($url)->viewData('submissionKey'));
        $data = ['counter' => 'A', 'service_type' => 'Lain-lain', 'submission_key' => $key];
        $first = $this->post($url.'/ticket', $data)->assertStatus(303);
        $location = $first->headers->get('Location');
        $this->post($url.'/ticket', $data)->assertStatus(303)->assertRedirect($location);
        $this->travel(20)->seconds();
        $this->post($url.'/ticket', $data)->assertStatus(303)->assertRedirect($location);
        $this->get($location)->assertOk()->assertSee('1001');
        $this->get($location)->assertOk();
        $this->assertDatabaseCount('queue_tickets', 1);
        $this->assertSame(1, DailySequence::findOrFail('A')->last_number);
        $this->assertSame(1, QueueEvent::where('event_type', 'ticket_created')->count());
        $this->assertSame(1, CheckinToken::findOrFail($rotated['record']->id)->use_count);
    }

    public function test_retry_after_closure_and_qr_expiry_returns_original_but_new_submission_does_not(): void
    {
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $url = '/checkin/'.$rotated['token'];
        $key = $this->get($url)->viewData('submissionKey');
        // A different browser/session receives a distinct unused submission.
        $this->flushSession();
        $unused = $this->get($url)->viewData('submissionKey');
        $data = ['counter' => 'A', 'service_type' => 'Lain-lain', 'submission_key' => $key];
        $location = $this->post($url.'/ticket', $data)->assertStatus(303)->headers->get('Location');
        Counter::query()->whereKey('A')->update(['status' => 'CLOSED']);
        CheckinToken::query()->whereKey($rotated['record']->id)->update(['expires_at' => now()->subMinute(), 'revoked_at' => now()]);
        $this->post($url.'/ticket', $data)->assertStatus(303)->assertRedirect($location);
        $this->postJson($url.'/ticket', array_replace($data, ['submission_key' => $unused]))->assertUnprocessable();
        $this->assertDatabaseCount('queue_tickets', 1);
        $this->assertSame(1, DailySequence::findOrFail('A')->last_number);
    }

    public function test_submission_key_cannot_be_tampered_rebound_or_reused_for_a_changed_payload(): void
    {
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $url = '/checkin/'.$rotated['token'];
        $key = $this->get($url)->viewData('submissionKey');
        $data = ['counter' => 'A', 'service_type' => 'Lain-lain', 'submission_key' => $key];
        $this->postJson($url.'/ticket', array_replace($data, ['submission_key' => 'tampered']))->assertUnprocessable()->assertJsonValidationErrors('submission_key');
        $this->post($url.'/ticket', $data)->assertStatus(303);
        $this->postJson($url.'/ticket', array_replace($data, ['counter' => 'B']))->assertUnprocessable()->assertJsonValidationErrors('submission_key');
        $this->postJson($url.'/ticket', array_replace($data, ['service_type' => 'Pertukaran Murid']))->assertUnprocessable()->assertJsonValidationErrors('submission_key');
        $nextQr = app(CheckinService::class)->rotate($this->admin->id);
        $this->postJson('/checkin/'.$nextQr['token'].'/ticket', $data)->assertUnprocessable()->assertJsonValidationErrors('submission_key');
        $this->assertDatabaseCount('queue_tickets', 1);
        $this->assertSame(0, DailySequence::findOrFail('B')->last_number);
        $this->assertSame(1, QueueEvent::where('event_type', 'ticket_created')->count());
    }

    public function test_existing_unique_visitor_hash_is_database_idempotency_protection(): void
    {
        $token = Str::random(64);
        $first = $this->queues->createTicket('A', 'Lain-lain', $token, $this->admin->id);
        $again = $this->queues->createTicket('A', 'Lain-lain', $token, $this->admin->id);
        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, DailySequence::findOrFail('A')->last_number);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('queue_tickets')->insert([
            'ticket_no' => 'A-002', 'counter_code' => 'A', 'service_type' => 'Lain-lain',
            'visitor_token_hash' => $first->visitor_token_hash, 'sequence_number' => 2,
            'business_date' => today()->toDateString(), 'queue_date' => today()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_creation_rolls_back_sequence_qr_usage_and_ticket_if_audit_write_fails(): void
    {
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $failing = new class extends QueueService {
            public function event(QueueTicket $ticket, string $eventType, ?int $userId, ?array $metadata = null): QueueEvent
            {
                throw new RuntimeException('Simulated creation audit failure');
            }
        };
        try {
            $failing->createTicket('A', 'Lain-lain', Str::random(64), null, $rotated['record']->id);
            $this->fail('Ticket creation must fail when its audit write fails.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated creation audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('queue_tickets', 0);
        $this->assertDatabaseCount('queue_events', 0);
        $this->assertSame(0, DailySequence::findOrFail('A')->last_number);
        $this->assertSame(0, $rotated['record']->fresh()->use_count);
    }

    public static function unfinishedStates(): array
    {
        return ['waiting' => ['WAITING'], 'called' => ['CALLED'], 'serving' => ['SERVING']];
    }

    #[DataProvider('unfinishedStates')]
    public function test_midnight_carries_unfinished_work_once_preserves_history_and_scopes_every_screen(string $status): void
    {
        $this->travelTo(now()->setTime(23, 59, 55));
        $token = Str::random(64);
        $ticket = $this->queues->createTicket('A', 'Lain-lain', $token, $this->admin->id);
        if ($status !== 'WAITING') $ticket = $this->callTicket($ticket);
        if ($status === 'SERVING') $ticket = $this->action($ticket, 'serving');
        $originalDate = $ticket->business_date;
        $calledAt = $ticket->called_at?->format('Y-m-d H:i:s');
        $servingAt = $ticket->serving_at?->format('Y-m-d H:i:s');
        $oldVersion = $ticket->version;
        $terminal = $this->ticket('B');
        $this->queues->cancel($terminal, $this->admin->id, $terminal->status, $terminal->version);
        $this->travelTo(now()->addDay()->startOfDay()->addSeconds(1));
        $this->get('/queue/'.$token)->assertOk()->assertSee('dibawa ke');
        $ticket->refresh();
        $this->assertSame($originalDate, $ticket->business_date);
        $this->assertSame(today()->toDateString(), $ticket->queue_date);
        $this->assertSame('1001', $ticket->ticket_no);
        $this->assertSame($status, $ticket->status);
        $this->assertSame($oldVersion + 1, $ticket->version);
        $this->assertSame($calledAt, $ticket->called_at?->format('Y-m-d H:i:s'));
        $this->assertSame($servingAt, $ticket->serving_at?->format('Y-m-d H:i:s'));
        $carry = QueueEvent::where('event_type', 'ticket_carried_forward')->sole();
        $this->assertSame('unfinished_at_business_day_boundary', $carry->metadata['reason']);
        $this->assertSame($originalDate, $carry->metadata['from_queue_date']);
        $this->assertSame($status, $carry->metadata['preserved_status']);
        $staff = $this->actingAs($this->operator)->get('/kaunter/A')->assertOk();
        $this->assertSame($status === 'WAITING' ? null : $ticket->id, $staff->viewData('current')?->id);
        $display = $this->getJson('/display/state')->assertOk();
        $display->assertJsonPath('counters.A.waiting_count', $status === 'WAITING' ? 1 : 0);
        $display->assertJsonPath('counters.A.current.ticket_no', $status === 'WAITING' ? null : '1001');
        $this->getJson('/display/calls?after=0')->assertOk()->assertJsonCount(0, 'events');
        $stats = $this->actingAs($this->admin)->get('/admin')->assertOk()->viewData('stats');
        $this->assertSame(1, $stats['total']);
        $this->assertSame($status === 'WAITING' ? 1 : 0, $stats['waiting']);
        $this->artisan('queue:roll-business-day')->assertSuccessful();
        $this->assertSame(1, QueueEvent::where('event_type', 'ticket_carried_forward')->count());
        $this->assertSame($originalDate, $terminal->fresh()->queue_date);
        if ($status === 'WAITING') $this->callTicket($ticket);
        if ($status === 'CALLED') $this->action($ticket, 'serving');
        if ($status === 'SERVING') $this->action($ticket, 'complete');
    }

    public function test_new_day_order_and_numbering_do_not_collide_with_carried_waiting_tickets(): void
    {
        $old = $this->ticket();
        $this->travelTo(now()->addDay()->startOfDay());
        $new = $this->ticket();
        $this->assertSame('1002', $new->ticket_no);
        $this->assertSame([$old->id, $new->id], $this->queues->waiting('A')->modelKeys());
        $this->rejected(fn () => $this->callTicket($old));
        $this->callTicket($old->fresh());
        $this->assertSame(2, DailySequence::findOrFail('A')->last_number);
    }

    public function test_midnight_stale_serving_screen_must_refresh_before_completing(): void
    {
        $serving = $this->action($this->callTicket($this->ticket()), 'serving');
        $this->travelTo(now()->addDay()->startOfDay());
        $this->queues->rollBusinessDay();
        $this->actingAs($this->operator)->postJson('/kaunter/A/tindakan/complete', $this->snapshot($serving))->assertUnprocessable();
        $this->assertSame('SERVING', $serving->fresh()->status);
        $this->post('/kaunter/A/tindakan/complete', $this->snapshot($serving->fresh()))->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_voice_accepts_real_carried_call_with_verified_relationship_and_preserves_batch_one_guard(): void
    {
        $called = $this->callTicket($this->ticket());
        $event = QueueEvent::where('event_type', 'ticket_called')->sole();
        $this->travelTo(now()->addDay()->startOfDay());
        Http::preventStrayRequests();
        // Local mode verifies the event then declines cloud synthesis.
        $this->getJson('/display/voice?'.http_build_query(['event_id' => $event->id, 'ticket' => $called->ticket_no, 'counter' => 'A']))
            ->assertStatus(400)->assertJsonPath('error', 'Enjin suara AI belum dipilih. Pilih Azure/Google/ElevenLabs di Panel Admin terlebih dahulu.');
        $this->getJson('/display/voice?'.http_build_query(['event_id' => $event->id, 'ticket' => 'arbitrary', 'counter' => 'A']))->assertNotFound();
        $this->assertSame(today()->toDateString(), $called->fresh()->queue_date);
        Http::assertNothingSent();
    }
}
