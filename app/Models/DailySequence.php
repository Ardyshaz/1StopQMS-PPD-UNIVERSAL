<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailySequence extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'counter_code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['counter_code', 'business_date', 'last_number'];
}
