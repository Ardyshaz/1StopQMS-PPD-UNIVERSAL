<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class TtsService
{
    public const ENGINE_LOCAL = 'local';

    public const ENGINE_ELEVENLABS = 'ai';

    public const ENGINE_GOOGLE = 'google';

    public const ENGINE_AZURE = 'azure';

    private const CACHE_TTL_SECONDS = 60 * 60 * 24 * 7;

    /**
     * Synthesize text to speech and return a route-based audio URL
     * (host-independent, safe over LAN IP access).
     * Audio is cached on the local disk keyed by (engine, voice, text).
     *
     * @param  array{voice_id?: ?string, voice?: ?string}  $voiceConfig  voice overrides from settings
     */
    public function synthesize(string $text, string $engine, array $voiceConfig = []): string
    {
        $voiceConfig = $this->effectiveConfig($engine, $voiceConfig);
        $hash = hash('sha256', json_encode(['version' => 2, 'engine' => $engine, 'voice' => $voiceConfig, 'text' => $text], JSON_THROW_ON_ERROR));
        Cache::lock('tts-generation:'.$hash, 120)->block(3, function () use ($text, $engine, $voiceConfig, $hash): void {
            if ($this->cachedPath($hash) !== null) return;
            $bytes = $this->requestAudio($text, $engine, $voiceConfig);
            if ($bytes === '') throw new RuntimeException('Respons suara kosong.');
            $disk = Storage::disk('local');
            $temporary = 'tts/.'.$hash.'.'.bin2hex(random_bytes(8)).'.tmp';
            try {
                if (! $disk->put($temporary, $bytes)) throw new RuntimeException('Gagal menyimpan audio sementara.');
                if (! @rename($disk->path($temporary), $disk->path('tts/'.$hash.'.mp3'))) throw new RuntimeException('Gagal menerbitkan audio.');
            } finally {
                $disk->delete($temporary);
            }
        });
        if (Cache::add('tts:prune-due', true, 3600)) {
            try { $this->prune(); } catch (\Throwable $e) { Log::warning('TTS cache cleanup failed', ['exception' => $e]); }
        }

        return route('display.voice.file', ['hash' => $hash]);
    }

    /**
     * Return the on-disk path for a cached hash, or null if missing.
     */
    public function cachedPath(string $hash): ?string
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $hash)) {
            return null;
        }

        $path = 'tts/'.$hash.'.mp3';

        $absolute = Storage::disk('local')->path($path);
        clearstatcache(true, $absolute);

        return is_file($absolute) && filesize($absolute) > 0 && filemtime($absolute) >= now()->timestamp - self::CACHE_TTL_SECONDS ? $absolute : null;
    }

    private function effectiveConfig(string $engine, array $overrides): array
    {
        $value = static fn ($override, $default, string $fallback = ''): string => trim((string) $override) ?: (trim((string) $default) ?: $fallback);

        return match ($engine) {
            self::ENGINE_ELEVENLABS => [
                'voice_id' => $value($overrides['voice_id'] ?? null, config('services.elevenlabs.default_voice_id')),
                'base_url' => rtrim($value(null, config('services.elevenlabs.base_url'), 'https://api.elevenlabs.io'), '/'),
            ],
            self::ENGINE_GOOGLE => [
                'voice' => $value($overrides['voice'] ?? null, config('services.google_tts.default_voice'), 'ms-MY-Standard-A'),
                'language_code' => $value(null, config('services.google_tts.default_language_code'), 'ms-MY'),
            ],
            self::ENGINE_AZURE => [
                'voice' => $value($overrides['voice'] ?? null, config('services.azure_speech.default_voice'), 'ms-MY-YasminNeural'),
                'region' => $value(null, config('services.azure_speech.region'), 'southeastasia'),
            ],
            default => throw new RuntimeException('Enjin suara tidak sah.'),
        };
    }

    public function prune(): int
    {
        return Cache::lock('tts-prune', 120)->get(function (): int {
            $disk = Storage::disk('local');
            $directory = $disk->path('tts');
            if (! is_dir($directory)) return 0;
            $removed = 0;
            foreach (new \DirectoryIterator($directory) as $file) {
                if (! $file->isFile() || $file->getMTime() >= now()->timestamp - self::CACHE_TTL_SECONDS) continue;
                if (preg_match('/^([a-f0-9]{64})\.mp3$/', $file->getFilename(), $matches)) {
                    Cache::lock('tts-generation:'.$matches[1], 120)->get(function () use ($disk, $file, &$removed): void {
                        clearstatcache(true, $file->getPathname());
                        if (is_file($file->getPathname()) && filemtime($file->getPathname()) < now()->timestamp - self::CACHE_TTL_SECONDS) {
                            if ($disk->delete('tts/'.$file->getFilename())) $removed++;
                        }
                    });
                } elseif (preg_match('/^\.[a-f0-9]{64}\.[a-f0-9]{16}\.tmp$/', $file->getFilename())) {
                    if ($disk->delete('tts/'.$file->getFilename())) $removed++;
                }
            }

            return $removed;
        }) ?: 0;
    }

    /**
     * @param  array{voice_id?: ?string, voice?: ?string}  $voiceConfig
     */
    private function requestAudio(string $text, string $engine, array $voiceConfig): string
    {
        return match ($engine) {
            self::ENGINE_GOOGLE => $this->requestGoogle($text, $voiceConfig),
            self::ENGINE_AZURE => $this->requestAzure($text, $voiceConfig),
            self::ENGINE_ELEVENLABS => $this->requestElevenLabs($text, $voiceConfig),
            default => throw new RuntimeException('Enjin suara tidak sah.'),
        };
    }

    /**
     * @param  array{voice?: ?string}  $voiceConfig
     */
    private function requestAzure(string $text, array $voiceConfig): string
    {
        $key = (string) config('services.azure_speech.key');

        if ($key === '') {
            throw new RuntimeException('Kunci Azure Speech belum dikonfigurasi. Sila isi AZURE_SPEECH_KEY dalam fail .env.');
        }

        $region = $voiceConfig['region'];
        $voice = $voiceConfig['voice'] ?? (string) config('services.azure_speech.default_voice', 'ms-MY-YasminNeural');

        $url = 'https://'.$region.'.tts.speech.microsoft.com/cognitiveservices/v1';

        $response = Http::withHeaders([
            'Ocp-Apim-Subscription-Key' => $key,
            'Content-Type' => 'application/ssml+xml',
            'X-Microsoft-OutputFormat' => 'audio-24khz-96kbitrate-mono-mp3',
            'User-Agent' => 'PPDKU-CloudQMS',
        ])
            ->timeout(30)
            ->retry(2, 500)
            ->withBody($this->buildAzureSsml($text, $voice), 'application/ssml+xml')
            ->post($url);

        if (! $response->successful()) {
            Log::error('Azure TTS failed', ['status' => $response->status(), 'body' => $response->body()]);
            throw new RuntimeException('Gagal menjana suara Azure Speech (HTTP '.$response->status().').');
        }

        return $response->body();
    }

    private function buildAzureSsml(string $text, string $voice): string
    {
        $escaped = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<speak version="1.0" xmlns="http://www.w3.org/2001/10/synthesis" xmlns:mstts="https://www.w3.org/2001/mstts" xml:lang="ms-MY">'
            .'<voice name="'.htmlspecialchars($voice, ENT_XML1 | ENT_QUOTES, 'UTF-8').'">'
            .'<prosody rate="-5%">'.$escaped.'</prosody>'
            .'</voice></speak>';
    }

    /**
     * @param  array{voice?: ?string}  $voiceConfig
     */
    private function requestGoogle(string $text, array $voiceConfig): string
    {
        $credentialsPath = (string) config('services.google_tts.credentials_path');

        if ($credentialsPath === '') {
            throw new RuntimeException('Kredensial Google Cloud TTS belum dikonfigurasi. Sila isi GOOGLE_APPLICATION_CREDENTIALS dalam fail .env.');
        }

        if (! is_file($credentialsPath)) {
            throw new RuntimeException('Fail kredensial Google Cloud tidak dijumpai: '.$credentialsPath);
        }

        $credentials = json_decode((string) file_get_contents($credentialsPath), true);
        if (! is_array($credentials) || empty($credentials['client_email']) || empty($credentials['private_key'])) {
            throw new RuntimeException('Fail kredensial Google Cloud tidak sah (perlu client_email dan private_key).');
        }

        $token = $this->googleAccessToken($credentials);
        $voice = $voiceConfig['voice'] ?? (string) config('services.google_tts.default_voice', 'ms-MY-Wavenet-A');
        $languageCode = $voiceConfig['language_code'];

        $url = 'https://texttospeech.googleapis.com/v1/text:synthesize';

        $response = Http::withToken($token)
            ->accept('application/json')
            ->asJson()
            ->timeout(30)
            ->retry(2, 500)
            ->post($url, [
                'input' => ['text' => $text],
                'voice' => [
                    'languageCode' => $languageCode,
                    'name' => $voice,
                ],
                'audioConfig' => [
                    'audioEncoding' => 'MP3',
                    'speakingRate' => 0.95,
                    'pitch' => 0.0,
                ],
            ]);

        if (! $response->successful()) {
            Log::error('Google TTS failed', ['status' => $response->status(), 'body' => $response->body()]);
            throw new RuntimeException('Gagal menjana suara Google TTS (HTTP '.$response->status().').');
        }

        $audioContent = $response->json('audioContent');
        if (! is_string($audioContent) || $audioContent === '') {
            throw new RuntimeException('Respons Google TTS tidak mengandungi audio.');
        }

        return base64_decode($audioContent, true) ?: '';
    }

    /**
     * Exchange a service-account JSON key for a short-lived OAuth access token.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function googleAccessToken(array $credentials): string
    {
        $token = Cache::get('gtts:token');
        if (is_string($token) && $token !== '') {
            return $token;
        }

        $jwt = $this->buildJwt($credentials);
        $response = Http::asForm()
            ->timeout(30)
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Gagal mendapatkan token akses Google Cloud.');
        }

        $accessToken = $response->json('access_token');
        $expiresIn = (int) $response->json('expires_in', 3600);

        if (! is_string($accessToken)) {
            throw new RuntimeException('Respons token akses Google Cloud tidak sah.');
        }

        Cache::put('gtts:token', $accessToken, max(60, $expiresIn - 60));

        return $accessToken;
    }

    /**
     * Build a JWT assertion signed with the service account's RSA private key.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function buildJwt(array $credentials): string
    {
        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64UrlEncode(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/cloud-platform',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signatureInput = $header.'.'.$claims;
        $privateKey = $credentials['private_key'];

        $keyResource = openssl_pkey_get_private($privateKey);
        if ($keyResource === false) {
            throw new RuntimeException('Kunci peribadi service account Google tidak sah.');
        }

        openssl_sign($signatureInput, $signature, $keyResource, OPENSSL_ALGO_SHA256);

        return $signatureInput.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * @param  array{voice_id?: ?string}  $voiceConfig
     */
    private function requestElevenLabs(string $text, array $voiceConfig): string
    {
        $voiceId = $voiceConfig['voice_id'] ?? (string) config('services.elevenlabs.default_voice_id');

        if ($voiceId === '' || $voiceId === null) {
            throw new RuntimeException('ElevenLabs voice ID belum dikonfigurasi. Sila isi ELEVENLABS_DEFAULT_VOICE_ID atau pilih suara di Panel Admin.');
        }

        $apiKey = (string) config('services.elevenlabs.api_key');

        if ($apiKey === '') {
            throw new RuntimeException('Kunci API ElevenLabs belum dikonfigurasi. Sila isi ELEVENLABS_API_KEY dalam fail .env.');
        }

        $base = $voiceConfig['base_url'];
        $url = $base.'/v1/text-to-speech/'.$voiceId;

        $response = Http::withHeaders(['xi-api-key' => $apiKey])
            ->accept('audio/mpeg')
            ->asJson()
            ->timeout(30)
            ->retry(2, 500)
            ->post($url, [
                'text' => $text,
                'model_id' => 'eleven_multilingual_v2',
                'voice_settings' => [
                    'stability' => 0.5,
                    'similarity_boost' => 0.75,
                    'style' => 0.0,
                    'use_speaker_boost' => true,
                ],
            ]);

        if (! $response->successful()) {
            Log::error('ElevenLabs TTS failed', ['status' => $response->status(), 'body' => $response->body()]);
            throw new RuntimeException('Gagal menjana suara ElevenLabs (HTTP '.$response->status().').');
        }

        return $response->body();
    }

    /** Convert ticket notation into Malay digit words. */
    public function ticketToSpeech(string $ticketNo): string
    {
        if (ctype_digit($ticketNo)) {
            return implode(' ', array_map(fn (string $digit): string => match ($digit) {
                '0' => 'kosong', '1' => 'satu', '2' => 'dua', '3' => 'tiga', '4' => 'empat',
                '5' => 'lima', '6' => 'enam', '7' => 'tujuh', '8' => 'lapan', '9' => 'sembilan',
            }, str_split($ticketNo)));
        }

        $parts = explode('-', $ticketNo, 2);
        $prefix = $parts[0] ?? '';
        $digits = isset($parts[1]) ? str_split($parts[1]) : [];

        $words = array_map(fn (string $digit): string => match ($digit) {
            '0' => 'kosong', '1' => 'satu', '2' => 'dua', '3' => 'tiga', '4' => 'empat',
            '5' => 'lima', '6' => 'enam', '7' => 'tujuh', '8' => 'lapan', '9' => 'sembilan',
            default => $digit,
        }, $digits);

        return trim($prefix.' '.implode(' ', $words));
    }
}
