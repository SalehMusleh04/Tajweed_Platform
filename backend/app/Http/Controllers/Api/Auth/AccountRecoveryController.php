<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\ResetPublicPassword;
use App\Notifications\VerifyPublicEmail;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Throwable;

class AccountRecoveryController extends Controller
{
    public function forgot(Request $request, Timebox $timebox)
    {
        abort_unless($request->hasSession(), 419);
        $email = $request->validate(['email' => 'required|email|max:255'])['email'];
        $locale = $request->input('locale') === 'ar' ? 'ar' : 'en';
        $timebox->call(function () use ($email, $locale): void {
            try {
                Password::sendResetLink($this->credentials($email), fn (User $user, string $token) =>
                    $user->notify((new ResetPublicPassword($token))->locale($locale)));
            } catch (Throwable $error) {
                report($error);
            }
        }, 350000);

        return response()->json([], 202);
    }

    public function reset(Request $request)
    {
        abort_unless($request->hasSession(), 419);
        $data = $request->validate([
            'email' => 'required|email|max:255', 'token' => 'required|string|max:255',
            'password' => ['bail', 'required', 'string', 'min:8', 'max:72', 'confirmed',
                static function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) $fail('اختر كلمة مرور أقصر وبدون أحرف تحكّم غير صالحة.');
                }],
        ]);
        $credentials = $this->credentials($data['email']);
        $status = DB::transaction(function () use ($data, $credentials) {
            // Serialize token consumption for a single account.
            User::where('email', $credentials['email'])->lockForUpdate()->first(['id']);
            return Password::reset($credentials + ['token' => $data['token'], 'password' => $data['password']],
                function (User $user, string $password): void {
                    $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                    DB::afterCommit(function () use ($user): void {
                        if (config('session.driver') === 'database') {
                            DB::connection(config('session.connection'))->table(config('session.table'))
                                ->where('user_id', $user->id)->delete();
                        }
                        event(new PasswordReset($user));
                    });
                });
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'رابط إعادة التعيين غير صالح أو انتهت صلاحيته.']);
        }
        if ($request->user('web')?->email === $credentials['email']) {
            auth('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function resend(Request $request)
    {
        $user = $request->user('web');
        abort_unless($this->supported($user), 403);
        if (!$user->hasVerifiedEmail()) {
            try {
                $user->notify((new VerifyPublicEmail())->locale($request->input('locale') === 'ar' ? 'ar' : 'en'));
            } catch (Throwable $error) {
                report($error);
                return response()->json(['message' => 'email_delivery_unavailable'], 503);
            }
            $mailer = config('mail.default');
            if (!app()->environment('testing') && in_array($mailer, ['log', 'array'], true)) {
                return response()->json(['message' => 'email_delivery_unavailable'], 503);
            }
        }

        return response()->noContent();
    }

    public function verify(Request $request, int $id, string $hash)
    {
        $verified = $request->hasValidSignature() && DB::transaction(function () use ($id, $hash) {
            $user = User::whereKey($id)->lockForUpdate()->first();
            if (!$user || !$this->supported($user) || !hash_equals(sha1($user->getEmailForVerification()), $hash)) return false;
            if (!$user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
                DB::afterCommit(fn () => event(new Verified($user)));
            }
            return true;
        });

        return redirect()->away(rtrim(config('cors.allowed_origins.0'), '/').'/verify-email?result='.($verified ? 'verified' : 'invalid'));
    }

    private function credentials(string $email): array
    {
        $today = now('Asia/Amman');
        $cutoff = $today->copy()->subYearsNoOverflow(11);
        if ($today->month === 2 && $today->day === $today->daysInMonth) $cutoff->endOfMonth();

        return ['email' => strtolower($email), fn (Builder $query) => $query->where('status', 'active')
            ->whereIn('role', ['teacher', 'student'])->whereNotNull('password')
            ->where(fn (Builder $query) => $query->where('role', 'teacher')->orWhereNull('date_of_birth')
                ->orWhereDate('date_of_birth', '<=', $cutoff->toDateString()))];
    }

    private function supported(User $user): bool
    {
        return $user->status === 'active' && in_array($user->role, ['student', 'teacher'], true)
            && $user->hasIndependentCredentials() && !$user->isBelowIndependentAge();
    }
}
