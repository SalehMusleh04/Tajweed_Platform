<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoDataSeeder extends Seeder
{
    private const EMAIL_PATTERN = '/^demo\.(teacher|student|parent)\.[0-9]{2}@example\.test$/D';

    public function run(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        $host = $connection->getConfig('host');
        $isolated = app()->environment('testing') && preg_match('/^tajweed_demo_test_[a-f0-9]{12}$/D', $database);
        if (!in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || !in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || !($isolated || (app()->environment('local') && $database === 'tajweed_db'))) {
            throw new RuntimeException('Demo refresh requires the local development database or an isolated demo test database.');
        }

        $password = config('demo_data.password');
        $previousPassword = config('demo_data.previous_password');
        $pin = config('demo_data.parent_pin');
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72
            || str_contains($password, "\0") || !is_string($pin) || !preg_match('/^[0-9]{6}$/D', $pin)) {
            throw new RuntimeException('Configure DEMO_DATA_PASSWORD and DEMO_PARENT_PIN locally before seeding.');
        }

        DB::transaction(function () use ($password, $previousPassword, $pin): void {
            $users = DB::table('users')->orderBy('id')->lockForUpdate()->get();
            $demo = $users->where('role', '!=', 'admin');
            $parents = $demo->where('role', 'parent')->keyBy('id');
            foreach ($demo as $user) {
                if ($user->email === null && $user->password === null && $user->role === 'student') {
                    $parent = $parents->get($user->parent_id);
                    $identities = is_string($parent?->email) ? array_map(fn ($i) => DemoAccountsSeeder::childIdentity($parent->email, $i), range(0, 3)) : [];
                    $identified = in_array($user->child_access_version, $identities, true) && !$user->child_independent_at;
                } else {
                    $identified = is_string($user->email) && is_string($user->password)
                        && preg_match(self::EMAIL_PATTERN, $user->email, $matches) && $matches[1] === $user->role
                        && (password_verify($password, $user->password)
                            || (filled($previousPassword) && password_verify($previousPassword, $user->password)));
                }
                if (!$identified) {
                    throw new RuntimeException('Refresh halted. At least one account lacks the demo dataset identity.');
                }
            }
            if (DB::table('topics')->count() !== 14 || DB::table('curriculum_lessons')->count() !== 55) {
                throw new RuntimeException('The approved 14-topic, 55-title curriculum is required.');
            }
            $admin = $users->where('role', 'admin')->where('status', 'active')->first();
            if (!$admin) {
                throw new RuntimeException('An active administrator is required for historical demo decisions.');
            }

            $this->purge($demo->pluck('id')->all(), $demo->pluck('email')->filter()->all());
            $cohort = (new DemoAccountsSeeder())->create($password, $pin);
            (new DemoActivitySeeder())->create($cohort, $admin->id);
        });
    }

    private function purge(array $ids, array $emails): void
    {
        $owned = [
            'lessons' => 'teacher_id', 'bookings' => 'student_id', 'reviews' => 'reviewer_id',
            'payments' => 'payer_id', 'subscriptions' => 'owner_id',
            'teacher_availabilities' => 'teacher_id', 'teacher_profiles' => 'user_id',
        ];
        foreach ($owned as $table => $owner) {
            if (DB::table($table)->whereNotIn($owner, $ids)->exists()) {
                throw new RuntimeException("Refresh halted. {$table} contains rows outside the demo cohort.");
            }
        }
        if (DB::table('payments')->where(fn ($query) => $query->where('payment_provider', '<>', 'demo')
            ->orWhereNull('payment_provider')->orWhereNull('transaction_reference')
            ->orWhere('transaction_reference', 'not like', 'demo-payment-%')->orWhereNotNull('stripe_session_id'))->exists()) {
            throw new RuntimeException('Refresh halted. A payment has unverified provenance.');
        }
        if (DB::table('lessons')->where(fn ($query) => $query->whereNull('description')
            ->orWhere('description', 'not like', 'مراجعة قصيرة، أمثلة من التلاوة، وتطبيق فردي على %.'))->exists()) {
            throw new RuntimeException('Refresh halted. An offering was not identified as seeded demo data.');
        }
        if (DB::table('messages')->exists() || DB::table('safety_reports')->where(fn ($query) =>
            $query->whereNotIn('student_id', $ids)->orWhere('description', 'not like', '[DEMO] %'))->exists()
            || DB::table('users')->whereIn('id', $ids)->whereNotNull('parent_identity_document_path')->exists()) {
            throw new RuntimeException('Refresh halted. Confidential records require separate review.');
        }

        DB::table('safety_reports')->whereIn('student_id', $ids)->where('description', 'like', '[DEMO] %')->delete();
        DB::table('lesson_progress')->whereIn('booking_id', DB::table('bookings')->whereIn('student_id', $ids)->select('id'))->delete();
        foreach (['reviews', 'bookings', 'payments', 'subscriptions', 'lessons',
            'teacher_availabilities', 'teacher_profiles'] as $table) {
            DB::table($table)->whereIn($owned[$table], $ids)->delete();
        }
        $morph = (new User)->getMorphClass();
        DB::table('notifications')->where('notifiable_type', $morph)->where(fn ($query) => $query
            ->whereIn('notifiable_id', $ids)->orWhere('type', 'like', 'demo.%'))->delete();
        DB::table('sessions')->whereIn('user_id', $ids)->delete();
        DB::table('personal_access_tokens')->where('tokenable_type', $morph)->whereIn('tokenable_id', $ids)->delete();
        DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();
        DB::table('users')->whereIn('id', $ids)->where('role', 'student')->delete();
        DB::table('users')->whereIn('id', $ids)->delete();
    }
}
