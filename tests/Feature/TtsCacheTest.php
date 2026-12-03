<?php

namespace Tests\Feature;

use App\Services\TtsService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class TtsCacheTest extends TestCase
{
    private TtsService $tts;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('test-audio', 200)]);
        config(['services.elevenlabs.api_key' => 'test-only', 'services.elevenlabs.default_voice_id' => 'environment-voice', 'services.elevenlabs.base_url' => 'https://api.elevenlabs.io', 'services.azure_speech.key' => 'test-only', 'services.azure_speech.default_voice' => 'ms-MY-YasminNeural', 'services.azure_speech.region' => 'southeastasia']);
        $this->tts = app(TtsService::class);
    }

    private function hash(string $url): string
    {
        return basename(parse_url($url, PHP_URL_PATH), '.mp3');
    }

    public function test_empty_elevenlabs_voice_uses_environment_and_reuses_effective_cache_key(): void
    {
        $first = $this->tts->synthesize('Nombor A', 'ai', ['voice_id' => '']);
        $this->assertSame($first, $this->tts->synthesize('Nombor A', 'ai', ['voice_id' => '   ']));
        $this->assertSame($first, $this->tts->synthesize('Nombor A', 'ai', ['voice_id' => 'environment-voice']));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/environment-voice'));
        $this->assertSame('test-audio', file_get_contents($this->tts->cachedPath($this->hash($first))));
        $this->assertCount(1, Storage::disk('local')->allFiles('tts'));
        config(['services.elevenlabs.default_voice_id' => 'changed-environment-voice']);
        $this->assertNotSame($first, $this->tts->synthesize('Nombor A', 'ai', ['voice_id' => '']));
        Http::assertSentCount(2);
    }

    public function test_blank_azure_voice_uses_default_and_region_changes_the_cache_key(): void
    {
        $first = $this->tts->synthesize('Nombor A', 'azure', ['voice' => '']);
        $this->assertSame($first, $this->tts->synthesize('Nombor A', 'azure', ['voice' => 'ms-MY-YasminNeural']));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->body(), 'name="ms-MY-YasminNeural"'));
        config(['services.azure_speech.region' => 'eastasia']);
        $this->assertNotSame($first, $this->tts->synthesize('Nombor A', 'azure', ['voice' => '']));
        Http::assertSentCount(2);
    }

    public function test_google_defaults_and_language_are_used_in_cache_and_provider_request(): void
    {
        $credentials = Storage::disk('local')->path('test-google.json');
        Storage::disk('local')->put('test-google.json', json_encode(['client_email' => 'fake@test.local', 'private_key' => 'fake-unused-key']));
        config(['services.google_tts.credentials_path' => $credentials, 'services.google_tts.default_voice' => 'ms-MY-Standard-A', 'services.google_tts.default_language_code' => 'ms-MY']);
        Cache::put('gtts:token', 'test-only-token', 3600);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['audioContent' => base64_encode('google-test-audio')], 200)]);
        $first = $this->tts->synthesize('Nombor A', 'google', ['voice' => '']);
        $this->assertSame($first, $this->tts->synthesize('Nombor A', 'google', ['voice' => 'ms-MY-Standard-A']));
        Http::assertSent(fn ($request) => $request['voice']['name'] === 'ms-MY-Standard-A' && $request['voice']['languageCode'] === 'ms-MY');
        Http::assertSentCount(1);
        config(['services.google_tts.default_language_code' => 'en-MY']);
        $this->assertNotSame($first, $this->tts->synthesize('Nombor A', 'google', ['voice' => '']));
        Http::assertSentCount(2);
    }

    public function test_deleted_empty_and_expired_files_are_regenerated(): void
    {
        $url = $this->tts->synthesize('Nombor A', 'ai');
        $hash = $this->hash($url);
        $path = 'tts/'.$hash.'.mp3';
        Storage::disk('local')->delete($path);
        $this->assertNull($this->tts->cachedPath($hash));
        $this->assertSame($url, $this->tts->synthesize('Nombor A', 'ai'));
        Storage::disk('local')->put($path, '');
        $this->assertNull($this->tts->cachedPath($hash));
        $this->assertSame($url, $this->tts->synthesize('Nombor A', 'ai'));
        touch(Storage::disk('local')->path($path), now()->subDays(8)->timestamp);
        $this->assertNull($this->tts->cachedPath($hash));
        $this->assertSame($url, $this->tts->synthesize('Nombor A', 'ai'));
        Http::assertSentCount(4);
        $this->assertSame('test-audio', file_get_contents($this->tts->cachedPath($hash)));
        $this->assertCount(1, Storage::disk('local')->allFiles('tts'));
        $this->assertNull($this->tts->cachedPath('../escape'));
    }

    public function test_generation_lock_blocks_duplicate_generation(): void
    {
        $url = $this->tts->synthesize('Locked call', 'ai');
        $hash = $this->hash($url);
        Storage::disk('local')->delete('tts/'.$hash.'.mp3');
        $lock = Cache::lock('tts-generation:'.$hash, 120);
        $this->assertTrue($lock->get());
        try {
            $this->tts->synthesize('Locked call', 'ai');
            $this->fail('Concurrent generation must wait for the existing owner.');
        } catch (LockTimeoutException) {
            Http::assertSentCount(1);
            $this->assertNull($this->tts->cachedPath($hash));
        } finally { $lock->release(); }
        $this->assertSame($url, $this->tts->synthesize('Locked call', 'ai'));
        Http::assertSentCount(2);
    }

    public function test_empty_provider_audio_leaves_no_partial_cache_and_releases_lock(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 200)]);
        try {
            $this->tts->synthesize('Empty response', 'ai');
            $this->fail('Empty audio must fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Respons suara kosong.', $exception->getMessage());
        }
        $this->assertSame([], Storage::disk('local')->allFiles('tts'));
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('recovered-audio', 200)]);
        $url = $this->tts->synthesize('Empty response', 'ai');
        $this->assertSame('recovered-audio', file_get_contents($this->tts->cachedPath($this->hash($url))));
    }

    public function test_retention_removes_only_old_cache_and_skips_locked_generations(): void
    {
        $disk = Storage::disk('local');
        $old = str_repeat('a', 64);
        $locked = str_repeat('b', 64);
        $new = str_repeat('c', 64);
        $temporary = '.'.str_repeat('d', 64).'.'.str_repeat('e', 16).'.tmp';
        foreach ([$old.'.mp3', $locked.'.mp3', $new.'.mp3', $temporary, 'keep.txt'] as $file) $disk->put('tts/'.$file, 'test');
        foreach ([$old.'.mp3', $locked.'.mp3', $temporary, 'keep.txt'] as $file) touch($disk->path('tts/'.$file), now()->subDays(8)->timestamp);
        $lock = Cache::lock('tts-generation:'.$locked, 120);
        $lock->get();
        try { $this->assertSame(2, $this->tts->prune()); } finally { $lock->release(); }
        $disk->assertMissing('tts/'.$old.'.mp3');
        $disk->assertMissing('tts/'.$temporary);
        $disk->assertExists('tts/'.$locked.'.mp3');
        $disk->assertExists('tts/'.$new.'.mp3');
        $disk->assertExists('tts/keep.txt');
        $this->artisan('tts:prune')->assertSuccessful();
        $disk->assertMissing('tts/'.$locked.'.mp3');
    }

    public function test_failed_atomic_publish_cleans_temporary_bytes_and_releases_lock(): void
    {
        $url = $this->tts->synthesize('Publish failure', 'ai');
        $disk = Storage::disk('local');
        $path = 'tts/'.$this->hash($url).'.mp3';
        $disk->delete($path);
        $disk->makeDirectory($path); // Force rename to fail without altering real storage.
        try {
            $this->tts->synthesize('Publish failure', 'ai');
            $this->fail('A failed atomic rename must not publish audio.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Gagal menerbitkan audio.', $exception->getMessage());
        }
        $this->assertSame([], $disk->allFiles('tts'));
        $disk->deleteDirectory($path);
        $this->assertSame($url, $this->tts->synthesize('Publish failure', 'ai'));
        Http::assertSentCount(3);
        $this->assertCount(1, $disk->allFiles('tts'));
    }
}
