<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ManagedChildren;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManagedChildController extends Controller
{
    public function __construct(private ManagedChildren $children) {}

    public function index(Request $request)
    {
        $parent = $this->parent($request);
        $profiles = $parent->children()->where('role', 'student')->whereNull('email')->whereNull('password')
            ->whereNull('child_independent_at')->orderByDesc('id')->get();
        return response()->json(['data' => $profiles->map(self::details(...))]);
    }

    public function show(Request $request, int $child)
    {
        return response()->json(['data' => self::details($this->children->owned($this->parent($request), $child))]);
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $child)
    {
        return $this->save($request, $child);
    }

    private function save(Request $request, ?int $id = null)
    {
        $parent = $this->parent($request);
        $fields = $request->validate([
            'first_name' => 'required|string|max:100', 'last_name' => 'required|string|max:100',
            'date_of_birth' => 'required|date_format:Y-m-d|before_or_equal:'.now('Asia/Amman')->toDateString(),
            'gender' => 'required|in:male,female', 'photo' => 'sometimes|required|image|mimes:jpeg,png|max:2048',
            ...array_fill_keys(['id', 'role', 'parent_id', 'status', 'verification_status', 'email', 'password',
                'phone', 'profile_image', 'child_transition', 'child_independent_at', 'child_access_version'], 'missing'),
        ]);
        $newPath = null;
        try {
            [$child, $previous] = DB::transaction(function () use ($parent, $fields, $id, &$newPath): array {
                $owner = $this->children->lockedParent($parent->id);
                $child = $id ? $this->children->owned($owner, $id) : $owner->children()->make();
                $birthday = $fields['date_of_birth'];
                if ($id === null) {
                    $this->children->assertCapacity($owner);
                    if (!$this->children->youngerThanEleven($birthday)) {
                        throw ValidationException::withMessages(['date_of_birth' => 'العمر المطلوب 10 سنوات أو أقل.']);
                    }
                    $child->forceFill(['role' => 'student', 'status' => 'active', 'timezone' => $owner->timezone,
                        'email' => null, 'password' => null, 'child_access_version' => (string) Str::uuid()]);
                } elseif ($birthday !== $child->date_of_birth->toDateString()) {
                    throw ValidationException::withMessages(['date_of_birth' => 'تعديل تاريخ الميلاد يتطلب مراجعة الإدارة.']);
                }
                $child->fill(array_diff_key($fields, ['photo' => true]));
                $child->save();
                $previous = $child->profile_image;
                if (isset($fields['photo'])) {
                    $newPath = $fields['photo']->store('child-avatars/'.$child->id, 'local');
                    abort_unless($newPath, 503);
                    $child->forceFill(['profile_image' => $newPath])->save();
                }
                return [$child, $previous];
            });
        } catch (Throwable $failure) {
            if ($newPath) Storage::disk('local')->delete($newPath);
            throw $failure;
        }
        if ($newPath && self::avatarPath($child, $previous)) {
            Storage::disk('local')->delete($previous);
        }
        return response()->json(['data' => self::details($child)], $id ? 200 : 201);
    }

    public function destroy(Request $request, int $child)
    {
        $parent = $this->parent($request);
        $request->validate(['password' => 'required|current_password:web']);
        DB::transaction(function () use ($parent, $child): void {
            $owner = $this->children->lockedParent($parent->id);
            $this->children->delete($this->children->owned($owner, $child));
        });
        return response()->noContent();
    }

    public function restore(int $child)
    {
        $archived = User::onlyTrashed()->findOrFail($child);
        abort_unless($archived->isManagedChild(), 404);
        DB::transaction(function () use ($archived): void {
            $parent = $this->children->lockedParent($archived->parent_id);
            $record = $this->children->owned($parent, $archived->id, trashed: true);
            $this->children->assertCapacity($parent);
            $record->child_access_version = (string) Str::uuid();
            $record->restore();
        });
        return response()->noContent();
    }

    public function avatar(Request $request, ?int $child = null)
    {
        $record = $child ? $this->children->owned($this->parent($request), $child)
            : $request->attributes->get('effective_child');
        abort_unless(self::avatarPath($record, $record->profile_image), 404);
        return Storage::disk('local')->response($record->profile_image, headers: [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function parent(Request $request): User
    {
        $parent = $request->user();
        abort_unless($parent->canManageChildren(), 403);
        return $parent;
    }

    public static function details(User $child): array
    {
        return [...$child->only(['id','first_name','last_name','gender','status','date_of_birth']),
            'has_photo' => self::avatarPath($child, $child->profile_image),
            'transition_pending' => $child->child_transition !== null];
    }

    private static function avatarPath(User $child, ?string $path): bool
    {
        return $path !== null && preg_match("~\\Achild-avatars/{$child->id}/[a-zA-Z0-9]+\\.(jpe?g|png)\\z~D", $path) === 1;
    }
}
