<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DemoActivitySeeder
{
    public function create(array $accounts, int $admin): void
    {
        $now = CarbonImmutable::now('Asia/Amman');
        $catalog = DB::table('curriculum_lessons as c')->join('topics as t', 't.id', '=', 'c.topic_id')
            ->where('c.is_active', true)->where('t.is_active', true)->orderBy('c.id')
            ->get(['c.id', 'c.topic_id', 'c.title'])->all();
        if (count($catalog) < 10) {
            throw new RuntimeException('At least ten active curriculum titles are needed.');
        }
        $students = array_values(array_filter($accounts['student'], fn ($student) => $student['status'] === 'active'));
        $payingStudents = array_values(array_filter($students, fn ($student) => !$student['minor']));
        $trialStudents = array_values(array_filter($students, fn ($student) => $student['minor']));
        [$subscriptions, $accountNotices] = $this->subscriptions($payingStudents, $now);
        $trialUsed = [];
        $appointments = [];
        $notices = [];
        foreach ($accounts['parent'] as $parent) {
            if ($parent['verification'] !== 'not_submitted') {
                $notices[] = $this->notice($parent['verification'] === 'pending' ? $admin : $parent['id'],
                    'parent.verification.'.$parent['verification'], 'تحديث اعتماد وليّ الأمر',
                    'سجل تجريبي لحالة الاعتماد.', 'parent', $parent['id'], $now->subDays(5), false);
            }
        }
        foreach (array_slice($accounts['teacher'], 0, 16) as $index => $teacher) {
            $offerings = $this->offerings($teacher['id'], $index, $catalog, $now, $admin, $notices);
            $offDays = [5, $index % 2 ? 6 : 2];
            foreach (array_diff(range(0, 6), $offDays) as $day) {
                DB::table('teacher_availabilities')->insert([
                    'teacher_id' => $teacher['id'], 'day_of_week' => $day,
                    'start_time' => '14:00:00', 'end_time' => $index % 2 ? '22:00:00' : '21:00:00',
                    'is_available' => true, 'created_at' => $now->subDays(94)->utc(), 'updated_at' => $now->utc(),
                ]);
            }
            $count = $index < 8 ? 38 : 37;
            for ($slot = 0; $slot < $count; $slot++) {
                $offering = $offerings[$slot % count($offerings)];
                $status = match (true) {
                    $slot < 18 => 'completed',
                    $slot < 20 => 'disputed',
                    $slot === 20 => 'awaiting_approval',
                    $slot < 24 => 'no_show',
                    $slot < 29 => 'cancelled',
                    $slot % 3 === 0 => 'reserved',
                    default => 'confirmed',
                };
                $offset = $slot < 29 ? -89 + intdiv(84 * $slot, 28) + $index % 2 : 1 + 3 * ($slot - 29) + $index % 2;
                $start = $now->startOfDay()->addDays($offset)->setHour(15 + $index % 6);
                while (in_array($start->dayOfWeek, $offDays, true)) {
                    $start = $start->addDay();
                }
                $trial = $slot === 14 && $index % 3 === 0;
                if ($trial) {
                    $offering = current(array_filter($offerings, fn ($record) => $record['duration'] === 30));
                }
                $end = $start->addMinutes($offering['duration']);
                $price = $trial ? 0 : $offering['price'];
                $eligible = $trial ? array_values(array_filter($trialStudents, fn ($record) => !isset($trialUsed[$record['id']]))) : $payingStudents;
                [$student, $payer] = $this->assignStudent($eligible, $index, $slot, $start, $end, $price, $subscriptions, $appointments);
                if ($trial) {
                    $trialUsed[$student] = true;
                }
                $late = $status === 'cancelled' && $slot % 2 === 0;
                $noShow = $status === 'no_show' ? ($slot % 2 ? 'student' : 'teacher') : null;
                $confirmedAt = match ($status) {
                    'awaiting_approval' => $now->subHour(),
                    'completed', 'disputed' => $end->addMinutes(15),
                    default => null,
                };
                $completedAt = $status === 'completed' ? $confirmedAt->addDay() : null;
                $cancelledAt = $status === 'cancelled' ? $start->subHours($late ? 2 : 18) : null;
                $createdAt = min($start->subDays(2), $now->subHours(2));
                $id = DB::table('bookings')->insertGetId([
                    'booked_by_id' => $payer, 'student_id' => $student, 'lesson_id' => $offering['id'],
                    'subscription_id' => $trial ? null : $subscriptions[$student]['id'],
                    'starts_at' => $start->utc(), 'ends_at' => $end->utc(), 'price_credits' => $price / 100,
                    'status' => $status, 'is_trial' => $trial,
                    'meeting_url' => in_array($status, ['confirmed', 'completed', 'awaiting_approval', 'disputed', 'no_show'], true)
                        ? 'https://meeting.example.test/lesson/'.$offering['id'].'-'.$slot : null,
                    'teacher_confirmed_at' => $confirmedAt?->utc(), 'completed_at' => $completedAt?->utc(),
                    'cancelled_at' => $cancelledAt?->utc(), 'cancelled_by_id' => $cancelledAt ? $admin : null,
                    'cancellation_reason' => $cancelledAt ? ($late ? 'طرأ ظرف عائلي قبل بدء الدرس.' : 'طلب تغيير الموعد مسبقًا.') : null,
                    'no_show_party' => $noShow, 'cancellation_penalty_credits' => $late ? $price / 100 : 0,
                    'created_at' => $createdAt->utc(),
                    'updated_at' => ($completedAt ?? $confirmedAt ?? $cancelledAt ?? ($status === 'no_show' ? $end : $createdAt))->utc(),
                ]);
                if (!$trial) {
                    $subscriptions[$student]['reserved'] += in_array($status, ['reserved', 'confirmed', 'awaiting_approval', 'disputed'], true) ? $price : 0;
                    $subscriptions[$student]['used'] += ($status === 'completed' || $noShow === 'student' || $late) ? $price : 0;
                }
                if ($status === 'completed' && ($slot < 15 || ($slot === 15 && $index < 10))) {
                    $evaluated = $completedAt->addHours(3);
                    $progress = DB::table('lesson_progress')->insertGetId([
                        'booking_id' => $id, 'understanding_level' => ['needs_practice', 'good', 'excellent'][($slot + $index) % 3],
                        'mastery_status' => ($slot + $index) % 3 === 2 ? 'mastered' : 'in_progress',
                        'teacher_notes' => 'طبّق الطالب قاعدة الدرس في تلاوة قصيرة.',
                        'recommendations' => $slot % 2 === 0 ? 'أعد قراءة المثال ببطء وراجع مخارج الحروف.' : null,
                        'created_at' => $evaluated->utc(), 'updated_at' => $evaluated->utc(),
                    ]);
                    if ($slot % 4 === 0) {
                        $notices[] = $this->notice($student, 'progress.created', 'تقرير تعلّم جديد', 'تجد التقرير في تقدّم التعلّم.',
                            'progress', $progress, $evaluated, $slot === 0);
                        if ($payer !== $student) {
                            $notices[] = $this->notice($payer, 'progress.created', 'تقرير تعلّم جديد', 'تجد التقرير في تقدّم التعلّم.',
                                'progress', $progress, $evaluated, $slot === 0);
                        }
                    }
                }

                if ($slot < 9 || ($slot === 9 && $index < 6)) {
                    DB::table('reviews')->insert([
                        'booking_id' => $id, 'reviewer_id' => $payer, 'teacher_id' => $teacher['id'], 'rating' => 3 + ($slot + $index) % 3,
                        'comment' => ['الشرح واضح والتطبيق ساعدني في ضبط النطق.', 'أفادتني أمثلة التلاوة في مراجعة الأحكام.', 'تدريب جيّد وأحتاج وقتًا أطول للتطبيق.'][$slot % 3],
                        'created_at' => $completedAt->addHours(2)->utc(), 'updated_at' => $completedAt->addHours(2)->utc(),
                    ]);
                }
                if ($slot === 0) {
                    $notices[] = $this->notice($teacher['id'], 'review', 'تقييم جديد', 'أضيف تقييم للدرس.', 'booking', $id, $completedAt->addHours(2), true);
                }
                if (in_array($slot, [3, 7, 10, 18, 19, 20, 22, 23, 25, 29, 30, 33], true)) {
                    $title = [
                        'completed' => 'اكتمل الدرس', 'disputed' => 'حجز قيد النزاع', 'awaiting_approval' => 'بانتظار اعتماد الإكمال',
                        'no_show' => 'تسجيل غياب', 'cancelled' => 'إلغاء حجز', 'reserved' => 'حجز قيد التأكيد', 'confirmed' => 'تأكيد موعد الدرس',
                    ][$status];
                    $recipient = match ($slot) { 18 => $admin, 19, 20, 25, 30 => $payer, 7, 23, 33 => $student, default => $teacher['id'] };
                    $notices[] = $this->notice($recipient, 'booking.'.$status, $title, 'هناك تحديث على حجز درس التجويد.',
                        'booking', $id, $completedAt ?? $confirmedAt ?? $cancelledAt ?? ($status === 'no_show' ? $end : $createdAt), $slot % 2 === 0);
                }
            }
        }
        foreach ($subscriptions as $subscription) {
            DB::table('subscriptions')->where('id', $subscription['id'])->update([
                'credits_reserved' => $subscription['reserved'] / 100, 'credits_used' => $subscription['used'] / 100,
            ]);
        }
        foreach (array_slice($accounts['teacher'], 16) as $offset => $teacher) {
            $this->offerings($teacher['id'], $offset + 16, $catalog, $now, $admin, $notices);
        }
        foreach (array_slice($students, 0, 5) as $index => $student) {
            DB::table('safety_reports')->insert([
                'student_id' => $student['id'], 'booking_id' => null,
                'category' => ['conduct', 'lesson', 'safety'][$index % 3],
                'description' => '[DEMO] بلاغ خيالي لاختبار صندوق الدعم في بيئة التطوير.',
                'created_at' => $now->subDays($index + 1)->utc(),
            ]);
        }
        DB::table('notifications')->insert([...$notices, ...$accountNotices]);
    }

    private function offerings(int $teacher, int $index, array $catalog, CarbonImmutable $now, int $admin, array &$notices): array
    {
        $bookable = [];
        for ($slot = 0; $slot < ($index < 16 ? 10 : 5); $slot++) {
            $title = $catalog[($index * 7 + $slot) % count($catalog)];
            $duration = [30, 45, 60][($slot + $index) % 3];
            $price = 250 + ($duration - 30) * 10 + ($index % 5) * 25;
            $status = $index >= 16
                ? ($index === 19 ? 'rejected' : 'pending')
                : match ($slot) { 8 => 'pending', 9 => 'rejected', default => 'approved' };
            $created = $slot < 8 ? $now->subDays(92) : $now->subDays(2 + $index % 6);
            $id = DB::table('lessons')->insertGetId([
                'teacher_id' => $teacher, 'topic_id' => $title->topic_id, 'curriculum_lesson_id' => $title->id,
                'title' => $title->title, 'duration_minutes' => $duration, 'price_credits' => $price / 100,
                'description' => 'مراجعة قصيرة، أمثلة من التلاوة، وتطبيق فردي على '.$title->title.'.',
                'is_active' => $slot !== 7, 'status' => $status,
                'rejection_reason' => $status === 'rejected' ? 'يرجى توضيح التمرين العملي للدرس.' : null,
                'created_at' => $created->utc(), 'updated_at' => $created->addHours(12)->utc(),
            ]);
            if ($slot < 7) {
                $bookable[] = ['id' => $id, 'price' => $price, 'duration' => $duration];
            }
            if (in_array($slot, [0, 3, 6, 8, 9], true)) {
                $notices[] = $this->notice($status === 'pending' ? $admin : $teacher, 'lesson.'.$status,
                    ['pending' => 'عرض درس للمراجعة', 'approved' => 'اعتُمد عرض الدرس', 'rejected' => 'يلزم تعديل عرض الدرس'][$status],
                    $title->title, 'lesson', $id, $created->addHours(12), $slot < 6);
            }
        }
        return $bookable;
    }

    private function subscriptions(array $students, CarbonImmutable $now): array
    {
        $plans = DB::table('subscription_plans')->where('is_active', true)->orderBy('duration_months')->get();
        $long = $plans->first(fn ($plan) => $plan->duration_months >= 5 && $plan->credits >= 100);
        $short = $plans->first();
        if (! $long || ! $short) {
            throw new RuntimeException('An active plan covering at least five months and 100 credits is required.');
        }
        $owners = array_values($students);
        $subscriptions = [];
        $notices = [];
        for ($i = 0; $i < 100; $i++) {
            $main = $i < count($owners) - 4;
            $student = $owners[$i % count($owners)];
            $owner = $student['id'];
            $payer = $student['managed'] ? $student['parent_id'] : $owner;
            $status = $main ? 'active' : ($i % 2 ? 'expired' : 'cancelled');
            $plan = $main ? $long : $short;
            $starts = match ($status) {
                'active' => $now->subDays(93), 'expired' => $now->subMonthsNoOverflow($plan->duration_months)->subDays(2 + $i % 27),
                default => $now->subDays(8 + $i % 20),
            };
            $expires = $starts->addMonthsNoOverflow($plan->duration_months);
            $amount = (int) round((float) $plan->credits * 100);
            $id = DB::table('subscriptions')->insertGetId([
                'owner_id' => $owner, 'plan_id' => $plan->id, 'credits_total' => $amount / 100,
                'starts_at' => $starts->utc(), 'expires_at' => $expires->utc(), 'status' => $status,
                'created_at' => $starts->utc(), 'updated_at' => ($status === 'expired' ? $expires : $starts)->utc(),
            ]);
            $payment = $this->payment($payer, $owner, $plan, $id, $i + 1, $status === 'cancelled' ? 'refunded' : 'succeeded', $starts);
            if ($main) {
                $subscriptions[$owner] = ['id' => $id, 'limit' => $amount, 'reserved' => 0, 'used' => 0];
            }
            if ($i < 5 || $i >= 96) {
                $notices[] = $this->notice($payer, 'subscription.'.$status, 'تحديث الاشتراك', 'تغيّرت حالة اشتراكك في المنصة.',
                    'subscription', $id, $status === 'expired' ? $expires : $starts, $i % 2 === 0);
            }
            if ($i >= 97) {
                $notices[] = $this->notice($payer, 'payment', 'تحديث الدفعة', 'رُصد تحديث على دفعة الاشتراك.',
                    'payment', $payment, $starts, false);
            }
        }
        foreach (range(0, 9) as $i) {
            $student = $owners[count($owners) - 4 + intdiv($i, 3)];
            $payer = $student['managed'] ? $student['parent_id'] : $student['id'];
            $status = ['pending', 'failed', 'cancelled'][$i % 3];
            $this->payment($payer, $student['id'], $short, null, 101 + $i, $status, $now->subDays($i + 1));
        }
        return [$subscriptions, $notices];
    }

    private function payment(int $payer, int $owner, object $plan, ?int $subscription, int $index, string $status, CarbonImmutable $date): int
    {
        return DB::table('payments')->insertGetId([
            'payer_id' => $payer, 'checkout_child_id' => $owner, 'plan_id' => $plan->id, 'subscription_id' => $subscription,
            'amount' => $plan->price_jod, 'currency' => 'JOD', 'payment_provider' => 'demo',
            'transaction_reference' => sprintf('demo-payment-%03d', $index), 'status' => $status,
            'paid_at' => in_array($status, ['succeeded', 'refunded'], true) ? $date->utc() : null,
            'created_at' => $date->utc(), 'updated_at' => $date->utc(),
        ]);
    }

    private function assignStudent(array $students, int $teacher, int $slot, CarbonImmutable $start,
        CarbonImmutable $end, int $price, array $subscriptions, array &$appointments): array
    {
        $practiceSlot = $slot === 7 ? 0 : $slot;
        for ($attempt = 0; $attempt < count($students); $attempt++) {
            $student = $students[($teacher * 11 + $practiceSlot * 7 + $attempt) % count($students)];
            $payer = $student['managed'] ? $student['parent_id'] : $student['id'];
            $account = $subscriptions[$student['id']] ?? null;
            if ($price > 0 && (!$account || $account['used'] + $account['reserved'] + $price > $account['limit'])) {
                continue;
            }
            foreach ($appointments[$student['id']] ?? [] as [$from, $to]) {
                if ($start < $to && $end > $from) {
                    continue 2;
                }
            }
            $appointments[$student['id']][] = [$start, $end];
            return [$student['id'], $payer];
        }
        throw new RuntimeException('Could not allocate a non-overlapping demo booking.');
    }

    private function notice(int $user, string $type, string $title, string $message, string $entity, int $id,
        CarbonImmutable $time, bool $read): array
    {
        return [
            'id' => (string) Str::uuid(), 'notifiable_type' => (new User)->getMorphClass(), 'notifiable_id' => $user,
            'type' => 'demo.'.$type, 'data' => json_encode([
                'title' => $title, 'message' => $message, 'entity' => $entity, 'entity_id' => $id,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => $time->utc(), 'updated_at' => $time->utc(), 'read_at' => $read ? $time->utc() : null,
        ];
    }
}
