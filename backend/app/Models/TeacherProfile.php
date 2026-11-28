<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherProfile extends Model
{
    protected $fillable = [
        'bio',
        'qualifications',
        'experience_years',
        'offers_free_trial',
    ];

    protected $hidden = ['identity_document_path', 'qualification_documents'];

    protected function casts(): array
    {
        return [
            'experience_years' => 'integer',
            'qualification_documents' => 'array',
            'approved_at' => 'datetime',
            'offers_free_trial' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
