<?php

namespace Tests\Feature;

use App\Models\CheckinToken;
use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\QueueEvent;
use App\Models\QueueTicket;
use App\Models\User;
use App\Services\QueueService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class QueueConcurrencyTest extends TestCase
{
    private string $directory;

    private User $admin;

    private User $operator;

    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('proc_open') || ! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Concurrent worker tests require proc_open and pdo_sqlite.');
        }
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'qms-concurrency-'.Str::random(20);
        mkdir($this->directory);
        touch($this->directory.'/queue.sqlite');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => $this->directory.'/queue.sqlite',
        ]);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertSame('IMMEDIATE', config('database.connections.sqlite.transaction_mode'));
        Counter::query()->create(['code' => 'A', 'name' => 'Kaunter A', 'service_type' => 'Lain-lain', 'status' => 'OPEN', 'is_active' => true]);
        DailySequence::query()->create(['counter_code' => 'A', 'business_date' => today()->toDateString(), 'last_number' => 0]);
        $this->admin = User::query()->create(['name' => 'Admin', 'email' => 'admin@concurrency.test', 'password' => 'test-only-password', 'role' => 'admin']);
        $this->operator = User::query()->create(['name' => 'Petugas', 'email' => 'staff@concurrency.test', 'password' => 'test-only-password', 'role' => 'counter', 'counter_code' => 'A']);
    }

    protected function tearDown(): void
    {
        foreach ($this->workers as [$process, $pipes]) {
            if (is_resource($process)) {
                if (proc_get_status($process)['running']) {
                    proc_terminate($process);
                }
                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_close($process);
            }
        }
        if (isset($this->directory)) {
            DB::disconnect('sqlite');
            foreach (glob($this->directory.'/*') ?: [] as $path) {
                unlink($path);
            }
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    private function race(array $jobs): array
    {
        $results = [];
        $start = $this->directory.'/start';
        foreach ($jobs as $i => $job) {
            $input = $this->directory.'/job-'.$i.'.json';
            $output = $this->directory.'/result-'.$i.'.json';
            $ready = $this->directory.'/ready-'.$i;
            file_put_contents($input, json_encode($job, JSON_THROW_ON_ERROR));
            $process = proc_open([
                PHP_BINARY, base_path('tests/Support/queue-worker.php'),
                $this->directory.'/queue.sqlite', $input, $output, $ready, $start,
            ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), null, ['bypass_shell' => true]);
            $this->assertIsResource($process);
            fclose($pipes[0]);
            unset($pipes[0]);
            foreach ($pipes as $pipe) {
                stream_set_blocking($pipe, false);
            }
            $this->workers[] = [$process, $pipes];
            $results[] = $output;
        }
        $readyDeadline = microtime(true) + 12;
        do {
            $ready = count(glob($this->directory.'/ready-*') ?: []);
            if ($ready === count($jobs)) {
                break;
            }
            usleep(10000);
        } while (microtime(true) < $readyDeadline);
        $this->assertSame(count($jobs), $ready, 'Workers failed to bootstrap before the start barrier.');
        touch($start);
        $finishDeadline = microtime(true) + 20;
        do {
            $complete = count(array_filter($results, 'is_file'));
            if ($complete === count($jobs)) {
                break;
            }
            usleep(10000);
        } while (microtime(true) < $finishDeadline);
        $this->assertSame(count($jobs), $complete, 'Workers failed to return within the race deadline.');
        $decoded = array_map(fn (string $path): array => json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), $results);
        foreach ($decoded as $result) {
            $this->assertNotSame('error', $result['result'], json_encode($result));
        }

        return $decoded;
    }

    private function ticket(): QueueTicket
    {
        return app(QueueService::class)->createTicket('A', 'Lain-lain', Str::random(64), $this->admin->id);
    }

    private function job(QueueTicket $ticket, string $operation, User $user): array
    {
        return ['operation' => $operation, 'ticket_id' => $ticket->id, 'user_id' => $user->id, 'expected_status' => $ticket->status, 'expected_version' => $ticket->version];
    }

    private function assertOneWinner(array $results): void
    {
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $this->assertSame(['ok', 'rejected'], $outcomes);
    }

    public function test_two_processes_with_the_same_submission_create_exactly_one_ticket(): void
    {
        $checkin = CheckinToken::query()->create(['token_hash' => hash('sha256', Str::random(48)), 'token_ciphertext' => 'test-only', 'created_by' => $this->admin->id, 'expires_at' => now()->addHour()]);
        $job = ['operation' => 'create', 'visitor_token' => Str::random(64), 'checkin_id' => $checkin->id];
        $results = $this->race([$job, $job]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'result'));
        $this->assertSame($results[0]['ticket_id'], $results[1]['ticket_id']);
        $this->assertDatabaseCount('queue_tickets', 1);
        $this->assertSame(1, DailySequence::findOrFail('A')->last_number);
        $this->assertSame(1, $checkin->fresh()->use_count);
        $this->assertSame(1, QueueEvent::where('event_type', 'ticket_created')->count());
    }

    public function test_two_next_requests_do_not_call_two_tickets(): void
    {
        $first = $this->ticket();
        $second = $this->ticket();
        $job = $this->job($first, 'next', $this->operator);
        $this->assertOneWinner($this->race([$job, $job]));
        $this->assertSame('CALLED', $first->fresh()->status);
        $this->assertSame('WAITING', $second->fresh()->status);
        $this->assertSame(1, QueueEvent::where('event_type', 'ticket_called')->count());
    }

    public function test_eight_parallel_visitors_keep_unique_numbers_and_matching_audits(): void
    {
        $checkin = CheckinToken::create(['token_hash' => hash('sha256', Str::random(48)), 'token_ciphertext' => 'test-only',
            'created_by' => $this->admin->id, 'expires_at' => now()->addHour()]);
        $jobs = [];
        for ($i = 0; $i < 8; $i++) {
            $jobs[] = ['operation' => 'create', 'visitor_token' => Str::random(64), 'checkin_id' => $checkin->id];
        }
        $results = $this->race($jobs);
        $this->assertSame(array_fill(0, 8, 'ok'), array_column($results, 'result'));
        $this->assertSame(range(1, 8), QueueTicket::orderBy('sequence_number')->pluck('sequence_number')->all());
        $this->assertSame(8, QueueTicket::distinct()->count('ticket_no'));
        $this->assertSame(8, DailySequence::findOrFail('A')->last_number);
        $this->assertSame(8, $checkin->fresh()->use_count);
        $this->assertSame(8, QueueEvent::where('event_type', 'ticket_created')->count());
    }

    public function test_cancellation_and_serving_race_have_one_matching_ticket_and_audit_outcome(): void
    {
        $ticket = $this->ticket();
        $called = app(QueueService::class)->next('A', $this->operator->id, $ticket->id, $ticket->status, $ticket->version);
        $this->assertOneWinner($this->race([
            $this->job($called, 'cancel', $this->admin), $this->job($called, 'serving', $this->operator),
        ]));
        $ticket->refresh();
        $this->assertContains($ticket->status, ['CANCELLED', 'SERVING']);
        $this->assertSame(1, QueueEvent::whereIn('event_type', ['ticket_cancelled', 'ticket_serving'])->count());
        $this->assertSame(1, QueueEvent::where('event_type', $ticket->status === 'CANCELLED' ? 'ticket_cancelled' : 'ticket_serving')->count());
        $this->assertSame($called->version + 1, $ticket->version);
    }

    public function test_serving_completion_wins_over_disallowed_concurrent_cancellation(): void
    {
        $queues = app(QueueService::class);
        $ticket = $this->ticket();
        $called = $queues->next('A', $this->operator->id, $ticket->id, $ticket->status, $ticket->version);
        $serving = $queues->act($called, 'serving', $this->operator->id, $called->status, $called->version);
        $this->assertOneWinner($this->race([
            $this->job($serving, 'cancel', $this->admin), $this->job($serving, 'complete', $this->operator),
        ]));
        $this->assertSame('COMPLETED', $ticket->fresh()->status);
        $this->assertSame(0, QueueEvent::where('event_type', 'ticket_cancelled')->count());
        $this->assertSame(1, QueueEvent::where('event_type', 'ticket_completed')->count());
    }
}
