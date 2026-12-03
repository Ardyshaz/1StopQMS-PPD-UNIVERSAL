<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\QueueEvent;
use App\Models\QueueTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\TtsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class DisplayVoiceSecurityTest extends TestCase
{
    use RefreshDatabase;

    private QueueTicket $ticket;

    private QueueEvent $call;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake(['https://api.elevenlabs.io/v1/text-to-speech/*' => Http::response('test-audio-bytes', 200, ['Content-Type' => 'audio/mpeg'])]);
        config(['services.elevenlabs.api_key' => 'test-only-key', 'services.elevenlabs.base_url' => 'https://api.elevenlabs.io']);
        SystemSetting::set('voice_engine', 'ai');
        SystemSetting::set('voice_id', 'test-voice');
        Counter::query()->create(['code' => 'A', 'name' => 'Sekolah Rendah', 'service_type' => 'Sekolah Rendah']);
        Counter::query()->create(['code' => 'B', 'name' => 'Sekolah Menengah', 'service_type' => 'Sekolah Menengah']);
        $this->ticket = QueueTicket::query()->create([
            'ticket_no' => 'A-001',
            'counter_code' => 'A',
            'service_type' => 'Lain-lain',
            'status' => 'CALLED',
            'visitor_token_hash' => hash('sha256', Str::random(64)),
            'sequence_number' => 1,
            'business_date' => today()->toDateString(),
            'called_at' => now(),
        ]);
        $this->call = QueueEvent::query()->create(['queue_ticket_id' => $this->ticket->id, 'event_type' => 'ticket_called']);
    }

    private function voiceUrl(array $overrides = []): string
    {
        return '/display/voice?'.http_build_query(array_replace([
            'event_id' => $this->call->id,
            'ticket' => $this->ticket->ticket_no,
            'counter' => $this->ticket->counter_code,
        ], $overrides));
    }

    private function assertNoGeneratedAudio(): void
    {
        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('local')->allFiles('tts'));
    }

    public function test_missing_event_and_arbitrary_strings_cannot_generate_audio(): void
    {
        $this->getJson('/display/voice')->assertStatus(400);
        $this->getJson('/display/voice?ticket=A-001&counter=A')->assertStatus(400);
        $this->getJson($this->voiceUrl(['event_id' => $this->call->id + 1000]))->assertNotFound();
        $this->getJson($this->voiceUrl(['ticket' => 'arbitrary words']))->assertNotFound();
        $this->getJson($this->voiceUrl(['counter' => 'B']))->assertNotFound();
        $this->assertNoGeneratedAudio();
    }

    public function test_parameters_have_type_and_length_limits(): void
    {
        $this->getJson($this->voiceUrl(['event_id' => 'invalid']))->assertUnprocessable()->assertJsonValidationErrors('event_id');
        $this->getJson($this->voiceUrl(['event_id' => 0]))->assertUnprocessable()->assertJsonValidationErrors('event_id');
        $this->getJson($this->voiceUrl(['ticket' => str_repeat('A', 33)]))->assertUnprocessable()->assertJsonValidationErrors('ticket');
        $this->getJson($this->voiceUrl(['ticket' => ['A-001']]))->assertUnprocessable()->assertJsonValidationErrors('ticket');
        $this->getJson($this->voiceUrl(['counter' => str_repeat('A', 6)]))->assertUnprocessable()->assertJsonValidationErrors('counter');
        $this->getJson($this->voiceUrl(['counter' => '<A>']))->assertUnprocessable()->assertJsonValidationErrors('counter');
        $this->assertNoGeneratedAudio();
    }

    public function test_creation_events_and_terminal_tickets_cannot_generate_audio(): void
    {
        $created = QueueEvent::query()->create(['queue_ticket_id' => $this->ticket->id, 'event_type' => 'ticket_created']);
        $this->getJson($this->voiceUrl(['event_id' => $created->id]))->assertNotFound();
        $this->ticket->update(['status' => 'COMPLETED']);
        $this->getJson($this->voiceUrl())->assertNotFound();
        $this->assertNoGeneratedAudio();
    }

    public function test_valid_calls_and_recalls_reuse_audio_without_repeating_provider_requests(): void
    {
        $first = $this->getJson($this->voiceUrl())->assertOk()
            ->assertJsonPath('text', 'Nombor A kosong kosong satu, sila ke kaunter A.');
        $url = $first->json('url');
        $this->getJson($this->voiceUrl())->assertOk()->assertJsonPath('url', $url);
        $recall = QueueEvent::query()->create(['queue_ticket_id' => $this->ticket->id, 'event_type' => 'ticket_recalled']);
        $this->ticket->update(['status' => 'SERVING']);
        $this->getJson($this->voiceUrl(['event_id' => $recall->id]))->assertOk()->assertJsonPath('url', $url);
        Http::assertSentCount(1);
        $this->assertCount(1, Storage::disk('local')->allFiles('tts'));
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
    }

    public function test_cloud_failure_is_generic_logged_and_does_not_change_the_ticket(): void
    {
        Log::spy();
        $this->partialMock(TtsService::class, function ($mock): void {
            $mock->shouldReceive('synthesize')->once()->andThrow(new RuntimeException('Private provider diagnostic fixture'));
        });
        $this->getJson($this->voiceUrl())->assertStatus(503)
            ->assertJsonPath('error', 'Suara giliran tidak dapat dijana. Sila cuba semula.')
            ->assertDontSee('Private provider diagnostic fixture');
        Log::shouldHaveReceived('warning')->once()->with('Display voice generation failed', Mockery::on(fn (array $context): bool =>
            $context['event_id'] === $this->call->id && $context['exception']->getMessage() === 'Private provider diagnostic fixture'
        ));
        $this->assertSame('CALLED', $this->ticket->fresh()->status);
        $this->assertNoGeneratedAudio();
    }

    public function test_local_voice_does_not_call_a_provider(): void
    {
        SystemSetting::set('voice_engine', 'local');
        $this->getJson($this->voiceUrl())->assertStatus(400);
        $this->get('/display')->assertOk()->assertSee('data-enable-audio');
        $this->assertNoGeneratedAudio();
    }

    public function test_excessive_requests_from_one_ip_are_throttled_and_cached_calls_do_not_resynthesize(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->getJson($this->voiceUrl())->assertOk();
        }
        $this->getJson($this->voiceUrl())->assertTooManyRequests();
        Http::assertSentCount(1);
        $this->assertCount(1, Storage::disk('local')->allFiles('tts'));
    }

    public function test_the_global_budget_is_shared_across_ips_and_admin_samples(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.'.$i])->getJson($this->voiceUrl())->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.200'])->getJson($this->voiceUrl())->assertTooManyRequests();
        $admin = User::query()->create(['name' => 'Admin', 'email' => 'voice@test.local', 'password' => 'test-password', 'role' => 'admin']);
        $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '192.168.1.201'])
            ->postJson('/display/voice/text', ['text' => 'Selamat datang.'])->assertTooManyRequests();
        Http::assertSentCount(1);
    }

    public function test_admin_samples_remain_available_and_failures_do_not_expose_diagnostics(): void
    {
        $admin = User::query()->create(['name' => 'Admin', 'email' => 'voice@test.local', 'password' => 'test-password', 'role' => 'admin']);
        $this->actingAs($admin)->postJson('/display/voice/text', ['text' => 'Selamat datang.'])->assertOk()->assertJsonStructure(['url']);
        Http::assertSentCount(1);
        $this->partialMock(TtsService::class, function ($mock): void {
            $mock->shouldReceive('synthesize')->once()->andThrow(new RuntimeException('Private sample diagnostic fixture'));
        });
        $this->postJson('/display/voice/text', ['text' => 'Ujian.'])->assertStatus(503)
            ->assertJsonPath('error', 'Sampel suara tidak dapat dijana. Sila cuba semula.')
            ->assertDontSee('Private sample diagnostic fixture');
    }

    public function test_samples_are_admin_only_and_text_is_bounded(): void
    {
        $this->postJson('/display/voice/text', ['text' => 'Ujian.'])->assertUnauthorized();
        $operator = User::query()->create(['name' => 'Petugas', 'email' => 'operator@test.local', 'password' => 'test-password', 'role' => 'counter', 'counter_code' => 'A']);
        $this->actingAs($operator)->postJson('/display/voice/text', ['text' => 'Ujian.'])->assertForbidden();
        $admin = User::query()->create(['name' => 'Admin', 'email' => 'voice@test.local', 'password' => 'test-password', 'role' => 'admin']);
        $this->actingAs($admin)->postJson('/display/voice/text', ['text' => str_repeat('A', 501)])
            ->assertUnprocessable()->assertJsonValidationErrors('text');
        $this->assertNoGeneratedAudio();
    }
}
