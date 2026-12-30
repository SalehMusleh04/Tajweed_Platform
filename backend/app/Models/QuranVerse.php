<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class QuranVerse extends Model { protected $guarded = []; public function annotations() { return $this->hasMany(TajweedAnnotation::class); } }
