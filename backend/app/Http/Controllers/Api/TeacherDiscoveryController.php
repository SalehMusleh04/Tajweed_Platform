<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CurriculumLesson;
use App\Models\Lesson;
use App\Models\Topic;
use App\Models\User;
use App\Services\BookingSchedule;
use App\Services\BookingService;
use App\Services\TeacherDiscovery;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class TeacherDiscoveryController extends Controller
{
    public function __construct(private TeacherDiscovery $discovery, private BookingSchedule $schedule) {}

    public function filters()
    {
        return ['data' => Topic::where('is_active', true)->orderBy('id')->get(['id', 'name', 'level']),
            'timezone' => Booking::REPORTING_TIMEZONE,
            'today' => CarbonImmutable::now(Booking::REPORTING_TIMEZONE)->toDateString()];
    }

    public function index(Request $request)
    {
        $student = $this->student($request);
        $filters = $this->filtersFrom($request);
        $context = isset($filters['curriculum_lesson_id']) ? CurriculumLesson::where('is_active', true)
            ->whereRelation('topic', 'is_active', true)->findOrFail($filters['curriculum_lesson_id'], ['id', 'title']) : null;
        return response()->json($this->discovery->search($filters, $student)->toArray() + [
            'curriculum_context' => $context?->only(['id', 'title']),
            'viewer' => $student ? 'student' : ($request->user('web') ? 'restricted' : 'guest'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function slots(Request $request, int $teacher)
    {
        $filters = $this->filtersFrom($request);
        $offerings = $this->discovery->offerings($filters)->whereIn('teacher_id', $this->discovery->teachers($filters)
            ->whereKey($teacher)->select('id'))
            ->orderBy('price_credits')->orderBy('id')->get(['id', 'duration_minutes']);
        abort_if($offerings->isEmpty(), 404);
        $today = CarbonImmutable::today(Booking::REPORTING_TIMEZONE);
        $start = isset($filters['date']) ? CarbonImmutable::parse($filters['date'], Booking::REPORTING_TIMEZONE) : $today;
        $byDuration = $offerings->unique('duration_minutes')->keyBy('duration_minutes');
        $rows = $this->schedule->preview(collect([$teacher => $byDuration->keys()->sort()->values()]), $start,
            isset($filters['date']) ? 1 : 7, 7 * 96 * 3, $this->student($request));
        return response()->json(['data' => array_map(fn ($slot) => $slot + ['lesson_id' => $byDuration[$slot['duration']]->id],
            $rows[$teacher] ?? [])])->header('Cache-Control', 'private, no-store');
    }

    public function show(int $teacher)
    {
        $record = $this->discovery->teachers()->with('teacherProfile:user_id,bio,qualifications,experience_years,offers_free_trial')
            ->findOrFail($teacher, ['id', 'first_name', 'last_name', 'profile_image']);
        $profile = $record->teacherProfile;
        $ratings = $this->publicReviews($teacher)->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');
        $distribution = collect(range(1, 5))->map(fn ($rating) => (int) $ratings->get($rating, 0));
        $total = $distribution->sum();
        $offers = $this->profileOfferings($teacher)->orderBy('price_credits')->orderBy('id');
        $starting = (clone $offers)->firstOrFail();
        $trial = $profile->offers_free_trial ? (clone $offers)->where('duration_minutes', 30)->first() : null;
        $today = CarbonImmutable::today(Booking::REPORTING_TIMEZONE);

        return ['data' => [
            'id' => $record->id,
            'name' => trim($record->first_name.' '.$record->last_name),
            'avatar_url' => $record->hasManagedTeacherAvatar() ? route('teacher-discovery.avatar', $record->id) : null,
            'bio' => $profile->bio, 'qualifications' => $profile->qualifications, 'experience' => $profile->experience_years,
            'completed_lessons' => Booking::where('status', 'completed')->whereRelation('lesson', 'teacher_id', $teacher)->count(),
            'rating' => $total ? round($distribution->map(fn ($count, $index) => $count * ($index + 1))->sum() / $total, 2) : null,
            'review_count' => $total, 'distribution' => $distribution,
            'starting_offer' => $this->publicOffering($starting),
            'trial_offer' => $trial ? $this->publicOffering($trial) : null,
            'timezone' => Booking::REPORTING_TIMEZONE, 'today' => $today->toDateString(), 'last_day' => $today->addDays(30)->toDateString(),
        ]];
    }

    public function lessons(Request $request, int $teacher)
    {
        $this->discovery->teachers()->findOrFail($teacher, ['id']);
        $filters = $request->validate(['level' => 'sometimes|in:تأسيسي,تكميلي,متقدم', 'page' => 'sometimes|integer|between:1,100000',
            'curriculum_lesson_id' => 'sometimes|integer|min:1']);

        return $this->profileOfferings($teacher)->when($filters['level'] ?? null,
            fn ($query, $level) => $query->whereRelation('topic', 'level', $level))
            ->when($filters['curriculum_lesson_id'] ?? null, fn ($query, $id) => $query->where('curriculum_lesson_id', $id))
            ->orderBy('topic_id')->orderBy('price_credits')->orderBy('id')->paginate(12)->through($this->publicOffering(...));
    }

    public function reviews(Request $request, int $teacher)
    {
        $this->discovery->teachers()->findOrFail($teacher, ['id']);
        $request->validate(['page' => 'sometimes|integer|between:1,100000']);

        return $this->publicReviews($teacher)->with(['booking:id,student_id,starts_at',
            'booking.student:id,date_of_birth,parent_id,role,first_name,last_name'])
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(3)->through(function ($review) {
                $student = $review->booking?->student;
                $comment = $student && !$student->parent_id && $student->date_of_birth && $review->booking->starts_at
                    && $student->date_of_birth->toImmutable()->addYearsNoOverflow(18)->toDateString()
                        <= $review->booking->starts_at->setTimezone(Booking::REPORTING_TIMEZONE)->toDateString()
                    && (int) $review->reviewer_id === (int) $student->id ? $review->comment : null;
                return [
                    'rating' => $review->rating, 'date' => $review->created_at?->toDateString(),
                    'comment' => $this->publicComment($comment, $student), 'verified' => true,
                ];
            });
    }

    public function lessonSlots(Request $request, int $teacher, int $lesson)
    {
        $lesson = $this->profileOfferings($teacher)->findOrFail($lesson);
        $today = CarbonImmutable::today(Booking::REPORTING_TIMEZONE);
        $data = $request->validate([
            'week' => 'required|date_format:Y-m-d|after_or_equal:'.$today->toDateString().'|before_or_equal:'.$today->addDays(30)->toDateString(),
            'trial' => 'sometimes|boolean',
        ]);
        $viewer = $this->viewer($request, $lesson, (bool) ($data['trial'] ?? false));
        $week = CarbonImmutable::parse($data['week'], Booking::REPORTING_TIMEZONE);
        $slots = in_array($viewer, ['trial_unavailable', 'guardian', 'restricted'], true) && !empty($data['trial']) ? []
            : $this->schedule->preview(collect([$teacher => [$lesson->duration_minutes]]), $week, 7, 7 * 96, $this->student($request));

        return response()->json(['data' => $slots[$teacher] ?? [], 'viewer' => $viewer])->header('Cache-Control', 'private, no-store');
    }

    public function eligibility(Request $request, int $teacher, int $lesson, BookingService $bookings)
    {
        $lesson = $this->profileOfferings($teacher)->findOrFail($lesson);
        $data = $request->validate(['trial' => 'sometimes|boolean', 'starts_at' => 'sometimes|date_format:Y-m-d\TH:i:s.v\Z']);
        $trial = (bool) ($data['trial'] ?? false);
        $viewer = $this->viewer($request, $lesson, $trial);
        $start = isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at'])->utc() : null;
        $student = $this->student($request);
        if ($start && in_array($viewer, ['guest', 'student'], true) && !$this->isPreviewSlot($lesson, $start, $student)) {
            $viewer = 'slot_unavailable';
        } elseif ($viewer === 'student' && $start) {
            $viewer = $trial ? 'ready' : $bookings->previewCreditStatus($student, $lesson, $start);
        }

        return response()->json(['data' => ['status' => $viewer, 'offer' => $this->publicOffering($lesson),
            'trial_status' => $trial && $student ? $this->schedule->trialStatus($student) : null]])
            ->header('Cache-Control', 'private, no-store');
    }

    private function isPreviewSlot(Lesson $lesson, CarbonImmutable $start, ?int $student): bool
    {
        if ($start->minute % 15 || $start->second || $start->microsecond) return false;
        if ($student) return $this->schedule->covers($lesson, $student, $start);
        $day = $start->setTimezone(Booking::REPORTING_TIMEZONE)->startOfDay();
        $rows = $this->schedule->preview(collect([$lesson->teacher_id => [$lesson->duration_minutes]]), $day, 1, 96);

        return collect($rows[$lesson->teacher_id] ?? [])->contains('starts_at', $start->toISOString());
    }

    private function viewer(Request $request, Lesson $lesson, bool $trial): string
    {
        $actor = $request->user('web');
        $student = $this->student($request);
        if ($trial && ($lesson->duration_minutes !== 30 || !$lesson->teacher->teacherProfile?->offers_free_trial)) {
            return 'trial_unavailable';
        }
        if (!$actor) return 'guest';
        if ($actor->isMinorStudent()) return 'guardian';
        if (!$student) return 'restricted';
        return $trial && !$this->schedule->trialAvailable($lesson, $student) ? 'trial_unavailable' : 'student';
    }

    private function profileOfferings(int $teacher): Builder
    {
        return $this->schedule->offerings()->where('teacher_id', $teacher)
            ->with(['topic:id,name,level', 'curriculumLesson:id,title', 'teacher:id', 'teacher.teacherProfile:user_id,offers_free_trial']);
    }

    private function publicOffering(Lesson $lesson): array
    {
        return ['id' => $lesson->id, 'curriculum_lesson_id' => $lesson->curriculum_lesson_id, 'title' => $lesson->curriculumLesson->title, 'topic' => $lesson->topic->name,
            'level' => $lesson->topic->level, 'description' => $lesson->description,
            'duration' => $lesson->duration_minutes, 'price' => $lesson->price_credits];
    }

    private function publicReviews(int $teacher): Builder
    {
        return \App\Models\Review::where('teacher_id', $teacher)->publiclyEligible();
    }

    private function publicComment(?string $comment, ?User $student): ?string
    {
        if ($comment === null || $student === null) {
            return null;
        }

        $name = trim($student->first_name.' '.$student->last_name);
        $contact = 'https?://\S+|[\w.+-]+@[\w.-]+\.[\p{L}]{2,}|\+?\p{N}(?:[\p{N}\s().-]*\p{N}){6,}';
        if ($name !== '') {
            $contact .= '|(?<![\p{L}\p{N}])'.preg_quote($name, '~').'(?![\p{L}\p{N}])';
        }
        return preg_replace('~'.$contact.'~iu', '…', $comment);
    }

    public function avatar(int $teacher)
    {
        $record = $this->discovery->teachers()->findOrFail($teacher);
        abort_unless($record->hasManagedTeacherAvatar()
            && Storage::disk('local')->exists($record->profile_image), 404);
        return Storage::disk('local')->response($record->profile_image, null, [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-cache',
        ]);
    }

    private function student(Request $request): ?int
    {
        $actor = $request->user('web');
        return $actor?->role === 'student' && $actor->status === 'active'
            && $actor->hasIndependentCredentials() && !$actor->isMinorStudent() ? $actor->id : null;
    }

    private function filtersFrom(Request $request): array
    {
        $today = CarbonImmutable::today(Booking::REPORTING_TIMEZONE);
        return $request->validate([
            'curriculum_lesson_id' => 'sometimes|integer|min:1',
            'q' => 'sometimes|nullable|string|max:100',
            'levels' => 'sometimes|array|max:3', 'levels.*' => 'required|distinct|in:تأسيسي,تكميلي,متقدم',
            'topics' => 'sometimes|array|max:14', 'topics.*' => ['required', 'integer', 'distinct', Rule::exists('topics', 'id')->where('is_active', true)],
            'gender' => 'sometimes|in:male,female',
            'min_price' => 'sometimes|numeric|decimal:0,2|between:0,99999999.99',
            'max_price' => 'sometimes|numeric|decimal:0,2|between:0,99999999.99'.($request->has('min_price') ? '|gte:min_price' : ''),
            'duration' => 'sometimes|in:30,45,60',
            'trial' => 'sometimes|boolean',
            'rating' => 'sometimes|in:3,4',
            'experience' => 'sometimes|in:0-2,3-5,6-10,11+',
            'date' => 'sometimes|date_format:Y-m-d|after_or_equal:'.$today->toDateString().'|before_or_equal:'.$today->addDays(30)->toDateString(),
            'sort' => 'sometimes|in:recommended,rating,reviews,price_asc,price_desc,experience,availability',
            'page' => 'sometimes|integer|between:1,1000000',
        ]);
    }
}
