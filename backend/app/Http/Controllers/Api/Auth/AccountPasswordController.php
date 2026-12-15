<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountPasswordController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($request->hasSession(), 419);
        abort_unless(in_array($actor->role, ['student', 'parent'], true)
            && $actor->hasIndependentCredentials() && !$actor->isManagedChild(), 403);
        abort_unless(config('session.driver') === 'database', 503);
        $fields = $request->validate([
            'current_password' => 'required|string|max:72',
            'password' => 'required|string|min:8|max:72|confirmed|different:current_password',
        ]);
        if (strlen($fields['password']) > 72 || str_contains($fields['password'], "\0")
            || strlen($fields['current_password']) > 72 || str_contains($fields['current_password'], "\0")) {
            throw ValidationException::withMessages(['password' => 'كلمة المرور غير صالحة.']);
        }

        $current = $request->session()->getId();
        DB::transaction(function () use ($actor, $fields, $current): void {
            $locked = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($locked->status === 'active' && $locked->hasIndependentCredentials(), 403);
            if (!Hash::check($fields['current_password'], $locked->password)) {
                throw ValidationException::withMessages(['current_password' => 'كلمة المرور الحالية غير صحيحة.']);
            }
            $locked->password = $fields['password'];
            $locked->setRememberToken(null);
            $locked->save();
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $actor->id)->where('id', '<>', $current)->delete();
            $actor->setRawAttributes($locked->getAttributes(), true);
        });
        $request->session()->regenerate(true);

        return response()->noContent();
    }
}
