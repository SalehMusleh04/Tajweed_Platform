<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiUsage extends Model
{
    protected $table = 'ai_usage';

    protected $guarded = [];

    protected $casts = ['usage_date' => 'date'];
}
