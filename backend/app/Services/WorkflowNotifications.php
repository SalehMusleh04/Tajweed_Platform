<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\LessonProgress;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Throwable;

class WorkflowNotifications
{
    public const EDUCATIONAL_EVENTS = [
        'booking.created', 'booking.confirmed', 'booking.cancelled', 'booking.rescheduled', 'booking.meeting',
        'booking.reminder', 'booking.awaiting_approval', 'booking.completed', 'booking.no_show',
        'booking.disputed', 'booking.dispute_resolved', 'progress.created', 'progress.updated',
        'progress.mastered', 'progress.recommendation',
    ];

    public static function educationalEvents(): array
    {
        return [...self::EDUCATIONAL_EVENTS, 'demo.booking.reserved',
            ...array_map(fn ($event) => 'demo.'.$event, self::EDUCATIONAL_EVENTS)];
    }

    public function progress(int $id, bool $created, bool $recommendation): void
    {
        DB::afterCommit(function () use ($id, $created, $recommendation): void {
            try {
                $report = LessonProgress::with(['booking.student.parent', 'booking.lesson.curriculumLesson.topic'])->find($id);
                $student = $report?->booking?->student;
                if (!$student || $student->status !== 'active' || $report->booking->status !== 'completed') {
                    return;
                }

                $parent = $student->isManagedChild() && $student->parent?->canManageChildren() ? $student->parent_id : null;
                $recipients = [$student->id, $parent];
                $this->send($recipients, $created ? 'progress.created' : 'progress.updated',
                    $created ? 'تقرير تعلّم جديد' : 'تحديث تقرير التعلّم', 'يمكنك مراجعة التقرير ضمن تقدّم التعلّم.',
                    'progress', $id, $created ? 'created' : now()->toDateString());

                if ($recommendation && filled($report->recommendations)) {
                    $this->send($recipients, 'progress.recommendation', 'توصية تعليمية جديدة',
                        'توجد توصية في تقرير التعلّم.', 'progress', $id, now()->toDateString());
                }

                $lesson = $report->booking->lesson->curriculumLesson;
                if ($lesson?->is_active && $lesson->topic?->is_active && $report->mastery_status === 'mastered') {
                    $latest = app(LearningProgress::class)->finalized($student->id)
                        ->whereRelation('booking.lesson', 'curriculum_lesson_id', $lesson->id)->first();
                    if ($latest?->id === $report->id) {
                        $this->send($recipients, 'progress.mastered', 'تحقّق إتقان درس', 'أُضيف إنجاز إلى تقدّم التعلّم.',
                            'curriculum_lesson', $lesson->id, 'student-'.$student->id);
                    }
                }
            } catch (Throwable $failure) {
                report($failure);
            }
        });
    }

    public function send(iterable $recipients, string $event, string $title, string $message,
        string $entity, int $id, ?string $occurrence = null): void
    {
        $occurrence ??= (string) Str::uuid();
        $recipients = collect($recipients)->filter()->unique()->values();
        DB::afterCommit(function () use ($recipients, $event, $title, $message, $entity, $id, $occurrence): void {
            try {
                $now = now();
                $morph = (new User)->getMorphClass();
                $data = json_encode([
                    'title' => $title, 'message' => $message, 'entity' => $entity, 'entity_id' => $id,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $rows = $recipients->map(fn ($recipient) => [
                    'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "tajweed/{$recipient}/{$event}/{$entity}/{$id}/{$occurrence}")->toString(),
                    'notifiable_type' => $morph, 'notifiable_id' => $recipient, 'type' => $event,
                    'data' => $data, 'read_at' => null, 'created_at' => $now, 'updated_at' => $now,
                ])->all();
                if ($rows !== []) {
                    DatabaseNotification::query()->toBase()->upsert($rows, ['id'], ['id']);
                }
            } catch (Throwable $failure) {
                report($failure);
            }
        });
    }

    public function admins(): array
    {
        return User::where('role', 'admin')->where('status', 'active')->pluck('id')->all();
    }

    public function teacherApproval(TeacherProfile $profile): void
    {
        $titles = ['pending' => 'طلب اعتماد معلّم', 'approved' => 'تم اعتماد حسابك', 'rejected' => 'لم يُعتمد طلبك'];
        $status = $profile->approval_status;
        if (isset($titles[$status])) {
            $this->send($status === 'pending' ? [$profile->user_id, ...$this->admins()] : [$profile->user_id],
                'teacher.'.$status, $titles[$status], $status === 'pending' ? 'أُرسل طلب الاعتماد للمراجعة.' : 'تغيّرت حالة طلب اعتماد المعلّم.',
                'teacher_profile', $profile->id);
        }
    }

    public function booking(Booking $booking, string $event, string $title, string $message,
        ?string $occurrence = null, bool $notifyAdmins = false): void
    {
        $recipients = [$booking->student_id, $booking->booked_by_id, $booking->lesson?->teacher_id,
            $booking->subscription?->owner_id];
        if ($notifyAdmins) {
            $recipients = [...$recipients, ...$this->admins()];
        }
        $this->send($recipients, $event, $title, $message, 'booking', $booking->id, $occurrence);
    }

    public function payoutStatus(int $teacher, int $payout, string $message, string $transitionId): void
    {
        $this->send([$teacher], 'payout.status', 'تحديث مستحقات المعلّم', $message, 'payout', $payout, $transitionId);
    }
}
