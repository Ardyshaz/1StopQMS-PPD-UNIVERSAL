<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketFeedback extends Model
{
    protected $table = 'ticket_feedbacks';

    protected $fillable = [
        'queue_ticket_id',
        'counter_code',
        'rating',
        'comment',
        'tags',
        'source',
        'feedback_date',
        'review_status',
        'admin_note',
        'reviewed_by',
        'reviewed_at',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'tags' => 'array',
            'reviewed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(QueueTicket::class, 'queue_ticket_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /** @return array<int, array{score: int, emoji: string, label: string}> */
    public static function scale(): array
    {
        return [
            1 => ['score' => 1, 'emoji' => '😠', 'label' => 'Sangat Tidak Puas'],
            2 => ['score' => 2, 'emoji' => '😕', 'label' => 'Tidak Puas'],
            3 => ['score' => 3, 'emoji' => '😐', 'label' => 'Sederhana'],
            4 => ['score' => 4, 'emoji' => '🙂', 'label' => 'Puas'],
            5 => ['score' => 5, 'emoji' => '😍', 'label' => 'Sangat Puas'],
        ];
    }

    /** @return array<string, string> */
    public static function reviewStatuses(): array
    {
        return [
            'new' => 'Baharu',
            'reviewed' => 'Disemak',
            'actioned' => 'Tindakan Diambil',
        ];
    }

    /** @return list<string> */
    public static function defaultTags(): array
    {
        return [
            'Layanan Mesra',
            'Urusan Pantas',
            'Maklumat Jelas',
            'Ruang Selesa',
            'Menunggu Lama',
            'Perlu Penambahbaikan',
        ];
    }

    /** @return list<string> */
    public static function parseTags(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return self::defaultTags();
        }

        $items = preg_split('/[\r\n,]+/', $raw) ?: [];
        $clean = [];
        foreach ($items as $item) {
            $trimmed = trim($item);
            if ($trimmed !== '' && ! in_array($trimmed, $clean, true)) {
                $clean[] = mb_substr($trimmed, 0, 50);
            }
            if (count($clean) >= 12) {
                break;
            }
        }

        return $clean !== [] ? $clean : self::defaultTags();
    }

    /**
     * @return array{
     *     public_enabled: bool,
     *     ticket_enabled: bool,
     *     prompt_title: string,
     *     operating_start: string,
     *     operating_end: string,
     *     allow_weekends: bool,
     *     quick_tags: list<string>,
     *     quick_tags_text: string
     * }
     */
    public static function surveySettings(): array
    {
        $rawTags = SystemSetting::get('feedback_quick_tags');
        $tags = self::parseTags($rawTags);

        return [
            'public_enabled' => SystemSetting::get('feedback_public_enabled', '1') === '1',
            'ticket_enabled' => SystemSetting::get('feedback_ticket_enabled', '1') === '1',
            'prompt_title' => trim((string) SystemSetting::get(
                'feedback_prompt_title',
                'Bagaimanakah tahap kepuasan anda terhadap layanan kami?'
            )) ?: 'Bagaimanakah tahap kepuasan anda terhadap layanan kami?',
            'operating_start' => self::normalizeClock((string) SystemSetting::get('feedback_operating_start', '07:30'), '07:30'),
            'operating_end' => self::normalizeClock((string) SystemSetting::get('feedback_operating_end', '17:30'), '17:30'),
            'allow_weekends' => SystemSetting::get('feedback_allow_weekends', '0') === '1',
            'quick_tags' => $tags,
            'quick_tags_text' => implode("\n", $tags),
        ];
    }

    private static function normalizeClock(string $value, string $fallback): string
    {
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', trim($value)) === 1 ? trim($value) : $fallback;
    }
}
