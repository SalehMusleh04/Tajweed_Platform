<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

class DemoAccountsSeeder
{
    private const FIRST = [
        ['أحمد', 'عمر', 'علي', 'يوسف', 'محمود', 'حمزة', 'معاذ', 'يزن', 'ليث', 'أنس'],
        ['آية', 'مريم', 'سارة', 'رُبى', 'فرح', 'نور', 'رنا', 'لينا', 'هبة', 'ديمة'],
    ];
    private const LAST = ['التميمي', 'الحسبان', 'الزيودي', 'العون', 'النسور', 'الرفاعي', 'العبادي', 'النوافلة', 'الخطيب', 'عودة'];

    public static function childIdentity(string $parentEmail, int $position): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "tajweed.example.test/phase7/{$parentEmail}/{$position}")->toString();
    }

    public function create(string $password, string $pin): array
    {
        $now = CarbonImmutable::now('Asia/Amman');
        $passwordHash = Hash::make($password);
        $pinHash = Hash::make($pin);
        $cohort = ['teacher' => [], 'parent' => [], 'student' => []];
        foreach (['teacher' => 20, 'parent' => 15, 'student' => 80] as $role => $count) {
            for ($i = 0; $i < $count; $i++) {
                $gender = $i % 2;
                $managed = $role === 'student' && $i < 30;
                $transitioned = $role === 'student' && in_array($i, [68, 69], true);
                $minor = $role === 'student' && $i >= 68;
                $parent = $managed ? $cohort['parent'][intdiv($i, 4)] : ($transitioned ? $cohort['parent'][$i - 68] : null);
                $status = match (true) {
                    $role === 'teacher' && $i === 16, $role === 'student' && $i === 78 => 'suspended',
                    $role === 'teacher' && $i === 17, $role === 'student' && $i === 79 => 'inactive',
                    default => 'active',
                };
                $created = $now->subDays(104 + $i % 17)->utc();
                $email = $managed ? null : sprintf('demo.%s.%02d@example.test', $role, $i + 1);
                $lastName = $parent['last_name'] ?? self::LAST[($i + intdiv($i, 10) * 3) % 10];
                $verification = $role === 'parent' ? match (true) {
                    $i < 9 => 'approved', $i < 11 => 'pending', $i < 13 => 'rejected', default => 'not_submitted',
                } : null;
                $id = DB::table('users')->insertGetId([
                    'first_name' => self::FIRST[$gender][intdiv($i, 2) % 10],
                    'last_name' => $lastName,
                    'gender' => $gender ? 'female' : 'male',
                    'date_of_birth' => $now->subYears($role === 'student'
                        ? ($managed ? 6 + $i % 5 : ($minor ? 12 + $i % 6 : 20 + $i % 15)) : 26 + $i % 18)->toDateString(),
                    'timezone' => 'Asia/Amman', 'role' => $role, 'status' => $status, 'parent_id' => $parent['id'] ?? null,
                    'email' => $email, 'password' => $managed ? null : $passwordHash,
                    'email_verified_at' => !$managed && !($role === 'parent' && $i === 14) ? $created->addDay() : null,
                    'verification_status' => $verification,
                    'guardian_declared_at' => in_array($verification, ['approved', 'pending', 'rejected'], true) ? $created->addDay() : null,
                    'verified_at' => $verification === 'approved' ? $created->addDays(2) : null,
                    'rejection_reason' => $verification === 'rejected' ? 'مثال تدريبي لحالة طلب معاد للتصحيح.' : null,
                    'parent_pin' => $verification === 'approved' ? $pinHash : null,
                    'child_access_version' => $managed ? self::childIdentity($parent['email'], $i % 4) : null,
                    'child_independent_at' => $transitioned ? $now->subDays(10)->utc() : null,
                    'created_at' => $created, 'updated_at' => $transitioned ? $now->subDays(10)->utc() : $created,
                ]);
                $cohort[$role][] = [
                    'id' => $id, 'parent_id' => $parent['id'] ?? null, 'status' => $status, 'last_name' => $lastName,
                    'email' => $email, 'managed' => $managed, 'minor' => $minor, 'transitioned' => $transitioned,
                    'verification' => $verification,
                ];
                if ($role === 'teacher') {
                    $approval = match ($i) { 17 => 'draft', 18 => 'pending', 19 => 'rejected', default => 'approved' };
                    DB::table('teacher_profiles')->insert([
                        'user_id' => $id, 'approval_status' => $approval, 'experience_years' => 3 + $i % 14,
                        'bio' => 'معلّم تجويد في الأردن. أقدّم دروسًا فردية تجمع بين شرح الأحكام والتطبيق على التلاوة.',
                        'qualifications' => $approval === 'draft' ? null : 'دورات في أحكام التجويد وتصحيح التلاوة.',
                        'rejection_reason' => $approval === 'rejected' ? 'يرجى توضيح المؤهلات في طلب المراجعة.' : null,
                        'approved_at' => $approval === 'approved' ? $created->addDays(2) : null,
                        'offers_free_trial' => $i % 3 === 0, 'created_at' => $created, 'updated_at' => $created->addDays(2),
                    ]);
                }
            }
        }
        return $cohort;
    }
}
