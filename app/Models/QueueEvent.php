<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QueueEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['queue_ticket_id', 'event_type', 'created_at', 'user_id', 'metadata'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'metadata' => 'array'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(QueueTicket::class, 'queue_ticket_id');
    }
}
