<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QueueTicket extends Model
{
    protected $fillable = ['ticket_no', 'counter_code', 'service_type', 'status', 'visitor_token_hash', 'checkin_token_id', 'sequence_number', 'business_date', 'queue_date', 'version', 'print_status', 'print_attempts', 'print_error', 'printed_at', 'created_at', 'called_at', 'serving_at', 'completed_at', 'skipped_at', 'cancelled_at'];

    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class, 'counter_code', 'code');
    }

    protected static function booted(): void
    {
        static::creating(function (QueueTicket $ticket): void {
            $ticket->queue_date ??= $ticket->business_date;
        });
    }

    protected function casts(): array
    {
        return ['version' => 'integer', 'print_attempts' => 'integer', 'created_at' => 'datetime', 'printed_at' => 'datetime', 'called_at' => 'datetime', 'serving_at' => 'datetime', 'completed_at' => 'datetime', 'skipped_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
