<?php

namespace App\Http\Controllers;

use App\Models\QueueTicket;
use App\Models\SystemSetting;
use App\Models\TicketFeedback;
use App\Services\CounterCatalogue;
use App\Services\VisitorUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FeedbackManagementController extends Controller
{
    public function index(Request $request, CounterCatalogue $catalogue): View
    {
        $counters = $catalogue->query()->get();
        $filters = $this->resolveFilters($request, $counters->pluck('code')->all());
        $summary = $this->buildSummary($filters, $counters);

        $items = $this->filteredQuery($filters, true)
            ->with(['ticket', 'reviewer'])
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $isAdmin = $request->user()->isAdmin();
        $feedbackQrLinks = [];
        if ($isAdmin) {
            $visitorUrl = app(VisitorUrl::class);
            try {
                $feedbackQrLinks['__all'] = $visitorUrl->feedback();
            } catch (\InvalidArgumentException) {
                $feedbackQrLinks['__all'] = route('feedback.show');
            }
            foreach ($counters as $c) {
                try {
                    $feedbackQrLinks[$c->code] = $visitorUrl->feedback($c->code);
                } catch (\InvalidArgumentException) {
                    $feedbackQrLinks[$c->code] = route('feedback.show', $c->code);
                }
            }
        }

        return view('feedback.index', [
            'isAdmin' => $isAdmin,
            'counters' => $counters,
            'filters' => $filters,
            'summary' => $summary,
            'items' => $items,
            'scale' => TicketFeedback::scale(),
            'reviewStatuses' => TicketFeedback::reviewStatuses(),
            'surveySettings' => TicketFeedback::surveySettings(),
            'feedbackQrLinks' => $feedbackQrLinks,
        ]);
    }

    public function exportCsv(Request $request, CounterCatalogue $catalogue): StreamedResponse
    {
        $counters = $catalogue->query()->get();
        $filters = $this->resolveFilters($request, $counters->pluck('code')->all());
        $scale = TicketFeedback::scale();
        $statuses = TicketFeedback::reviewStatuses();

        $rows = $this->filteredQuery($filters, true)
            ->with(['ticket', 'reviewer'])
            ->orderByDesc('created_at')
            ->get();

        $slug = $filters['preset'] === 'all'
            ? 'semua-masa'
            : ($filters['from'].'-hingga-'.$filters['to']);
        $filename = 'penilaian-csat-'.$slug.'.csv';

        return response()->streamDownload(function () use ($rows, $scale, $statuses): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Tarikh',
                'Masa',
                'Kaunter',
                'Sumber',
                'No. Tiket',
                'Urusan',
                'Masa Menunggu (min)',
                'Masa Servis (min)',
                'Skor (1-5)',
                'Tahap',
                'Tag Pantas',
                'Ulasan Pelawat',
                'Status Semakan',
                'Nota Pentadbir',
                'Disemak Oleh',
                'Arkib',
            ]);

            foreach ($rows as $fb) {
                $metrics = $this->ticketMetrics($fb->ticket);
                $tagsText = is_array($fb->tags) && $fb->tags !== [] ? implode('; ', $fb->tags) : '';
                fputcsv($out, [
                    $fb->feedback_date,
                    $fb->created_at?->timezone('Asia/Kuala_Lumpur')->format('H:i:s') ?? '',
                    $fb->counter_code,
                    $fb->source === 'ticket_qr' ? 'QR Tiket' : 'QR Meja Kaunter',
                    $this->safeCsvCell($fb->ticket?->ticket_no ?? ''),
                    $this->safeCsvCell($fb->ticket?->service_type ?? ''),
                    $metrics['wait_min'] !== null ? (string) $metrics['wait_min'] : '',
                    $metrics['service_min'] !== null ? (string) $metrics['service_min'] : '',
                    (string) $fb->rating,
                    $scale[$fb->rating]['label'] ?? '',
                    $this->safeCsvCell($tagsText),
                    $this->safeCsvCell($fb->comment ?? ''),
                    $statuses[$fb->review_status] ?? $fb->review_status,
                    $this->safeCsvCell($fb->admin_note ?? ''),
                    $this->safeCsvCell($fb->reviewer?->name ?? ''),
                    $fb->archived_at !== null ? 'Ya' : 'Tidak',
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function reportPdf(Request $request, CounterCatalogue $catalogue): View
    {
        $counters = $catalogue->query()->get();
        $filters = $this->resolveFilters($request, $counters->pluck('code')->all());
        $summary = $this->buildSummary($filters, $counters);

        $recentComments = $this->filteredQuery($filters, false)
            ->with('ticket')
            ->where(function (Builder $q): void {
                $q->where(function (Builder $inner): void {
                    $inner->whereNotNull('comment')->where('comment', '!=', '');
                })->orWhere('rating', '<=', 2);
            })
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return view('feedback.report-pdf', [
            'filters' => $filters,
            'summary' => $summary,
            'recentComments' => $recentComments,
            'scale' => TicketFeedback::scale(),
            'reviewStatuses' => TicketFeedback::reviewStatuses(),
            'generatedAt' => now('Asia/Kuala_Lumpur')->locale('ms')->translatedFormat('j F Y, g:i A'),
            'backUrl' => route('feedback.dashboard', $request->query()),
        ]);
    }

    public function updateReview(Request $request, TicketFeedback $feedback): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'review_status' => ['required', 'string', 'in:new,reviewed,actioned'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $feedback->update([
            'review_status' => $data['review_status'],
            'admin_note' => isset($data['admin_note']) && trim($data['admin_note']) !== '' ? trim($data['admin_note']) : null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', 'Status semakan penilaian #'.$feedback->id.' telah dikemas kini.');
    }

    public function toggleArchive(Request $request, TicketFeedback $feedback): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $archiving = $feedback->archived_at === null;
        $feedback->update([
            'archived_at' => $archiving ? now() : null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with(
            'success',
            $archiving
                ? 'Rekod penilaian #'.$feedback->id.' telah diarkibkan dan dikecualikan daripada statistik CSAT.'
                : 'Rekod penilaian #'.$feedback->id.' telah dipulihkan semula ke statistik CSAT.'
        );
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'public_enabled' => ['nullable', 'boolean'],
            'ticket_enabled' => ['nullable', 'boolean'],
            'prompt_title' => ['required', 'string', 'max:160'],
            'operating_start' => ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'operating_end' => ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'allow_weekends' => ['nullable', 'boolean'],
            'quick_tags' => ['nullable', 'string', 'max:600'],
        ]);

        if ($data['operating_end'] <= $data['operating_start']) {
            return back()
                ->withErrors(['operating_end' => 'Masa tamat operasi mestilah selepas masa mula operasi.'])
                ->withInput();
        }

        $parsedTags = TicketFeedback::parseTags($data['quick_tags'] ?? null);

        SystemSetting::set('feedback_public_enabled', $request->boolean('public_enabled') ? '1' : '0');
        SystemSetting::set('feedback_ticket_enabled', $request->boolean('ticket_enabled') ? '1' : '0');
        SystemSetting::set('feedback_prompt_title', trim($data['prompt_title']));
        SystemSetting::set('feedback_operating_start', $data['operating_start']);
        SystemSetting::set('feedback_operating_end', $data['operating_end']);
        SystemSetting::set('feedback_allow_weekends', $request->boolean('allow_weekends') ? '1' : '0');
        SystemSetting::set('feedback_quick_tags', implode("\n", $parsedTags));

        return back()->with('success', 'Tetapan tinjauan penilaian telah disimpan.');
    }

    /**
     * @param  list<string>  $validCounters
     * @return array<string, mixed>
     */
    private function resolveFilters(Request $request, array $validCounters): array
    {
        $today = today('Asia/Kuala_Lumpur');
        $preset = (string) $request->query('preset', '');
        $fromRaw = (string) $request->query('from', '');
        $toRaw = (string) $request->query('to', '');

        if ($preset === '' && $fromRaw === '' && $toRaw === '') {
            $preset = 'month';
        }

        $from = $today->copy()->startOfMonth()->toDateString();
        $to = $today->toDateString();

        if ($preset === 'today') {
            $from = $today->toDateString();
            $to = $today->toDateString();
        } elseif ($preset === 'this_week') {
            $from = $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $to = $today->copy()->endOfWeek(Carbon::SUNDAY)->toDateString();
        } elseif ($preset === 'last_week') {
            $from = $today->copy()->subWeek()->startOfWeek(Carbon::MONDAY)->toDateString();
            $to = $today->copy()->subWeek()->endOfWeek(Carbon::SUNDAY)->toDateString();
        } elseif ($preset === 'month') {
            $from = $today->copy()->startOfMonth()->toDateString();
            $to = $today->copy()->endOfMonth()->toDateString();
        } elseif ($preset === 'last_month') {
            $from = $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();
            $to = $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString();
        } elseif ($preset === 'all') {
            $from = '';
            $to = '';
        } else {
            $preset = 'custom';
            $from = $this->validDate($fromRaw) ?? $today->copy()->startOfMonth()->toDateString();
            $to = $this->validDate($toRaw) ?? $today->toDateString();
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
        }

        $counter = strtoupper(trim((string) $request->query('counter', '')));
        if (! in_array($counter, $validCounters, true)) {
            $counter = '';
        }

        $rating = (string) $request->query('rating', '');
        if (! in_array($rating, ['', 'satisfied', 'neutral', 'low', '1', '2', '3', '4', '5'], true)) {
            $rating = '';
        }

        $source = (string) $request->query('source', '');
        if (! in_array($source, ['', 'ticket_qr', 'counter_qr'], true)) {
            $source = '';
        }

        $status = (string) $request->query('status', '');
        if (! in_array($status, ['', 'new', 'reviewed', 'actioned', 'archived'], true)) {
            $status = '';
        }
        if ($status === 'archived' && ! $request->user()?->isAdmin()) {
            $status = '';
        }

        $commentOnly = $request->query('comment_only') === '1';
        $q = trim((string) $request->query('q', ''));

        return [
            'preset' => $preset,
            'from' => $from,
            'to' => $to,
            'counter' => $counter,
            'rating' => $rating,
            'source' => $source,
            'status' => $status,
            'comment_only' => $commentOnly,
            'q' => $q,
        ];
    }

    /** @param array<string, mixed> $filters */
    private function filteredQuery(array $filters, bool $includeRowFilters): Builder
    {
        $query = TicketFeedback::query();

        if ($includeRowFilters && $filters['status'] === 'archived') {
            $query->whereNotNull('archived_at');
        } else {
            $query->active();
        }

        if ($filters['from'] !== '' && $filters['to'] !== '') {
            $query->whereBetween('feedback_date', [$filters['from'], $filters['to']]);
        }

        if ($filters['counter'] !== '') {
            $query->where('counter_code', $filters['counter']);
        }

        if ($filters['source'] !== '') {
            $query->where('source', $filters['source']);
        }

        if ($includeRowFilters) {
            if ($filters['rating'] === 'satisfied') {
                $query->where('rating', '>=', 4);
            } elseif ($filters['rating'] === 'neutral') {
                $query->where('rating', 3);
            } elseif ($filters['rating'] === 'low') {
                $query->where('rating', '<=', 2);
            } elseif (in_array($filters['rating'], ['1', '2', '3', '4', '5'], true)) {
                $query->where('rating', (int) $filters['rating']);
            }

            if (in_array($filters['status'], ['new', 'reviewed', 'actioned'], true)) {
                $query->where('review_status', $filters['status']);
            }

            if ($filters['comment_only']) {
                $query->whereNotNull('comment')->where('comment', '!=', '');
            }

            if ($filters['q'] !== '') {
                $like = '%'.$filters['q'].'%';
                $query->where(function (Builder $sub) use ($like): void {
                    $sub->where('comment', 'like', $like)
                        ->orWhere('tags', 'like', $like)
                        ->orWhere('admin_note', 'like', $like)
                        ->orWhereHas('ticket', function (Builder $tq) use ($like): void {
                            $tq->where('ticket_no', 'like', $like)
                                ->orWhere('service_type', 'like', $like);
                        });
                });
            }
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  \Illuminate\Support\Collection<int, \App\Models\Counter>  $counters
     * @return array<string, mixed>
     */
    private function buildSummary(array $filters, $counters): array
    {
        $rows = $this->filteredQuery($filters, false)->get();
        $total = $rows->count();
        $avgRating = $total > 0 ? round((float) $rows->avg('rating'), 2) : null;
        $satisfiedCount = $rows->where('rating', '>=', 4)->count();
        $lowCount = $rows->where('rating', '<=', 2)->count();
        $unreviewedLowCount = $rows->where('rating', '<=', 2)->where('review_status', 'new')->count();
        $csatRate = $total > 0 ? round(($satisfiedCount / $total) * 100, 1) : null;
        $ticketQrCount = $rows->where('source', 'ticket_qr')->count();
        $counterQrCount = $rows->where('source', 'counter_qr')->count();
        $withCommentCount = $rows->filter(fn (TicketFeedback $fb): bool => is_string($fb->comment) && trim($fb->comment) !== '')->count();

        $completedTicketsQuery = QueueTicket::query()->where('status', 'COMPLETED');
        if ($filters['from'] !== '' && $filters['to'] !== '') {
            $completedTicketsQuery->whereBetween('queue_date', [$filters['from'], $filters['to']]);
        }
        if ($filters['counter'] !== '') {
            $completedTicketsQuery->where('counter_code', $filters['counter']);
        }
        $completedTickets = $completedTicketsQuery->count();
        $responseRate = $completedTickets > 0 ? round(($total / $completedTickets) * 100, 1) : null;

        $distribution = [];
        foreach (array_reverse(TicketFeedback::scale(), true) as $score => $meta) {
            $cnt = $rows->where('rating', $score)->count();
            $distribution[] = [
                'score' => $score,
                'emoji' => $meta['emoji'],
                'label' => $meta['label'],
                'count' => $cnt,
                'share' => $total > 0 ? round(($cnt / $total) * 100, 1) : 0.0,
            ];
        }

        $byCounter = [];
        foreach ($counters as $c) {
            $cRows = $rows->where('counter_code', $c->code);
            $cTotal = $cRows->count();
            $cSat = $cRows->where('rating', '>=', 4)->count();
            $byCounter[] = [
                'code' => $c->code,
                'name' => $c->name,
                'staff_name' => $c->staff_name,
                'color' => $c->themeColor(),
                'count' => $cTotal,
                'avg_rating' => $cTotal > 0 ? round((float) $cRows->avg('rating'), 2) : null,
                'csat_rate' => $cTotal > 0 ? round(($cSat / $cTotal) * 100, 1) : null,
                'low_count' => $cRows->where('rating', '<=', 2)->count(),
            ];
        }

        $tagCounts = [];
        foreach ($rows as $fb) {
            if (! is_array($fb->tags)) {
                continue;
            }
            foreach ($fb->tags as $tag) {
                $t = trim((string) $tag);
                if ($t !== '') {
                    $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                }
            }
        }
        arsort($tagCounts);
        $topTags = [];
        foreach (array_slice($tagCounts, 0, 8, true) as $tag => $cnt) {
            $topTags[] = [
                'tag' => $tag,
                'count' => $cnt,
                'share' => $total > 0 ? round(($cnt / $total) * 100, 1) : 0.0,
            ];
        }

        $daily = [];
        $groupedByDate = $rows->groupBy('feedback_date')->sortKeys();
        foreach ($groupedByDate->slice(-14, 14, true) as $date => $group) {
            $cDate = Carbon::parse($date)->locale('ms');
            $daily[] = [
                'date' => $date,
                'short' => $cDate->format('j/n'),
                'label' => $cDate->translatedFormat('j M Y'),
                'count' => $group->count(),
                'avg' => round((float) $group->avg('rating'), 2),
                'csat' => round(($group->where('rating', '>=', 4)->count() / max(1, $group->count())) * 100, 1),
            ];
        }

        $archivedCount = TicketFeedback::query()->whereNotNull('archived_at')->count();

        return [
            'total' => $total,
            'avg_rating' => $avgRating,
            'csat_rate' => $csatRate,
            'satisfied_count' => $satisfiedCount,
            'low_count' => $lowCount,
            'unreviewed_low_count' => $unreviewedLowCount,
            'ticket_qr_count' => $ticketQrCount,
            'counter_qr_count' => $counterQrCount,
            'with_comment_count' => $withCommentCount,
            'completed_tickets' => $completedTickets,
            'response_rate' => $responseRate,
            'distribution' => $distribution,
            'by_counter' => $byCounter,
            'top_tags' => $topTags,
            'daily' => $daily,
            'archived_count' => $archivedCount,
        ];
    }

    /** @return array{wait_min: ?int, service_min: ?int} */
    private function ticketMetrics(?QueueTicket $ticket): array
    {
        if ($ticket === null) {
            return ['wait_min' => null, 'service_min' => null];
        }

        $waitMin = null;
        if ($ticket->created_at !== null && $ticket->called_at !== null) {
            $mins = (int) round($ticket->created_at->diffInSeconds($ticket->called_at, false) / 60);
            if ($mins >= 0 && $mins <= 480) {
                $waitMin = $mins;
            }
        }

        $serviceMin = null;
        $start = $ticket->serving_at ?? $ticket->called_at;
        if ($start !== null && $ticket->completed_at !== null) {
            $mins = (int) round($start->diffInSeconds($ticket->completed_at, false) / 60);
            if ($mins >= 0 && $mins <= 240) {
                $serviceMin = $mins;
            }
        }

        return ['wait_min' => $waitMin, 'service_min' => $serviceMin];
    }

    private function validDate(string $value): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function safeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
