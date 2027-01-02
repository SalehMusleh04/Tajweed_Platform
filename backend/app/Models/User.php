<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'date_of_birth',
        'gender',
        'profile_image',
        'timezone',
    ];

    protected $hidden = ['password', 'remember_token', 'parent_id', 'guardian_declared_at', 'child_independent_at',
        'verification_status', 'verified_by', 'verified_at',
        'messaging_blocked_user_ids'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'verified_at' => 'datetime',
            'messaging_blocked_user_ids' => 'array',
        ];
    }

    public function scopeAdults($query)
    {
        return $query->whereDate('date_of_birth', '<=', now('Asia/Amman')->subYearsNoOverflow(18)->toDateString());
    }

    public function scopeActiveRoles($query)
    {
        return $query->whereIn('role', ['student', 'teacher', 'admin'])->whereNotNull('email')->whereNotNull('password');
    }

    public function hasIndependentCredentials(): bool
    {
        return filled($this->email) && filled($this->password);
    }

    public function isIndependentStudent(): bool
    {
        return $this->role === 'student' && !$this->parent_id && $this->hasIndependentCredentials();
    }

    public function isBelowIndependentAge(): bool
    {
        return $this->role === 'student' && $this->date_of_birth !== null
            && $this->date_of_birth->toImmutable()->addYearsNoOverflow(11)->toDateString()
                > now('Asia/Amman')->toDateString();
    }

    public function isMinorStudent(): bool
    {
        return $this->role === 'student' && $this->date_of_birth !== null
            && $this->date_of_birth->toImmutable()->addYearsNoOverflow(18)->toDateString()
                > now('Asia/Amman')->toDateString();
    }

    public function teacherProfile(): HasOne
    {
        return $this->hasOne(TeacherProfile::class, 'user_id');
    }

    public function hasManagedTeacherAvatar(): bool
    {
        return is_string($this->profile_image)
            && (bool) preg_match('~\Ateacher-avatars/'.(int) $this->id.'/[\w.-]+\.(?:jpe?g|png)\z~i', $this->profile_image);
    }

    public function hasManagedStudentAvatar(): bool
    {
        return is_string($this->profile_image)
            && (bool) preg_match('~\Astudent-avatars/'.(int) $this->id.'/[\w-]+\.(?:jpe?g|png)\z~i', $this->profile_image);
    }

    public function studentAvatarUrl(): ?string
    {
        return $this->hasManagedStudentAvatar()
            ? route('account.student-avatar', ['v' => substr(hash('sha256', $this->profile_image), 0, 16)]) : null;
    }

    public function teacherAvatarUrl(): ?string
    {
        return $this->hasManagedTeacherAvatar()
            ? route('teacher.profile.avatar', ['v' => substr(hash('sha256', $this->profile_image), 0, 16)])
            : $this->profile_image;
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'teacher_id');
    }

    public function teacherAvailabilities(): HasMany
    {
        return $this->hasMany(TeacherAvailability::class, 'teacher_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'owner_id');
    }

    public function bookingsMade(): HasMany
    {
        return $this->hasMany(Booking::class, 'booked_by_id');
    }

    public function studentBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'student_id');
    }

    public function cancelledBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'cancelled_by_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'payer_id');
    }

    public function reviewsWritten(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewer_id');
    }

    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'teacher_id');
    }

    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function receivedMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'receiver_id');
    }
}
