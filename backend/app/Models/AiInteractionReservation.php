<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiInteractionReservation extends Model
{
    protected $table = 'ai_interaction_reservations';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['usage_date' => 'date', 'lease_expires_at' => 'datetime', 'response_payload' => 'array'];
    }
}
