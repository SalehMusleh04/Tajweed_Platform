<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Models\User;
use App\Notifications\VerifyPublicEmail;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PublicAccountController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        abort_unless($request->hasSession(), 419);

        if ($request->input('role') === 'student') {
            $birth = $request->validate(['date_of_birth' => ['required', 'date_format:Y-m-d',
                'before_or_equal:'.CarbonImmutable::today('Asia/Amman')->toDateString()]]);
            if ($this->youngerThan($birth['date_of_birth'], 11)) {
                throw ValidationException::withMessages([
                    'guardian_required' => 'الطالب بعمر 10 سنوات أو أقل يحتاج إلى حساب ينشئه ولي أمره.',
                ]);
            }
        }

        $data = $this->validateAccount($request, ['role' => ['required', Rule::in(['student', 'teacher', 'parent'])]]);
        $minimum = $data['role'] === 'parent' ? 24 : 11;
        if ($this->youngerThan($data['date_of_birth'], $minimum)) {
            throw ValidationException::withMessages([
                'date_of_birth' => $data['role'] === 'parent' ? 'الحد الأدنى لعمر ولي الأمر 24 سنة.'
                    : 'إنشاء حساب شخصي متاح لمن تجاوز عمر 10 سنوات.',
            ]);
        }

        $user = $this->createUser($data, $data['role']);
        $locale = $request->input('locale') === 'ar' ? 'ar' : 'en';
        DB::afterCommit(function () use ($user, $locale): void {
            try {
                if ($user->role === 'parent') $user->sendEmailVerificationNotification();
                else $user->notify((new VerifyPublicEmail())->locale($locale));
            } catch (Throwable) {
                // The account can request another link after registration.
            }
        });

        return response()->json(['data' => $this->identity($user)], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        abort_unless($request->hasSession(), 419);

        $credentials = $request->validated();
        $email = $credentials['email'];
        $normalizedEmail = strtolower($email);
        if ($email !== $normalizedEmail && !User::where('email', $email)->exists()) {
            $credentials['email'] = $normalizedEmail;
        }
        $denied = false;
        $guard = Auth::guard('web');

        $success = $guard->attemptWhen($credentials, function (User $user) use (&$denied): bool {
            $denied = !$this->canSignIn($user);
            return !$denied;
        });

        if (!$success) {
            return response()->json([
                'message' => $denied ? 'Access denied' : 'Invalid email or password',
            ], $denied ? 403 : 401);
        }

        $request->session()->regenerate();
        if (in_array($guard->user()->role, ['parent', 'student'], true)) {
            $request->session()->put('password_hash_web', $guard->hashPasswordForCookie($guard->user()->getAuthPassword()));
        }

        return response()->json(['data' => $this->identity($guard->user())]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->canSignIn($user), 403);

        $data = $this->identity($user);
        $data['email_verified'] = $user->hasVerifiedEmail();
        $data['can_book'] = $user->role === 'student' && $user->hasIndependentCredentials() && !$user->isMinorStudent();
        if ($user->role === 'student') $data['avatar_url'] = $user->studentAvatarUrl();
        if ($user->role === 'teacher') {
            $profile = $user->teacherProfile;
            $data['qualification_status'] = $profile?->approval_status ?? 'draft';
            $data['rejection_reason'] = $profile?->rejection_reason;
            $data['qualifications'] = $profile?->qualifications;
        }

        return response()->json(['data' => $data]);
    }

    public function submitQualifications(Request $request): JsonResponse
    {
        $teacher = $request->user();
        abort_unless($teacher->role === 'teacher', 403);

        $data = $request->validate([
            'qualifications' => ['required', 'string', 'max:5000'],
        ], [
            'qualifications.required' => 'أدخل مؤهلاتك قبل إرسال الطلب.',
            'qualifications.max' => 'اكتب المؤهلات في 5000 حرف أو أقل.',
        ]);

        DB::transaction(function () use ($teacher, $data): void {
            // Serialize first submissions too, when no teacher profile exists yet.
            User::query()->whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            $profile = $teacher->teacherProfile()->lockForUpdate()->firstOrNew();
            abort_if(in_array($profile->approval_status, ['pending', 'approved', 'rejected'], true), 409);
            $profile->qualifications = $data['qualifications'];
            $profile->approval_status = 'pending';
            $profile->rejection_reason = null;
            $profile->approved_at = null;
            $teacher->teacherProfile()->save($profile);
        });

        return response()->json(['data' => ['qualification_status' => 'pending']]);
    }

    private function validateAccount(Request $request, array $additionalRules): array
    {
        $request->merge(['email' => is_string($request->input('email'))
            ? strtolower($request->input('email'))
            : $request->input('email')]);

        return $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'date_of_birth' => ['required', 'date_format:Y-m-d',
                'before_or_equal:'.CarbonImmutable::today('Asia/Amman')->toDateString()],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'password' => ['bail', 'required', 'string', 'min:8', 'max:72', 'confirmed',
                static function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('اختر كلمة مرور أقصر وبدون أحرف تحكّم غير صالحة.');
                    }
                }],
            'parent_id' => ['prohibited'],
            'status' => ['prohibited'],
            'verification_status' => ['missing'],
            'verified_by' => ['missing'],
            'verified_at' => ['missing'],
            'email_verified_at' => ['missing'],
            'guardian_declared_at' => ['missing'],
            'rejection_reason' => ['missing'],
            'parent_pin' => ['missing'],
            'parent_identity_document_path' => ['missing'],
            ...$additionalRules,
        ], [
            'required' => 'هذا الحقل مطلوب.',
            'string' => 'أدخل قيمة نصية صحيحة.',
            'max' => 'القيمة أطول من الحد المسموح.',
            'in' => 'اختر قيمة من الخيارات المتاحة.',
            'email.email' => 'أدخل بريدًا إلكترونيًا صحيحًا.',
            'email.unique' => 'هذا البريد الإلكتروني مستخدم بالفعل.',
            'date_of_birth.date_format' => 'أدخل تاريخ ميلاد صحيحًا.',
            'date_of_birth.before_or_equal' => 'تاريخ الميلاد لا يمكن أن يكون في المستقبل.',
            'password.min' => 'اختر كلمة مرور من 8 أحرف على الأقل.',
            'password.confirmed' => 'كلمة المرور وتأكيدها غير متطابقين.',
            'prohibited' => 'لا يمكن تحديد هذا الحقل من النموذج.',
        ]);
    }

    private function createUser(array $data, string $role): User
    {
        $user = new User([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'date_of_birth' => $data['date_of_birth'],
            'gender' => $data['gender'],
            'password' => $data['password'],
        ]);
        $user->role = $role;
        $user->status = 'active';

        if ($role === 'parent') {
            $user->verification_status = 'not_submitted';
        }

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'هذا البريد الإلكتروني مستخدم بالفعل.']);
        }

        return $user;
    }

    private function youngerThan(string $dateOfBirth, int $age): bool
    {
        $birthday = CarbonImmutable::parse($dateOfBirth, 'Asia/Amman')->addYearsNoOverflow($age);
        return $birthday->isAfter(CarbonImmutable::today('Asia/Amman'));
    }

    private function canSignIn(User $user): bool
    {
        if ($user->status !== 'active' || !in_array($user->role, ['student', 'teacher', 'parent', 'admin'], true)) {
            return false;
        }

        if (!$user->hasIndependentCredentials()) {
            return false;
        }

        return !$user->isBelowIndependentAge();
    }

    private function identity(User $user): array
    {
        return $user->only(['id', 'first_name', 'last_name', 'email', 'role', 'status', 'parent_id']);
    }
}
