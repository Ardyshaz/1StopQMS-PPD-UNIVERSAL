<?php

namespace App\Models;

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
        'source',
        'feedback_date',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(QueueTicket::class, 'queue_ticket_id');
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
}
