<?php

namespace App\Http\Controllers;

use App\Models\Counter;
use App\Models\DisplayMaterial;
use App\Models\QueueEvent;
use App\Models\SystemSetting;
use App\Services\CounterCatalogue;
use App\Services\QueueService;
use App\Services\TtsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DisplayController extends Controller
{
    private function getSettings(): array
    {
        $settings = SystemSetting::snapshot();
        $get = fn (string $key, ?string $default = null): ?string => $settings[$key] ?? $default;

        return [
            'ticker_text' => $get('ticker_text', 'Sila tunggu sehingga nombor giliran anda dipanggil di kaunter yang berkenaan. Terima kasih kerana menggunakan perkhidmatan '.config('qms.org_name').'.'),
            'flash_message' => $get('flash_message', ''),
            'flash_active' => $get('flash_active', '0') === '1',
            'chime_sound' => $get('chime_sound', 'doorbell'),
            'voice_enabled' => $get('voice_enabled', '1') === '1',
            'voice_engine' => $get('voice_engine', 'local'),
            'voice_id' => $get('voice_id'),
            'google_voice' => $get('google_voice'),
            'azure_voice' => $get('azure_voice'),
            'voice_enabled_ai' => $get('voice_enabled_ai', '0') === '1',
            'custom_audio_url' => $get('custom_audio_path') ? route('display.custom-audio') : null,
            'custom_audio_name' => $get('custom_audio_name'),
            'media_panel_enabled' => $get('media_panel_enabled', '0') === '1',
        ];
    }

    public function page(): View
    {
        return view('display', ['settings' => $this->getSettings()]);
    }

    public function state(QueueService $queues, CounterCatalogue $catalogue): JsonResponse
    {
        $queues->rollBusinessDay();
        $counters = $catalogue->query()
            ->where('tv_visible', true)->get()
            ->mapWithKeys(function (Counter $counter) use ($queues): array {
                $waiting = $queues->waiting($counter->code, 3);

                return [$counter->code => [
                    'name' => $counter->name,
                    'staff_name' => $counter->staff_name,
                    'service_type' => $counter->service_type,
                    'status' => $counter->status ?? 'OPEN',
                    'status_label' => $counter->statusLabel(),
                    'status_note' => $counter->status_note,
                    'is_active' => (bool) ($counter->is_active ?? true),
                    'services_handled' => $counter->services_handled,
                    'color_theme' => $counter->color_theme ?? 'blue',
                    'current' => $queues->current($counter->code)?->only(['ticket_no', 'status']),
                    'next' => $waiting->take(3)->pluck('ticket_no'),
                    'waiting_count' => $queues->waitingCount($counter->code),
                ]];
            });

        $latestCall = $this->todayCalls()->max('id') ?? 0;
        $recentCalls = $this->todayCalls()
            ->with('ticket')
            ->orderByDesc('id')
            ->limit(24)
            ->get()
            ->filter(fn (QueueEvent $event): bool => $event->ticket !== null)
            ->unique(fn (QueueEvent $event): string => $event->ticket->ticket_no.'|'.$event->ticket->counter_code)
            ->take(8)
            ->map(fn (QueueEvent $event): array => [
                'ticket_no' => $event->ticket->ticket_no,
                'counter_code' => $event->ticket->counter_code,
                'color_theme' => $counters->get($event->ticket->counter_code)['color_theme'] ?? 'blue',
                'time' => $event->created_at->format('g:i A'),
            ])
            ->values();

        return response()->json([
            'counters' => (object) $counters->all(),
            'latest_call_id' => $latestCall,
            'recent_calls' => $recentCalls,
            'settings' => $this->getSettings(),
        ]);
    }

    public function calls(Request $request, QueueService $queues): JsonResponse
    {
        $queues->rollBusinessDay();
        $after = max(0, (int) $request->query('after', 0));
        $events = $this->todayCalls()->with('ticket')->where('id', '>', $after)->orderBy('id')->limit(20)->get();

        return response()->json([
            'events' => $events->filter(fn (QueueEvent $event): bool => in_array($event->ticket?->status, ['CALLED', 'SERVING'], true))
                ->map(fn (QueueEvent $event): array => ['id' => $event->id, 'ticket_no' => $event->ticket->ticket_no, 'counter_code' => $event->ticket->counter_code, 'created_at' => $event->created_at->toIso8601String()])->values(),
            'cursor' => max($after, $events->last()?->id ?? $after),
        ])->header('Cache-Control', 'no-store');
    }

    private function todayCalls(): Builder
    {
        return QueueEvent::query()->whereIn('event_type', ['ticket_called', 'ticket_recalled'])
            ->where('created_at', '>=', today()->format('Y-m-d H:i:s'))
            ->whereHas('ticket', fn ($query) => $query->where('queue_date', today()->toDateString())
                ->whereHas('counter', fn ($counter) => $counter->where('tv_visible', true)));
    }

    public function media(): JsonResponse
    {
        $enabled = SystemSetting::get('media_panel_enabled', '0') === '1';
        $materials = $enabled
            ? DisplayMaterial::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        return response()->json(['enabled' => $enabled, 'materials' => $materials->map(fn (DisplayMaterial $material): array => [
            'id' => $material->id,
            'type' => $material->type,
            'category' => $material->category,
            'title' => $material->title,
            'body' => $material->body,
            'duration_seconds' => $material->duration_seconds,
            'loop' => $material->loop,
            'muted' => $material->muted,
            'image_fit' => $material->image_fit,
            'url' => in_array($material->type, ['image', 'video', 'pdf'], true) ? route('display.media.file', $material) : null,
        ])->values()]);
    }

    public function mediaFile(DisplayMaterial $material): BinaryFileResponse
    {
        abort_unless($material->is_active && in_array($material->type, ['image', 'video', 'pdf'], true) && $material->file_path !== null, 404);

        $path = Storage::disk('local')->path($material->file_path);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => $material->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function customAudioFile(): BinaryFileResponse
    {
        $path = SystemSetting::get('custom_audio_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $fullPath = Storage::disk('local')->path($path);
        $mime = mime_content_type($fullPath) ?: 'audio/mpeg';

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Resolve the configured TTS engine + voice overrides.
     *
     * @return array{engine: string, config: array<string, ?string>}
     */
    private function resolveEngine(): array
    {
        $engine = SystemSetting::get('voice_engine', 'local');
        $supported = [TtsService::ENGINE_ELEVENLABS, TtsService::ENGINE_GOOGLE, TtsService::ENGINE_AZURE];
        if (! in_array($engine, $supported, true)) {
            return ['engine' => TtsService::ENGINE_LOCAL, 'config' => []];
        }

        $voice = $engine === TtsService::ENGINE_GOOGLE
            ? SystemSetting::get('google_voice')
            : SystemSetting::get('azure_voice');

        return [
            'engine' => $engine,
            'config' => [
                'voice_id' => SystemSetting::get('voice_id'),
                'voice' => $voice,
            ],
        ];
    }

    /**
     * Generate (or fetch cached) AI voice for a ticket call and return its URL.
     */
    public function voice(Request $request, TtsService $tts, QueueService $queues): JsonResponse
    {
        if (! $request->filled(['event_id', 'ticket', 'counter'])) {
            return response()->json(['error' => 'Parameter event_id, ticket dan counter diperlukan.'], 400);
        }

        $data = $request->validate([
            'event_id' => ['required', 'integer', 'min:1'],
            'ticket' => ['required', 'string', 'max:32'],
            'counter' => ['required', 'string', 'max:5', 'alpha_num'],
        ]);
        $queues->rollBusinessDay();
        $event = QueueEvent::query()->with('ticket')
            ->whereKey($data['event_id'])
            ->whereIn('event_type', ['ticket_called', 'ticket_recalled'])
            ->whereHas('ticket', fn ($query) => $query
                ->where('ticket_no', $data['ticket'])
                ->where('counter_code', $data['counter'])
                ->where('queue_date', today()->toDateString())
                ->whereIn('status', ['CALLED', 'SERVING']))
            ->first();
        if ($event === null) {
            return response()->json(['error' => 'Panggilan giliran tidak sah atau tidak lagi aktif.'], 404);
        }

        $spoken = $tts->ticketToSpeech($event->ticket->ticket_no);
        $text = 'Nombor '.$spoken.', sila ke kaunter '.$event->ticket->counter_code.'.';

        try {
            ['engine' => $engine, 'config' => $config] = $this->resolveEngine();
            if ($engine === TtsService::ENGINE_LOCAL) {
                return response()->json(['error' => 'Enjin suara AI belum dipilih. Pilih Azure/Google/ElevenLabs di Panel Admin terlebih dahulu.'], 400);
            }
            $url = $tts->synthesize($text, $engine, $config);

            return response()->json(['url' => $url, 'text' => $text]);
        } catch (\Throwable $e) {
            Log::warning('Display voice generation failed', ['event_id' => $event->id, 'exception' => $e]);

            return response()->json(['error' => 'Suara giliran tidak dapat dijana. Sila cuba semula.'], 503);
        }
    }

    /**
     * Synthesize arbitrary text (admin-only, for testing preset scripts).
     */
    public function voiceText(Request $request, TtsService $tts): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $data = $request->validate(['text' => ['required', 'string', 'max:500']]);

        try {
            ['engine' => $engine, 'config' => $config] = $this->resolveEngine();
            if ($engine === TtsService::ENGINE_LOCAL) {
                return response()->json(['error' => 'Enjin suara AI belum dipilih. Pilih Azure/Google/ElevenLabs di Panel Admin terlebih dahulu.'], 400);
            }
            $url = $tts->synthesize($data['text'], $engine, $config);

            return response()->json(['url' => $url]);
        } catch (\Throwable $e) {
            Log::warning('Admin voice sample generation failed', ['user_id' => $request->user()->id, 'exception' => $e]);

            return response()->json(['error' => 'Sampel suara tidak dapat dijana. Sila cuba semula.'], 503);
        }
    }

    public function voiceFile(string $hash, TtsService $tts): BinaryFileResponse
    {
        $path = $tts->cachedPath($hash);
        abort_unless($path !== null, 404);

        return response()->file($path, [
            'Content-Type' => 'audio/mpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }
}
