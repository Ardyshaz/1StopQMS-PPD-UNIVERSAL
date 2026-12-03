<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Counter extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'code',
        'name',
        'staff_name',
        'service_type',
        'status',
        'status_note',
        'services_handled',
        'is_active',
        'accepting_tickets',
        'tv_visible',
        'color_theme',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'accepting_tickets' => 'boolean',
            'tv_visible' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'counter_code', 'code');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'PAUSED' => 'Sedang Rehat',
            'CLOSED' => 'Ditutup',
            default => 'Beroperasi',
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'PAUSED' => 'amber',
            'CLOSED' => 'rose',
            default => 'emerald',
        };
    }

    public function themeColor(): string
    {
        return match ($this->color_theme) {
            'emerald' => '#10b981', 'indigo' => '#6366f1', 'amber' => '#f59e0b',
            'rose' => '#f43f5e', 'cyan' => '#06b6d4', default => '#0284c7',
        };
    }
}
