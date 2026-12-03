<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisplayMaterial extends Model
{
    protected $fillable = [
        'type',
        'category',
        'title',
        'body',
        'file_path',
        'mime_type',
        'duration_seconds',
        'loop',
        'muted',
        'image_fit',
        'sort_order',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'loop' => 'boolean',
            'muted' => 'boolean',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
