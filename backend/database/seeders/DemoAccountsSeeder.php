<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoAccountsSeeder
{
    private const FIRST = [
        ['أحمد', 'عمر', 'علي', 'يوسف', 'محمود', 'حمزة', 'معاذ', 'يزن', 'ليث', 'أنس'],
        ['آية', 'مريم', 'سارة', 'رُبى', 'فرح', 'نور', 'رنا', 'لينا', 'هبة', 'ديمة'],
    ];
    private const LAST = ['التميمي', 'الحسبان', 'الزيودي', 'العون', 'النسور', 'الرفاعي', 'العبادي', 'النوافلة', 'الخطيب', 'عودة'];

    public function create(string $password): array
    {
        $now = CarbonImmutable::now('Asia/Amman');
        $passwordHash = Hash::make($password);
        $cohort = ['teacher' => [], 'student' => []];
        foreach (['teacher' => 20, 'student' => 80] as $role => $count) {
            for ($i = 0; $i < $count; $i++) {
                $gender = $i % 2;
                $minor = $role === 'student' && $i >= 68;
                $status = match (true) {
                    $role === 'teacher' && $i === 16, $role === 'student' && $i === 78 => 'suspended',
                    $role === 'teacher' && $i === 17, $role === 'student' && $i === 79 => 'inactive',
                    default => 'active',
                };
                $created = $now->subDays(104 + $i % 17)->utc();
                $email = sprintf('demo.%s.%02d@example.test', $role, $i + 1);
                $lastName = self::LAST[($i + intdiv($i, 10) * 3) % 10];
                $id = DB::table('users')->insertGetId([
                    'first_name' => self::FIRST[$gender][intdiv($i, 2) % 10],
                    'last_name' => $lastName,
                    'gender' => $gender ? 'female' : 'male',
                    'date_of_birth' => $now->subYears($role === 'student'
                        ? ($minor ? 12 + $i % 6 : 20 + $i % 15) : 26 + $i % 18)->toDateString(),
                    'timezone' => 'Asia/Amman', 'role' => $role, 'status' => $status,
                    'email' => $email, 'password' => $passwordHash,
                    'email_verified_at' => $created->addDay(),
                    'created_at' => $created, 'updated_at' => $created,
                ]);
                $cohort[$role][] = [
                    'id' => $id, 'status' => $status, 'last_name' => $lastName,
                    'email' => $email, 'minor' => $minor,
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
