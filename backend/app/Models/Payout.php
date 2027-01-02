<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Payout extends Model { protected $guarded = []; protected function casts(): array { return ['amount' => 'decimal:3']; } }
