<?php

namespace App\Observers;

use App\Models\Booking;
use App\Models\CurriculumLesson;
use App\Models\Lesson;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Subscription;
use App\Models\TeacherProfile;
use App\Models\Topic;
use App\Models\User;
use App\Services\WorkflowNotifications;
use Illuminate\Database\Eloquent\Model;

class WorkflowObserver
{
    public function __construct(private WorkflowNotifications $notifications) {}

    public function created(Model $record): void
    {
        if ($record instanceof User && $record->role === 'teacher') {
            $this->notifications->send($this->notifications->admins(), 'teacher.registered', 'تسجيل معلّم جديد',
                'تم تسجيل حساب معلّم جديد.', 'teacher', $record->id, 'created');
        } elseif ($record instanceof Review) {
            $this->notifications->send([$record->teacher_id], 'review.created', 'تقييم جديد',
                'أضيف تقييم لأحد دروسك.', 'booking', $record->booking_id, 'review-'.$record->id);
        } elseif ($record instanceof Booking) {
            $this->notifications->booking($record, 'booking.created', 'حجز جديد', 'أضيف حجز جديد للدرس.', 'created');
            if ($record->meeting_url) {
                $this->bookingMeeting($record);
            }
        }
        $this->noticeForStatus($record, true);
    }

    public function updated(Model $record): void
    {
        $this->noticeForStatus($record, false);
        if ($record instanceof Booking) {
            if ($record->wasChanged(['starts_at', 'ends_at'])) {
                $this->notifications->booking($record, 'booking.rescheduled', 'تغيير موعد الحجز', 'تم تغيير موعد الدرس.');
            }
            if ($record->wasChanged('meeting_url') && $record->meeting_url) {
                $this->bookingMeeting($record);
            }
        }
        if (($record instanceof Topic || $record instanceof CurriculumLesson)
            && $record->wasChanged('is_active') && ! $record->is_active) {
            $teacherIds = $record->lessons()->whereNotNull('curriculum_lesson_id')->distinct()->pluck('teacher_id');
            $this->notifications->send($teacherIds, 'curriculum.deactivated', 'توقّف عنصر من المنهج',
                'تم تعطيل عنصر منهجي مرتبط بأحد عروضك. حجوزاتك القائمة مستمرة.',
                $record instanceof Topic ? 'topic' : 'curriculum_lesson', $record->id);
        }
    }

    private function noticeForStatus(Model $record, bool $creating): void
    {
        if ($record instanceof TeacherProfile && ($creating || $record->wasChanged('approval_status'))) {
            $this->notifications->teacherApproval($record);
        } elseif ($record instanceof User && ! $creating && $record->role === 'teacher' && $record->wasChanged('status')) {
            $title = match ($record->status) {
                'active' => 'أُعيد تفعيل حسابك', 'suspended' => 'عُلّق حسابك', default => 'تم تعطيل حسابك',
            };
            $this->notifications->send([$record->id], 'teacher.account.'.$record->status, $title,
                'تغيّرت حالة حساب المعلّم.', 'teacher', $record->id);
        } elseif ($record instanceof Lesson && ($creating || $record->wasChanged('status'))) {
            $title = ['pending' => 'عرض درس للمراجعة', 'approved' => 'اعتُمد عرض الدرس', 'rejected' => 'لم يُعتمد عرض الدرس'][$record->status] ?? null;
            if ($title) {
                $recipients = $record->status === 'pending' ? $this->notifications->admins() : [$record->teacher_id];
                $this->notifications->send($recipients, 'lesson.'.$record->status, $title, $record->title, 'lesson', $record->id);
            }
        } elseif ($record instanceof Booking && ($creating || $record->wasChanged('status'))) {
            $title = [
                'confirmed' => 'تأكيد الحجز', 'cancelled' => 'إلغاء الحجز',
                'awaiting_approval' => 'انتهى الدرس وبانتظار الاعتماد', 'completed' => 'اعتُمد إكمال الدرس',
                'no_show' => 'تسجيل غياب', 'disputed' => 'فتح نزاع على الحجز',
            ][$record->status] ?? null;
            if ($record->status === 'completed' && $record->teacher_confirmed_at && !$record->no_show_party) {
                $report = $record->lessonProgress()->first();
                if ($report) {
                    $this->notifications->progress($report->id, true, filled($report->recommendations));
                }
            }
            $resolved = ! $creating && $record->getOriginal('status') === 'disputed';
            if ($title) {
                $this->notifications->booking($record, $resolved ? 'booking.dispute_resolved' : 'booking.'.$record->status,
                    $resolved ? 'حُلّ النزاع' : $title, $title.' للحجز.', notifyAdmins: $resolved || $record->status === 'disputed');
            }
        } elseif ($record instanceof Payment && ($creating || $record->wasChanged('status'))) {
            $title = ['succeeded' => 'تم الدفع', 'failed' => 'تعذّر الدفع'][$record->status] ?? null;
            if ($title) {
                $this->notifications->send([$record->payer_id], 'payment.'.$record->status, $title,
                    'تغيّرت حالة الدفعة.', 'payment', $record->id);
            }
        } elseif ($record instanceof Subscription && ($creating || $record->wasChanged('status'))) {
            $title = ['active' => 'تفعّل الاشتراك', 'expired' => 'انتهى الاشتراك'][$record->status] ?? null;
            if ($title) {
                $owner = $record->owner;
                $recipients = $owner && $owner->status === 'active' && $owner->isIndependentStudent() ? [$owner->id] : [];
                if ($record->status === 'expired') {
                    $recipients = [...$recipients, ...$record->payments()->where('status','succeeded')->pluck('payer_id')];
                }
                $this->notifications->send($recipients, 'subscription.'.$record->status, $title,
                    'تغيّرت حالة اشتراكك.', 'subscription', $record->id);
            }
        }
    }

    private function bookingMeeting(Booking $booking): void
    {
        $this->notifications->booking($booking, 'booking.meeting', 'رابط الدرس متاح',
            'افتح تفاصيل الحجز للوصول إلى رابط الاجتماع.');
    }
}
