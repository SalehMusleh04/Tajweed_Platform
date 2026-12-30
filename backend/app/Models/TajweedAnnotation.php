<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TajweedAnnotation extends Model { protected $guarded = []; public function verse() { return $this->belongsTo(QuranVerse::class, 'quran_verse_id'); } }
