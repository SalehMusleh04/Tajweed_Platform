<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PublicAccountController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        abort_unless($request->hasSession(), 419);

        $data = $this->validateAccount($request, [
            'role' => ['required', Rule::in(['student', 'teacher', 'parent'])],
        ]);

        if ($this->requiresGuardian($data['date_of_birth'])) {
            $field = $data['role'] === 'student' ? 'guardian_required' : 'date_of_birth';
            throw ValidationException::withMessages([
                $field => $data['role'] === 'student'
                    ? 'الطالب بعمر 10 سنوات أو أقل يحتاج إلى حساب ينشئه ولي أمره.'
                    : 'إنشاء حساب شخصي متاح لمن تجاوز عمر 10 سنوات.',
            ]);
        }

        $user = $this->createUser($data, $data['role']);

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

        return response()->json(['data' => $this->identity($guard->user())]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->canSignIn($user), 403);

        $data = $this->identity($user);
        if ($user->role === 'teacher') {
            $profile = $user->teacherProfile;
            $data['qualification_status'] = $profile?->approval_status ?? 'draft';
            $data['rejection_reason'] = $profile?->rejection_reason;
            $data['qualifications'] = $profile?->qualifications;
        }

        return response()->json(['data' => $data]);
    }

    public function children(Request $request): JsonResponse
    {
        $parent = $request->user();
        abort_unless($parent->role === 'parent', 403);

        $children = $parent->children()->where('role', 'student')->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'status']);

        return response()->json(['data' => $children]);
    }

    public function storeChild(Request $request): JsonResponse
    {
        $parent = $request->user();
        abort_unless($parent->role === 'parent', 403);

        $data = $this->validateAccount($request, ['role' => ['prohibited']]);
        if (!$this->requiresGuardian($data['date_of_birth'])) {
            throw ValidationException::withMessages([
                'date_of_birth' => 'حساب الطفل من داخل حساب ولي الأمر مخصص لعمر 10 سنوات أو أقل.',
            ]);
        }

        $child = $this->createUser($data, 'student', $parent);

        return response()->json(['data' => $this->identity($child)], 201);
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
            abort_if(in_array($profile->approval_status, ['pending', 'approved'], true), 409);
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

    private function createUser(array $data, string $role, ?User $parent = null): User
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

        if ($parent) {
            $user->parent()->associate($parent);
        }

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'هذا البريد الإلكتروني مستخدم بالفعل.']);
        }

        return $user;
    }

    private function requiresGuardian(string $dateOfBirth): bool
    {
        $birthday = CarbonImmutable::parse($dateOfBirth, 'Asia/Amman')->addYearsNoOverflow(11);
        return $birthday->isAfter(CarbonImmutable::today('Asia/Amman'));
    }

    private function canSignIn(User $user): bool
    {
        if ($user->status !== 'active' || !in_array($user->role, ['student', 'teacher', 'parent', 'admin'], true)) {
            return false;
        }

        if ($user->role === 'student' && $this->requiresGuardian($user->date_of_birth->toDateString())) {
            return $user->parent()->where('role', 'parent')->where('status', 'active')->exists();
        }

        return true;
    }

    private function identity(User $user): array
    {
        return $user->only(['id', 'first_name', 'last_name', 'email', 'role', 'status', 'parent_id']);
    }
}
