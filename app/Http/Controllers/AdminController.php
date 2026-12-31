<?php

namespace App\Http\Controllers;

use App\Models\CheckinToken;
use App\Models\Counter;
use App\Models\DisplayMaterial;
use App\Models\QueueTicket;
use App\Models\SystemSetting;
use App\Models\TicketFeedback;
use App\Services\CheckinService;
use App\Services\CounterCatalogue;
use App\Services\QueueService;
use App\Services\VisitorUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403);
    }

    public function index(Request $request, QueueService $queues, CounterCatalogue $catalogue): View
    {
        $this->guard($request);
        $queues->rollBusinessDay();
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'basis' => ['nullable', 'in:queue_date,business_date'],
            'counter' => ['nullable', 'string', 'exists:counters,code'],
            'service' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'in:WAITING,CALLED,SERVING,COMPLETED,SKIPPED,CANCELLED'],
            'ticket' => ['nullable', 'string', 'max:32'],
        ]);
        $history = QueueTicket::query()->where($filters['basis'] ?? 'queue_date', $filters['date'] ?? today()->toDateString());
        foreach (['counter' => 'counter_code', 'service' => 'service_type', 'status' => 'status'] as $filter => $column) {
            if (! empty($filters[$filter])) {
                $history->where($column, $filters[$filter]);
            }
        }
        if (! empty($filters['ticket'])) {
            $history->where('ticket_no', 'like', '%'.addcslashes(trim($filters['ticket']), '%_\\').'%');
        }
        $tickets = $history->orderByDesc('created_at')->orderByDesc('id')->paginate(50)->withQueryString()->fragment('ticket-history');
        $counters = $catalogue->query()->with('users')->get();
        // SQLite aggregates avoid hydrating the entire day's history.
        $counts = "COUNT(*) AS total, SUM(CASE WHEN status = 'COMPLETED' THEN 1 ELSE 0 END) AS completed, ".
            "SUM(CASE WHEN status = 'SKIPPED' THEN 1 ELSE 0 END) AS skipped, SUM(CASE WHEN status = 'WAITING' THEN 1 ELSE 0 END) AS waiting";
        $stats = (array) $queues->dayQuery()->selectRaw($counts.
            ', AVG(CASE WHEN called_at IS NOT NULL THEN MIN(480.0, MAX(0.0, (julianday(called_at) - julianday(created_at)) * 1440)) END) AS average_wait'.
            ', AVG(CASE WHEN completed_at IS NOT NULL AND serving_at IS NOT NULL THEN MIN(240.0, MAX(0.0, (julianday(completed_at) - julianday(serving_at)) * 1440)) END) AS average_service')->toBase()->first();
        foreach (['total', 'completed', 'skipped', 'waiting'] as $key) {
            $stats[$key] = (int) ($stats[$key] ?? 0);
        }
        $counterStats = $queues->dayQuery()->selectRaw('counter_code, '.$counts)->groupBy('counter_code')->get()->keyBy('counter_code');
        $materials = DisplayMaterial::query()->orderBy('sort_order')->orderBy('id')->get();
        $active = CheckinToken::query()->whereNull('revoked_at')->where('expires_at', '>', now())->latest()->first();
        $activeUrl = null;
        try {
            $visitorUrls = app(VisitorUrl::class);
            $qrWarning = $visitorUrls->warning();
            if ($active) {
                $activeUrl = $visitorUrls->checkin(Crypt::decryptString($active->token_ciphertext));
            }
        } catch (\InvalidArgumentException $e) {
            $qrWarning = $e->getMessage();
        }
        $settings = SystemSetting::snapshot();
        $get = fn (string $key, ?string $default = null): ?string => $settings[$key] ?? $default;

        $displaySettings = [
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

        $feedbackQrLinks = [];
        try {
            $vUrl = app(VisitorUrl::class);
            foreach ($counters as $c) {
                $feedbackQrLinks[$c->code] = $vUrl->feedback($c->code);
            }
            $feedbackQrLinks['_all'] = $vUrl->feedback();
        } catch (\InvalidArgumentException) {
            foreach ($counters as $c) {
                $feedbackQrLinks[$c->code] = route('feedback.show', $c->code);
            }
            $feedbackQrLinks['_all'] = route('feedback.show');
        }

        return view('admin.index', [
            'tickets' => $tickets,
            'counters' => $counters,
            'services' => $catalogue->services(),
            'stats' => $stats,
            'counterStats' => $counterStats,
            'currentTickets' => $counters->mapWithKeys(fn (Counter $counter): array => [$counter->code => $queues->current($counter->code)]),
            'materials' => $materials,
            'mediaUploadLimitKb' => DisplayMaterialController::maxUploadKilobytes(),
            'activeToken' => $active,
            'activeUrl' => $activeUrl,
            'feedbackQrLinks' => $feedbackQrLinks,
            'qrWarning' => $qrWarning,
            'historyFilters' => $filters,
            'newStatusUrl' => $request->session()->get('new_status_url'),
            'displaySettings' => $displaySettings,
        ]);
    }

    public function stats(Request $request, QueueService $queues): JsonResponse
    {
        $this->guard($request);
        $queues->rollBusinessDay();
        $counts = "COUNT(*) AS total, SUM(CASE WHEN status = 'COMPLETED' THEN 1 ELSE 0 END) AS completed, ".
            "SUM(CASE WHEN status = 'SKIPPED' THEN 1 ELSE 0 END) AS skipped, SUM(CASE WHEN status = 'WAITING' THEN 1 ELSE 0 END) AS waiting";
        $stats = (array) $queues->dayQuery()->selectRaw($counts.
            ', AVG(CASE WHEN called_at IS NOT NULL THEN MIN(480.0, MAX(0.0, (julianday(called_at) - julianday(created_at)) * 1440)) END) AS average_wait'.
            ', AVG(CASE WHEN completed_at IS NOT NULL AND serving_at IS NOT NULL THEN MIN(240.0, MAX(0.0, (julianday(completed_at) - julianday(serving_at)) * 1440)) END) AS average_service')->toBase()->first();
        foreach (['total', 'completed', 'skipped', 'waiting'] as $key) {
            $stats[$key] = (int) ($stats[$key] ?? 0);
        }

        return response()->json(['stats' => $stats])->header('Cache-Control', 'no-store');
    }

    public function analytics(Request $request, CounterCatalogue $catalogue): JsonResponse
    {
        $this->guard($request);
        $data = $this->validateAnalyticsFilters($request);

        return response()->json($this->buildAnalytics($data['from'], $data['to'], $data['counter'], $catalogue))
            ->header('Cache-Control', 'no-store');
    }

    public function reportPdf(Request $request, CounterCatalogue $catalogue): View
    {
        $this->guard($request);
        $data = $this->validateAnalyticsFilters($request);

        return view('admin.report-pdf', [
            'analytics' => $this->buildAnalytics($data['from'], $data['to'], $data['counter'], $catalogue),
            'generatedBy' => $request->user()->name,
            'generatedAt' => now()->locale('ms')->translatedFormat('j F Y, g:i A'),
        ]);
    }

    public function staffReports(Request $request, QueueService $queues, CounterCatalogue $catalogue): View
    {
        $queues->rollBusinessDay();
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'basis' => ['nullable', 'in:queue_date,business_date'],
            'counter' => ['nullable', 'string', 'exists:counters,code'],
            'service' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'in:WAITING,CALLED,SERVING,COMPLETED,SKIPPED,CANCELLED'],
            'ticket' => ['nullable', 'string', 'max:32'],
        ]);
        $history = QueueTicket::query()->where($filters['basis'] ?? 'queue_date', $filters['date'] ?? today()->toDateString());
        foreach (['counter' => 'counter_code', 'service' => 'service_type', 'status' => 'status'] as $filter => $column) {
            if (! empty($filters[$filter])) {
                $history->where($column, $filters[$filter]);
            }
        }
        if (! empty($filters['ticket'])) {
            $history->where('ticket_no', 'like', '%'.addcslashes(trim($filters['ticket']), '%_\\').'%');
        }
        $tickets = $history->orderByDesc('created_at')->orderByDesc('id')->paginate(50)->withQueryString()->fragment('ticket-history');
        $counters = $catalogue->query()->get();
        $counts = "COUNT(*) AS total, SUM(CASE WHEN status = 'COMPLETED' THEN 1 ELSE 0 END) AS completed, ".
            "SUM(CASE WHEN status = 'SKIPPED' THEN 1 ELSE 0 END) AS skipped, SUM(CASE WHEN status = 'WAITING' THEN 1 ELSE 0 END) AS waiting";
        $stats = (array) $queues->dayQuery()->selectRaw($counts.
            ', AVG(CASE WHEN called_at IS NOT NULL THEN MIN(480.0, MAX(0.0, (julianday(called_at) - julianday(created_at)) * 1440)) END) AS average_wait'.
            ', AVG(CASE WHEN completed_at IS NOT NULL AND serving_at IS NOT NULL THEN MIN(240.0, MAX(0.0, (julianday(completed_at) - julianday(serving_at)) * 1440)) END) AS average_service')->toBase()->first();
        foreach (['total', 'completed', 'skipped', 'waiting'] as $key) {
            $stats[$key] = (int) ($stats[$key] ?? 0);
        }
        $counterStats = $queues->dayQuery()->selectRaw('counter_code, '.$counts)->groupBy('counter_code')->get()->keyBy('counter_code');

        return view('staff.reports', [
            'tickets' => $tickets,
            'counters' => $counters,
            'stats' => $stats,
            'counterStats' => $counterStats,
            'historyFilters' => $filters,
        ]);
    }

    public function staffAnalytics(Request $request, CounterCatalogue $catalogue): JsonResponse
    {
        $data = $this->validateAnalyticsFilters($request);

        return response()->json($this->buildAnalytics($data['from'], $data['to'], $data['counter'], $catalogue))
            ->header('Cache-Control', 'no-store');
    }

    public function staffReportPdf(Request $request, CounterCatalogue $catalogue): View
    {
        $data = $this->validateAnalyticsFilters($request);

        return view('admin.report-pdf', [
            'analytics' => $this->buildAnalytics($data['from'], $data['to'], $data['counter'], $catalogue),
            'generatedBy' => $request->user()->name,
            'generatedAt' => now()->locale('ms')->translatedFormat('j F Y, g:i A'),
            'backUrl' => route('staff.reports').'#counter-stats',
            'backLabel' => '← Kembali ke Laporan',
            'signoffRole' => ($request->user()->isAdmin() ? 'Pentadbir 1Stop QMS · ' : 'Petugas Kaunter 1Stop QMS · ').config('qms.org_short_name'),
        ]);
    }

    public function staffExportHistory(Request $request): StreamedResponse
    {
        return $this->streamHistoryCsv($request);
    }

    public function exportAnalyticsCsv(Request $request): StreamedResponse
    {
        $this->guard($request);

        return $this->streamAnalyticsCsv($request);
    }

    public function staffExportAnalyticsCsv(Request $request): StreamedResponse
    {
        return $this->streamAnalyticsCsv($request);
    }

    private function streamAnalyticsCsv(Request $request): StreamedResponse
    {
        $data = $this->validateAnalyticsFilters($request);
        $rows = QueueTicket::query()
            ->whereBetween('queue_date', [$data['from'], $data['to']])
            ->when($data['counter'] !== null, fn ($q) => $q->where('counter_code', $data['counter']))
            ->orderBy('queue_date')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $suffix = $data['from'] === $data['to'] ? $data['from'] : $data['from'].'-hingga-'.$data['to'];
        $filename = 'laporan-giliran-'.$suffix.($data['counter'] ? '-kaunter-'.$data['counter'] : '').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nombor Tiket', 'Kaunter', 'Urusan', 'Status', 'Tarikh Asal', 'Hari Operasi', 'Masa Daftar', 'Masa Dipanggil', 'Masa Mula Layan', 'Masa Selesai', 'Status Cetak']);
            foreach ($rows as $ticket) {
                fputcsv($out, [
                    $ticket->ticket_no,
                    $ticket->counter_code,
                    $ticket->service_type,
                    $ticket->status,
                    $ticket->business_date,
                    $ticket->queue_date,
                    $ticket->created_at?->format('Y-m-d H:i:s'),
                    $ticket->called_at?->format('Y-m-d H:i:s'),
                    $ticket->serving_at?->format('Y-m-d H:i:s'),
                    $ticket->completed_at?->format('Y-m-d H:i:s'),
                    $ticket->print_status ?? '',
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array{from: string, to: string, counter: ?string} */
    private function validateAnalyticsFilters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'counter' => ['nullable', 'string', 'exists:counters,code'],
        ]);
        $today = today()->toDateString();
        $from = $validated['from'] ?? $today;
        $to = $validated['to'] ?? $from;
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to, 'counter' => $validated['counter'] ?? null];
    }

    private function buildAnalytics(string $from, string $to, ?string $counterCode, CounterCatalogue $catalogue): array
    {
        $counters = $catalogue->query()->get();
        $tickets = QueueTicket::query()
            ->whereBetween('queue_date', [$from, $to])
            ->when($counterCode !== null, fn ($q) => $q->where('counter_code', $counterCode))
            ->get(['queue_date', 'counter_code', 'service_type', 'status', 'created_at', 'called_at', 'serving_at', 'completed_at']);

        $total = $tickets->count();
        $completed = $tickets->where('status', 'COMPLETED')->count();
        $waiting = $tickets->where('status', 'WAITING')->count();
        $active = $tickets->whereIn('status', ['CALLED', 'SERVING'])->count();
        $skipped = $tickets->where('status', 'SKIPPED')->count();
        $cancelled = $tickets->where('status', 'CANCELLED')->count();

        $waitMins = $tickets->filter(fn (QueueTicket $t) => $t->called_at && $t->created_at && $t->called_at->gte($t->created_at))
            ->map(fn (QueueTicket $t) => min(480.0, $t->created_at->diffInSeconds($t->called_at) / 60.0));
        $serviceMins = $tickets->filter(fn (QueueTicket $t) => $t->completed_at && ($t->serving_at || $t->called_at))
            ->map(function (QueueTicket $t): float {
                $start = $t->serving_at ?? $t->called_at;

                return $start && $t->completed_at->gte($start) ? min(240.0, $start->diffInSeconds($t->completed_at) / 60.0) : 0.0;
            });

        $hourlyMap = [];
        for ($h = 8; $h <= 17; $h++) {
            $hourlyMap[$h] = 0;
        }
        foreach ($tickets as $t) {
            if (! $t->created_at) {
                continue;
            }
            $h = (int) $t->created_at->format('G');
            if ($h >= 8 && $h <= 17) {
                $hourlyMap[$h]++;
            }
        }
        $formatHour12 = static function (int $hour, bool $short = false): string {
            $period = $hour >= 12 ? 'PM' : 'AM';
            $hour12 = $hour % 12;
            if ($hour12 === 0) {
                $hour12 = 12;
            }

            return $short ? "{$hour12} {$period}" : "{$hour12}:00 {$period}";
        };

        $hourly = [];
        $peakHour = null;
        $peakCount = 0;
        foreach ($hourlyMap as $h => $count) {
            $hourly[] = [
                'hour' => $h,
                'label' => $formatHour12($h),
                'short' => $formatHour12($h, true),
                'count' => $count,
            ];
            if ($count > $peakCount) {
                $peakCount = $count;
                $peakHour = sprintf('%s – %s', $formatHour12($h), $formatHour12($h + 1));
            }
        }

        $byCounter = $counters
            ->when($counterCode !== null, fn ($c) => $c->where('code', $counterCode))
            ->map(function (Counter $c) use ($tickets): array {
                $subset = $tickets->where('counter_code', $c->code);
                $cTotal = $subset->count();
                $cCompleted = $subset->where('status', 'COMPLETED')->count();
                $cWait = $subset->filter(fn (QueueTicket $t) => $t->called_at && $t->created_at && $t->called_at->gte($t->created_at))
                    ->map(fn (QueueTicket $t) => min(480.0, $t->created_at->diffInSeconds($t->called_at) / 60.0));
                $cService = $subset->filter(fn (QueueTicket $t) => $t->completed_at && ($t->serving_at || $t->called_at))
                    ->map(function (QueueTicket $t): float {
                        $start = $t->serving_at ?? $t->called_at;

                        return $start && $t->completed_at->gte($start) ? min(240.0, $start->diffInSeconds($t->completed_at) / 60.0) : 0.0;
                    });

                return [
                    'code' => $c->code,
                    'name' => $c->name,
                    'color' => $c->themeColor(),
                    'total' => $cTotal,
                    'completed' => $cCompleted,
                    'waiting' => $subset->where('status', 'WAITING')->count(),
                    'active' => $subset->whereIn('status', ['CALLED', 'SERVING'])->count(),
                    'skipped' => $subset->where('status', 'SKIPPED')->count(),
                    'cancelled' => $subset->where('status', 'CANCELLED')->count(),
                    'completion_rate' => $cTotal > 0 ? round(($cCompleted / $cTotal) * 100, 1) : 0.0,
                    'avg_wait' => $cWait->count() > 0 ? round($cWait->avg(), 1) : null,
                    'avg_service' => $cService->count() > 0 ? round($cService->avg(), 1) : null,
                ];
            })->values()->all();

        $byService = $tickets->groupBy('service_type')
            ->map(fn ($group, $service): array => [
                'service' => (string) $service,
                'total' => $group->count(),
                'completed' => $group->where('status', 'COMPLETED')->count(),
                'share' => $total > 0 ? round(($group->count() / $total) * 100, 1) : 0.0,
            ])
            ->sortByDesc('total')
            ->values()
            ->all();

        $fromDate = \Illuminate\Support\Carbon::parse($from)->startOfDay();
        $toDate = \Illuminate\Support\Carbon::parse($to)->startOfDay();
        $spanDays = (int) $fromDate->diffInDays($toDate) + 1;
        $isFullMonth = $fromDate->day === 1
            && $fromDate->year === $toDate->year
            && $fromDate->month === $toDate->month
            && ($toDate->isSameDay($fromDate->copy()->endOfMonth()) || $toDate->isSameDay(today()));
        $periodType = $spanDays === 1
            ? 'daily'
            : ($isFullMonth ? 'monthly' : ($spanDays === 7 ? 'weekly' : 'custom'));
        $periodTitle = match ($periodType) {
            'daily' => 'LAPORAN PRESTASI HARIAN SISTEM GILIRAN DIGITAL (1STOP QMS)',
            'weekly' => 'LAPORAN PRESTASI MINGGUAN SISTEM GILIRAN DIGITAL (1STOP QMS)',
            'monthly' => 'LAPORAN PRESTASI BULANAN SISTEM GILIRAN DIGITAL (1STOP QMS)',
            default => 'LAPORAN ANALISIS PRESTASI SISTEM GILIRAN DIGITAL (1STOP QMS)',
        };

        $sameMonth = $fromDate->year === $toDate->year && $fromDate->month === $toDate->month;
        $dailyAxisLabel = $spanDays <= 7
            ? 'Paksi X: Hari & Tarikh'
            : ($sameMonth && $spanDays <= 31
                ? 'Paksi X: Tarikh (Haribulan · '.$fromDate->copy()->locale('ms')->translatedFormat('F Y').')'
                : 'Paksi X: Tarikh (Hari/Bulan)');

        $dailyGrouped = $tickets->groupBy('queue_date');
        $daily = [];
        $operatingDays = 0;
        $peakDay = null;
        $peakDayLabel = null;
        $peakDayCount = 0;
        if ($spanDays > 1) {
            $dates = $spanDays <= 31
                ? collect(range(0, $spanDays - 1))->map(fn (int $offset): string => $fromDate->copy()->addDays($offset)->toDateString())
                : $dailyGrouped->keys()->sort()->values();
            foreach ($dates as $d) {
                $group = $dailyGrouped->get($d, collect());
                $dTotal = $group->count();
                $dCompleted = $group->where('status', 'COMPLETED')->count();
                if ($dTotal > 0) {
                    $operatingDays++;
                }
                $cDate = \Illuminate\Support\Carbon::parse($d)->locale('ms');
                if ($dTotal > $peakDayCount) {
                    $peakDayCount = $dTotal;
                    $peakDay = $d;
                    $peakDayLabel = $cDate->translatedFormat('l, j M Y');
                }
                $daily[] = [
                    'date' => $d,
                    'label' => $spanDays <= 7 ? $cDate->translatedFormat('D j/n') : $cDate->format('j/n'),
                    'short' => $spanDays <= 7
                        ? $cDate->translatedFormat('D')
                        : ($sameMonth ? $cDate->format('j') : $cDate->format('j/n')),
                    'total' => $dTotal,
                    'completed' => $dCompleted,
                ];
            }
        } else {
            $operatingDays = $total > 0 ? 1 : 0;
        }
        $avgPerDay = $operatingDays > 0 ? round($total / $operatingDays, 1) : 0.0;

        $feedbackRows = TicketFeedback::query()
            ->active()
            ->whereBetween('feedback_date', [$from, $to])
            ->when($counterCode !== null, fn ($q) => $q->where('counter_code', $counterCode))
            ->orderByDesc('created_at')
            ->get(['counter_code', 'rating', 'comment', 'source', 'feedback_date', 'created_at']);
        $fbCount = $feedbackRows->count();
        $fbAvg = $fbCount > 0 ? round((float) $feedbackRows->avg('rating'), 2) : null;
        $fbSatisfied = $feedbackRows->where('rating', '>=', 4)->count();
        $fbCsat = $fbCount > 0 ? round(($fbSatisfied / $fbCount) * 100, 1) : null;
        $fbDist = [];
        foreach (TicketFeedback::scale() as $score => $meta) {
            $cnt = $feedbackRows->where('rating', $score)->count();
            $fbDist[] = [
                'score' => $score,
                'emoji' => $meta['emoji'],
                'label' => $meta['label'],
                'count' => $cnt,
                'share' => $fbCount > 0 ? round(($cnt / $fbCount) * 100, 1) : 0.0,
            ];
        }
        $fbRecent = $feedbackRows->take(5)->map(fn (TicketFeedback $fb): array => [
            'counter_code' => $fb->counter_code,
            'rating' => $fb->rating,
            'emoji' => TicketFeedback::scale()[$fb->rating]['emoji'] ?? '⭐',
            'comment' => $fb->comment,
            'date' => $fb->feedback_date,
        ])->values()->all();

        return [
            'filters' => [
                'from' => $from,
                'to' => $to,
                'counter' => $counterCode,
                'span_days' => $spanDays,
                'period_type' => $periodType,
                'period_title' => $periodTitle,
                'daily_axis_label' => $dailyAxisLabel,
            ],
            'summary' => [
                'total' => $total,
                'completed' => $completed,
                'waiting' => $waiting,
                'active' => $active,
                'skipped' => $skipped,
                'cancelled' => $cancelled,
                'completion_rate' => $total > 0 ? round(($completed / $total) * 100, 1) : 0.0,
                'avg_wait' => $waitMins->count() > 0 ? round($waitMins->avg(), 1) : null,
                'avg_service' => $serviceMins->count() > 0 ? round($serviceMins->avg(), 1) : null,
                'peak_hour' => $peakHour,
                'peak_count' => $peakCount,
                'operating_days' => $operatingDays,
                'avg_per_day' => $avgPerDay,
                'peak_day' => $peakDay,
                'peak_day_label' => $peakDayLabel,
                'peak_day_count' => $peakDayCount,
            ],
            'statuses' => [
                ['key' => 'completed', 'label' => 'Selesai', 'count' => $completed, 'color' => '#16a34a'],
                ['key' => 'waiting', 'label' => 'Menunggu', 'count' => $waiting, 'color' => '#0284c7'],
                ['key' => 'active', 'label' => 'Dipanggil', 'count' => $active, 'color' => '#f59e0b'],
                ['key' => 'skipped', 'label' => 'Dilangkau', 'count' => $skipped, 'color' => '#64748b'],
                ['key' => 'cancelled', 'label' => 'Dibatalkan', 'count' => $cancelled, 'color' => '#dc2626'],
            ],
            'hourly' => $hourly,
            'daily' => $daily,
            'counters' => $byCounter,
            'services' => $byService,
            'feedback' => [
                'count' => $fbCount,
                'avg_rating' => $fbAvg,
                'csat_rate' => $fbCsat,
                'distribution' => $fbDist,
                'recent' => $fbRecent,
            ],
        ];
    }

    public function exportHistory(Request $request): StreamedResponse
    {
        $this->guard($request);

        return $this->streamHistoryCsv($request);
    }

    private function streamHistoryCsv(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'basis' => ['nullable', 'in:queue_date,business_date'],
            'counter' => ['nullable', 'string', 'exists:counters,code'],
            'service' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'in:WAITING,CALLED,SERVING,COMPLETED,SKIPPED,CANCELLED'],
            'ticket' => ['nullable', 'string', 'max:32'],
        ]);
        $date = $filters['date'] ?? today()->toDateString();
        $query = QueueTicket::query()->where($filters['basis'] ?? 'queue_date', $date);
        foreach (['counter' => 'counter_code', 'service' => 'service_type', 'status' => 'status'] as $filter => $column) {
            if (! empty($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }
        if (! empty($filters['ticket'])) {
            $query->where('ticket_no', 'like', '%'.addcslashes(trim($filters['ticket']), '%_\\').'%');
        }
        $rows = $query->orderBy('created_at')->orderBy('id')->get();
        $filename = 'sejarah-giliran-'.$date.'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nombor Tiket', 'Kaunter', 'Urusan', 'Status', 'Tarikh Asal', 'Hari Operasi', 'Masa Daftar', 'Masa Dipanggil', 'Masa Mula Layan', 'Masa Selesai', 'Status Cetak']);
            foreach ($rows as $ticket) {
                fputcsv($out, [
                    $ticket->ticket_no,
                    $ticket->counter_code,
                    $ticket->service_type,
                    $ticket->status,
                    $ticket->business_date,
                    $ticket->queue_date,
                    $ticket->created_at?->format('Y-m-d H:i:s'),
                    $ticket->called_at?->format('Y-m-d H:i:s'),
                    $ticket->serving_at?->format('Y-m-d H:i:s'),
                    $ticket->completed_at?->format('Y-m-d H:i:s'),
                    $ticket->print_status ?? '',
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function qrPoster(Request $request): View
    {
        $this->guard($request);
        $active = CheckinToken::query()->whereNull('revoked_at')->where('expires_at', '>', now())->latest()->first();
        $activeUrl = null;
        if ($active) {
            try {
                $activeUrl = app(VisitorUrl::class)->checkin(Crypt::decryptString($active->token_ciphertext));
            } catch (\InvalidArgumentException) {
                $activeUrl = null;
            }
        }

        return view('admin.qr-poster', [
            'activeToken' => $active,
            'activeUrl' => $activeUrl,
        ]);
    }

    public function bulkCancelTickets(Request $request, QueueService $queues): RedirectResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'counter' => ['nullable', 'string', 'exists:counters,code'],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
            'confirm_text' => ['required', 'in:BATAL'],
        ], [
            'confirm_text.in' => 'Sila taip BATAL dengan huruf besar untuk mengesahkan pembatalan kelompok.',
        ]);

        $count = $queues->bulkCancel(
            $request->user()->id,
            trim($data['reason']),
            $data['counter'] ?: null,
            ['WAITING', 'CALLED'],
        );

        return redirect()->to(route('admin').'#ticket-history')
            ->with('success', $count > 0 ? "{$count} tiket menunggu/dipanggil telah dibatalkan secara kelompok dengan rekod audit." : 'Tiada tiket menunggu atau dipanggil untuk dibatalkan.');
    }

    public function rotateToken(Request $request, CheckinService $checkins): RedirectResponse
    {
        $this->guard($request);
        $checkins->rotate($request->user()->id);

        return redirect()->route('admin')->with('success', 'Sesi check-in hari ini berjaya dijana. Paparkan QR ini di pejabat.');
    }

    public function createTicket(Request $request, QueueService $queues, CounterCatalogue $catalogue): RedirectResponse
    {
        $this->guard($request);
        $data = $request->validate($catalogue->ticketRules());
        $visitorToken = Str::random(64);
        $ticket = $queues->createTicket($data['counter'], $data['service_type'], $visitorToken, $request->user()->id);

        return back()->with('new_status_url', route('queue.status', $visitorToken))->with('success', 'Tiket kecemasan '.$ticket->ticket_no.' dijana.');
    }

    public function cancelTicket(Request $request, QueueTicket $ticket, QueueService $queues): RedirectResponse
    {
        $this->guard($request);
        $data = $this->ticketSnapshot($request);
        $this->requireTicketId($ticket, $data);
        $queues->cancel($ticket, $request->user()->id, $data['expected_status'], (int) $data['expected_version']);

        return back()->with('success', 'Tiket dibatalkan.');
    }

    public function skipTicket(Request $request, QueueTicket $ticket, QueueService $queues): RedirectResponse
    {
        $this->guard($request);
        $data = $this->ticketSnapshot($request);
        $this->requireTicketId($ticket, $data);
        $queues->act($ticket, 'skip', $request->user()->id, $data['expected_status'], (int) $data['expected_version']);

        return back()->with('success', 'Tiket dilangkau.');
    }

    public function updateDisplaySettings(Request $request): RedirectResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'ticker_text' => ['required', 'string', 'max:500'],
            'chime_sound' => ['required', 'in:doorbell,harmonic,single,custom,mute'],
            'voice_enabled' => ['required', 'in:0,1'],
            'voice_engine' => ['required', 'in:local,ai,google,azure'],
            'voice_id' => ['nullable', 'string', 'max:100'],
            'google_voice' => ['nullable', 'string', 'max:100'],
            'azure_voice' => ['nullable', 'string', 'max:100'],
        ]);

        if ($data['chime_sound'] === 'custom' && ! SystemSetting::get('custom_audio_path')) {
            return back()->withInput()->with('error', 'Sila muat naik fail audio tersuai terlebih dahulu sebelum memilih mod Custom Audio.');
        }

        SystemSetting::set('ticker_text', $data['ticker_text']);
        SystemSetting::set('chime_sound', $data['chime_sound']);
        SystemSetting::set('voice_enabled', $data['voice_enabled']);
        SystemSetting::set('voice_engine', $data['voice_engine']);
        SystemSetting::set('voice_id', $data['voice_id'] ?? null);
        SystemSetting::set('google_voice', $data['google_voice'] ?? null);
        SystemSetting::set('azure_voice', $data['azure_voice'] ?? null);
        SystemSetting::set('voice_enabled_ai', in_array($data['voice_engine'], ['ai', 'google', 'azure'], true) ? '1' : '0');

        return back()->with('success', 'Tetapan paparan TV berjaya dikemas kini.');
    }

    public function uploadCustomAudio(Request $request): RedirectResponse
    {
        $this->guard($request);
        $request->validate([
            'audio_file' => ['required', 'file', 'mimes:mp3,wav,ogg,m4a,aac', 'max:10240'],
        ]);

        $file = $request->file('audio_file');
        $path = $file->store('custom-audio', 'local');
        if (! $path) {
            throw new \RuntimeException('Penyimpanan audio gagal.');
        }
        try {
            $oldPath = DB::transaction(function () use ($path, $file): ?string {
                $this->lockAudioSettings();
                $old = SystemSetting::get('custom_audio_path');
                SystemSetting::set('custom_audio_path', $path);
                SystemSetting::set('custom_audio_name', $file->getClientOriginalName());
                SystemSetting::set('chime_sound', 'custom');

                return $old;
            }, 5);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        if ($oldPath) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($oldPath));
        }

        return back()->with('success', 'Fail audio tersuai berjaya dimuat naik ('.$file->getClientOriginalName().') dan ditetapkan sebagai loceng TV.');
    }

    public function deleteCustomAudio(Request $request): RedirectResponse
    {
        $this->guard($request);

        $oldPath = DB::transaction(function (): ?string {
            $this->lockAudioSettings();
            $old = SystemSetting::get('custom_audio_path');
            SystemSetting::set('custom_audio_path', null);
            SystemSetting::set('custom_audio_name', null);
            if (SystemSetting::get('chime_sound') === 'custom') {
                SystemSetting::set('chime_sound', 'doorbell');
            }

            return $old;
        }, 5);
        if ($oldPath) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($oldPath));
        }

        return back()->with('success', 'Fail audio tersuai dipadam. Mod loceng dikembalikan ke Loceng Ding-Dong Rasmi.');
    }

    private function lockAudioSettings(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table('system_settings')->where('key', 'custom_audio_path')->update(['value' => DB::raw('value')]);
        } else {
            SystemSetting::query()->whereKey('custom_audio_path')->lockForUpdate()->first();
        }
    }

    public function updateFlashAnnouncement(Request $request): RedirectResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'flash_message' => ['nullable', 'string', 'max:300'],
            'flash_active' => ['required', 'in:0,1'],
        ]);

        SystemSetting::set('flash_message', $data['flash_message'] ?? '');
        SystemSetting::set('flash_active', $data['flash_active']);

        $msg = $data['flash_active'] === '1'
            ? 'Pengumuman khas segera TV berjaya diaktifkan.'
            : 'Pengumuman khas segera TV berjaya dinyahaktifkan.';

        return back()->with('success', $msg);
    }

    public function recallLatest(Request $request, QueueService $queues): RedirectResponse
    {
        $this->guard($request);
        $counter = $request->validate(['counter' => ['required', 'exists:counters,code']])['counter'];
        $data = $this->ticketSnapshot($request);
        $current = QueueTicket::query()->findOrFail($data['ticket_id']);
        $queues->act($current, 'recall', $request->user()->id, $data['expected_status'], (int) $data['expected_version'], $counter);

        return back()->with('success', 'Nombor giliran '.$current->ticket_no.' berjaya dipanggil semula ke Kaunter '.$counter.'.');
    }

    private function ticketSnapshot(Request $request): array
    {
        return $request->validate([
            'ticket_id' => ['required', 'integer', 'min:1'],
            'expected_status' => ['required', 'in:WAITING,CALLED,SERVING'],
            'expected_version' => ['required', 'integer', 'min:0'],
        ]);
    }

    private function requireTicketId(QueueTicket $ticket, array $data): void
    {
        if ((int) $data['ticket_id'] !== $ticket->id) {
            throw ValidationException::withMessages(['queue' => 'Nombor tiket tidak sepadan dengan paparan. Muat semula halaman.']);
        }
    }

    public function updateCounter(Request $request, Counter $counter): RedirectResponse
    {
        $this->guard($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'staff_name' => ['nullable', 'string', 'max:100'],
            'service_type' => ['required', 'string', 'max:100'],
            'status' => ['required', 'in:OPEN,PAUSED,CLOSED'],
            'status_note' => ['nullable', 'string', 'max:255'],
            'services_handled' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'in:0,1'],
            'accepting_tickets' => ['nullable', 'in:0,1'],
            'tv_visible' => ['nullable', 'in:0,1'],
            'color_theme' => ['required', 'in:blue,emerald,indigo,amber,rose,cyan'],
            'display_order' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $counter->update([
            'name' => $data['name'],
            'staff_name' => $data['staff_name'] ?? null,
            'service_type' => $data['service_type'],
            'status' => $data['status'],
            'status_note' => $data['status_note'] ?? null,
            'services_handled' => $data['services_handled'] ?? null,
            'is_active' => (bool) ($request->input('is_active', '0') === '1'),
            'accepting_tickets' => $request->has('accepting_tickets') ? $request->boolean('accepting_tickets') : $counter->accepting_tickets,
            'tv_visible' => $request->has('tv_visible') ? $request->boolean('tv_visible') : $counter->tv_visible,
            'color_theme' => $data['color_theme'],
            'display_order' => (int) $data['display_order'],
        ]);

        return back()->with('success', 'Konfigurasi Kaunter '.$counter->code.' ('.$counter->name.') berjaya disimpan.');
    }

    public function updateCounterStatus(Request $request, Counter $counter): RedirectResponse
    {
        $this->guard($request);

        $data = $request->validate([
            'status' => ['required', 'in:OPEN,PAUSED,CLOSED'],
            'status_note' => ['nullable', 'string', 'max:255'],
        ]);

        $counter->update([
            'status' => $data['status'],
            'status_note' => $data['status_note'] ?? ($data['status'] === 'OPEN' ? null : $counter->status_note),
        ]);

        return back()->with('success', 'Status Kaunter '.$counter->code.' ditukar kepada '.$counter->statusLabel().'.');
    }

    public function storeCounter(Request $request, CounterCatalogue $catalogue): RedirectResponse
    {
        $this->guard($request);

        if (is_string($request->input('code'))) {
            $request->merge(['code' => $catalogue->normalizeCode($request->input('code'))]);
        }
        $data = $request->validate([
            'is_active' => ['nullable', 'in:0,1'],
            'accepting_tickets' => ['nullable', 'in:0,1'],
            'tv_visible' => ['nullable', 'in:0,1'],
            'code' => ['required', 'string', 'max:5', 'alpha_num', 'unique:counters,code'],
            'name' => ['required', 'string', 'max:100'],
            'staff_name' => ['nullable', 'string', 'max:100'],
            'service_type' => ['required', 'string', 'max:100'],
            'status' => ['required', 'in:OPEN,PAUSED,CLOSED'],
            'status_note' => ['nullable', 'string', 'max:255'],
            'services_handled' => ['nullable', 'string', 'max:500'],
            'color_theme' => ['required', 'in:blue,emerald,indigo,amber,rose,cyan'],
            'display_order' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $code = $data['code'];

        $catalogue->create([
            'code' => $code,
            'name' => $data['name'],
            'staff_name' => $data['staff_name'] ?? null,
            'service_type' => $data['service_type'],
            'status' => $data['status'],
            'status_note' => $data['status_note'] ?? null,
            'services_handled' => $data['services_handled'] ?? null,
            'is_active' => (bool) ($request->input('is_active', '1') === '1'),
            'accepting_tickets' => $request->boolean('accepting_tickets', true),
            'tv_visible' => $request->boolean('tv_visible', true),
            'color_theme' => $data['color_theme'],
            'display_order' => (int) $data['display_order'],
        ]);

        return back()->with('success', 'Kaunter baharu '.$code.' berjaya didaftarkan.');
    }
}
