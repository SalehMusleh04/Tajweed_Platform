<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\ChildTransitionVerification;
use App\Services\ManagedChildren;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChildTransitionController extends Controller
{
    public function __construct(private ManagedChildren $children) {}

    public function start(Request $request, int $child)
    {
        $parent = $request->user();
        abort_unless($parent->canManageChildren(), 403);
        $request->merge(['email' => is_string($request->email) ? strtolower($request->email) : $request->email]);
        $fields = $request->validate([
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'missing', 'password_confirmation' => 'missing',
            'parent_password' => 'required', 'approve_transition' => 'accepted',
        ]);
        $token = Str::random(64);
        $expires = now()->addHour();
        DB::transaction(function () use ($parent, $fields, $child, $token, $expires): void {
            $owner = $this->children->lockedParent($parent->id);
            abort_unless(is_string($fields['parent_password']) && Hash::check($fields['parent_password'], $owner->password), 403);
            $record = $this->children->owned($owner, $child);
            abort_unless($record->status === 'active' && !$this->children->youngerThanEleven($record->date_of_birth->toDateString()), 409);
            $record->child_transition = ['email' => $fields['email'],
                'token_hash' => hash('sha256', $token), 'expires' => $expires->timestamp];
            $record->save();
        });
        Notification::route('mail', $fields['email'])->notify(new ChildTransitionVerification(
            URL::temporarySignedRoute('family.transition.confirm', $expires, ['child' => $child, 'token' => $token])
        ));
        return response()->noContent();
    }

    public function confirm(Request $request, int $child, string $token)
    {
        // Requiring a form submission keeps mail link scanners from consuming the approval.
        if ($request->isMethod('GET')) {
            return response()->view('child-transition', ['action' => $request->fullUrl()])
                ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store');
        }
        $initial = User::findOrFail($child);
        abort_unless($initial->isManagedChild(), 404);
        $password = $request->validate([
            'password' => ['bail', 'required', 'string', 'min:8', 'confirmed', function ($attribute, $value, $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) $fail('كلمة المرور غير صالحة.');
            }],
        ])['password'];
        try {
            DB::transaction(function () use ($initial, $token, $password): void {
                $parent = $this->children->lockedParent($initial->parent_id);
                $record = $this->children->owned($parent, $initial->id);
                $pending = $record->child_transition;
                abort_unless($record->status === 'active' && $pending && $pending['expires'] >= now()->timestamp
                    && hash_equals($pending['token_hash'], hash('sha256', $token))
                    && !$this->children->youngerThanEleven($record->date_of_birth->toDateString()), 403);
                $record->forceFill(['email' => $pending['email'], 'password' => $password,
                    'email_verified_at' => now(), 'child_independent_at' => now(), 'child_transition' => null,
                    'child_access_version' => (string) Str::uuid()])->save();
                $this->children->revoke($record);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'البريد الإلكتروني مستخدم بالفعل.']);
        }
        return redirect()->away(rtrim(config('cors.allowed_origins.0'), '/').'/login');
    }
}
