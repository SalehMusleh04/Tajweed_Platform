<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Review;
use App\Models\TeacherProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class TeacherDiscovery
{
    public function __construct(private BookingSchedule $schedule) {}

    public function offerings(array $filters): Builder
    {
        return $this->schedule->offerings()
            ->when($filters['curriculum_lesson_id'] ?? null, fn ($query, $id) => $query->where('curriculum_lesson_id', $id))
            ->when($filters['levels'] ?? [], fn ($query, $levels) => $query->whereHas('topic', fn ($topic) => $topic->whereIn('level', $levels)))
            ->when($filters['topics'] ?? [], fn ($query, $topics) => $query->whereIn('topic_id', $topics))
            ->when(isset($filters['min_price']), fn ($query) => $query->where('price_credits', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn ($query) => $query->where('price_credits', '<=', $filters['max_price']))
            ->when($filters['duration'] ?? null, fn ($query, $duration) => $query->where('duration_minutes', $duration));
    }

    public function teachers(array $filters = []): Builder
    {
        return User::adults()->where('role', 'teacher')->where('status', 'active')
            ->whereRelation('teacherProfile', 'approval_status', 'approved')
            ->whereIn('id', $this->offerings($filters)->select('teacher_id'))
            ->when($filters['gender'] ?? null, fn ($query, $gender) => $query->where('gender', $gender))
            ->when($filters['trial'] ?? false, fn ($query) => $query->whereRelation('teacherProfile', 'offers_free_trial', true));
    }

    public function search(array $filters, ?int $student): LengthAwarePaginator
    {
        $name = mb_strtolower(trim($filters['q'] ?? ''));
        $words = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        $today = CarbonImmutable::today(Booking::REPORTING_TIMEZONE);
        $date = isset($filters['date']) ? CarbonImmutable::parse($filters['date'], Booking::REPORTING_TIMEZONE) : $today;
        $now = CarbonImmutable::now();
        $eligible = $student !== null ? $this->schedule->hasTrialEntitlement($student) : null;
        $query = $this->teachers($filters)->select(['id', 'first_name', 'last_name', 'gender', 'profile_image'])
            ->with(['teacherProfile:user_id,experience_years,offers_free_trial,approved_at'])
            ->withCount(['reviewsReceived' => fn ($reviews) => $reviews->publiclyEligible()])
            ->withAvg(['reviewsReceived' => fn ($reviews) => $reviews->publiclyEligible()], 'rating');
        foreach ($words as $word) {
            $pattern = '%'.strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($match) => $match->whereRaw("LOWER(first_name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(last_name) LIKE ? ESCAPE '!'", [$pattern]));
        }
        if (isset($filters['rating'])) {
            $average = Review::query()->publiclyEligible()->whereColumn('reviews.teacher_id', 'users.id')->selectRaw('avg(rating)');
            $query->where($average, '>=', (int) $filters['rating']);
        }
        if (isset($filters['experience'])) {
            [$min, $max] = match ($filters['experience']) {
                '0-2' => [0, 2], '3-5' => [3, 5], '6-10' => [6, 10], default => [11, 65535],
            };
            $query->whereHas('teacherProfile', fn ($profile) => $profile->whereBetween('experience_years', [$min, $max]));
        }
        $ranked = [];
        $weights = config('teacher_discovery.weights');
        foreach ($query->lazyById(100)->chunk(100) as $batch) {
            $offers = $this->offerings($filters)->whereIn('teacher_id', $batch->pluck('id'))
                ->orderBy('price_credits')->orderBy('id')->get(['id', 'teacher_id', 'topic_id', 'duration_minutes', 'price_credits'])->toBase()->groupBy('teacher_id');
            $slots = $this->schedule->preview($offers->map(fn ($rows) => $rows->pluck('duration_minutes')->unique()),
                $date, isset($filters['date']) ? 1 : 31, 1, $student);
            $trialCandidates = $offers->filter(fn ($rows) => $rows->contains('duration_minutes', 30))
                ->only($batch->filter(fn ($teacher) => $teacher->teacherProfile->offers_free_trial)->pluck('id')->all());
            $trialSlots = $this->schedule->preview($trialCandidates->map(fn () => [30]), $date,
                isset($filters['date']) ? 1 : 7, 1, $student);
            foreach ($batch as $teacher) {
                $first = $slots[$teacher->id][0] ?? null;
                if (isset($filters['date']) && $first === null) continue;
                $profile = $teacher->teacherProfile;
                $ratings = $teacher->reviews_received_count;
                $rating = $teacher->reviews_received_avg_rating;
                $experience = $profile->experience_years;
                $fullName = trim($teacher->first_name.' '.$teacher->last_name);
                $lowerName = mb_strtolower($fullName);
                $relevance = $name === '' ? 0 : ($lowerName === $name ? 1 : (str_starts_with($lowerName, $name) ? .75 : .5));
                $wait = $first ? max(0, $now->diffInHours(CarbonImmutable::parse($first['starts_at']))) : 720;
                $age = $profile->approved_at ? max(0, $profile->approved_at->diffInDays($now)) : 90;
                $score = $weights['rating'] * ((($rating ?? 0) * $ratings + 4 * 5) / ($ratings + 5) / 5)
                    + $weights['relevance'] * $relevance
                    + $weights['availability'] * max(0, 1 - $wait / 720)
                    + $weights['experience'] * min(1, ($experience ?? 0) / 20)
                    + $weights['exposure'] * (max(0, 1 - $age / 90) + 1 / (1 + $ratings)) / 2;
                $matching = $offers[$teacher->id];
                $cheapest = $matching->first();
                $ranked[] = [
                    'id' => $teacher->id, 'name' => $fullName, 'gender' => $teacher->gender,
                    'avatar_url' => $teacher->hasManagedTeacherAvatar() ? route('teacher-discovery.avatar', $teacher->id) : null,
                    'experience' => $experience,
                    'rating' => $rating === null ? null : (float) $rating, 'reviews' => $ratings,
                    'price' => $cheapest->price_credits, 'duration' => $cheapest->duration_minutes,
                    'topic_ids' => $matching->pluck('topic_id')->unique()->values(),
                    'first_slot' => $first, 'offers_trial' => $profile->offers_free_trial,
                    'trial_eligible' => $eligible,
                    'trial_matches' => isset($trialSlots[$teacher->id]),
                    'score' => $score,
                ];
            }
        }
        $sort = $filters['sort'] ?? 'recommended';
        usort($ranked, static function ($a, $b) use ($sort) {
            $result = match ($sort) {
                'rating' => ($b['rating'] ?? -1) <=> ($a['rating'] ?? -1),
                'reviews' => $b['reviews'] <=> $a['reviews'],
                'price_asc' => (float) $a['price'] <=> (float) $b['price'],
                'price_desc' => (float) $b['price'] <=> (float) $a['price'],
                'experience' => ($b['experience'] ?? -1) <=> ($a['experience'] ?? -1),
                'availability' => ($a['first_slot']['starts_at'] ?? '~') <=> ($b['first_slot']['starts_at'] ?? '~'),
                default => 0,
            };
            return $result ?: ($b['score'] <=> $a['score']) ?: ($a['id'] <=> $b['id']);
        });
        $page = min((int) ($filters['page'] ?? 1), max(1, (int) ceil(count($ranked) / 10)));
        $items = array_slice($ranked, ($page - 1) * 10, 10);
        $profiles = TeacherProfile::whereIn('user_id', array_column($items, 'id'))
            ->get(['user_id', 'bio', 'qualifications'])->keyBy('user_id');
        foreach ($items as &$item) {
            $profile = $profiles->get($item['id']);
            $item['bio'] = $profile?->bio;
            $item['qualifications'] = $profile?->qualifications;
            $item['rating'] = $item['rating'] === null ? null : round($item['rating'], 2);
            unset($item['score']);
        }
        return new LengthAwarePaginator($items, count($ranked), 10, $page, ['path' => request()->url()]);
    }
}
