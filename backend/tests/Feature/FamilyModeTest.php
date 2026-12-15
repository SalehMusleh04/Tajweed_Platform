<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ChildTransitionVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class FamilyModeTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/account';
    private const HEADERS = ['Origin' => 'http://localhost:5173'];

    public function test_managed_child_ownership_capacity_suspension_and_restoration(): void
    {
        $parent = $this->parent();
        $other = $this->parent();
        $this->actingAs($parent, 'web');
        $this->postJson(self::API.'/children', $this->fields(11))->assertUnprocessable()->assertJsonValidationErrors('date_of_birth');
        $this->postJson(self::API.'/children', [...$this->fields(), 'parent_id'=>$other->id])->assertUnprocessable();
        $first = $this->postJson(self::API.'/children', $this->fields())->assertCreated()->json('data.id');
        $child = User::findOrFail($first);
        $this->assertTrue($child->isManagedChild());
        $this->assertNull($child->email);
        $this->assertNull($child->password);
        $this->patchJson(self::API."/children/{$first}", $this->fields(7))->assertUnprocessable();
        $this->patchJson(self::API."/children/{$first}", [...$this->fields(), 'first_name'=>'ريم'])->assertOk();
        $this->actingAs($other, 'web')->getJson(self::API."/children/{$first}")->assertNotFound();
        foreach ([['verification_status' => 'pending'], ['email_verified_at' => null], ['status' => 'suspended']] as $change) {
            $blocked = $this->parent();
            $blocked->forceFill($change)->save();
            $this->actingAs($blocked, 'web')->postJson(self::API.'/children', $this->fields())->assertForbidden();
        }
        $this->actingAs($parent, 'web');
        for ($i=0; $i<3; $i++) $this->postJson(self::API.'/children', $this->fields())->assertCreated();
        $this->postJson(self::API.'/children', $this->fields())->assertConflict();
        $this->deleteJson(self::API."/children/{$first}", ['password'=>'password'])->assertNoContent();
        $this->assertSoftDeleted('users',['id'=>$first]);
        $extra = $this->postJson(self::API.'/children', $this->fields())->assertCreated()->json('data.id');
        $admin = User::factory()->create(['role'=>'admin','status'=>'active']);
        auth()->forgetGuards();
        $this->actingAs($admin,'web')->patchJson("/api/admin/children/{$first}/restore")->assertConflict();
        $this->deleteJson("/api/admin/users/{$parent->id}")->assertConflict();
        $this->deleteJson("/api/admin/users/{$extra}")->assertOk();
        $this->patchJson("/api/admin/children/{$first}/restore")->assertNoContent();
        $this->assertNotSoftDeleted('users',['id'=>$first]);
        DB::table('sessions')->insert([
            'id'=>'parent-device-suspension','user_id'=>$parent->id,'payload'=>'','last_activity'=>now()->timestamp,
        ]);
        $this->patchJson("/api/admin/users/{$parent->id}/status", ['status'=>'suspended'])->assertOk();
        $this->assertDatabaseMissing('sessions',['id'=>'parent-device-suspension']);
        $this->assertSame('active',$child->fresh()->status);
    }

    public function test_pin_rotation_restrictions_and_invalidated_child_context(): void
    {
        config(['sanctum.stateful'=>['localhost:5173']]);
        $parent = $this->parent();
        $child = $parent->children()->make($this->fields())->forceFill([
            'role'=>'student','status'=>'active','child_access_version'=>(string) Str::uuid(),
        ]);
        $child->save();
        $base = self::API.'/family-mode';
        $this->actingAs($parent,'web')->withSession(['fixture'=>true]);
        $this->postJson($base.'/children/'.$child->id, [], self::HEADERS)->assertConflict();
        $this->putJson($base.'/pin',['pin'=>'001234','password'=>'wrong'],self::HEADERS)->assertUnprocessable();
        $this->putJson($base.'/pin',['pin'=>'001234','password'=>'password'],self::HEADERS)->assertNoContent();
        $this->assertTrue(Hash::check('001234',$parent->fresh()->parent_pin));
        $this->assertArrayNotHasKey('parent_pin',$parent->fresh()->toArray());
        $start = session()->getId();
        $this->postJson($base.'/children/'.$child->id, [], self::HEADERS)->assertOk()->assertJsonPath('data.mode','child');
        $this->assertNotSame($start,session()->getId());
        $childSession = session()->getId();
        $this->getJson($base,self::HEADERS)->assertJsonPath('data.child.id',$child->id);
        foreach (['/api/user','/api/notifications',self::API.'/me',self::API.'/children',
            self::API.'/parent-verification/document','/api/admin/payments','/api/teacher/profile'] as $path) {
            $this->getJson($path,self::HEADERS)->assertForbidden();
        }
        $this->postJson(self::API.'/login',['email'=>$parent->email,'password'=>'password'],self::HEADERS)->assertForbidden();
        $this->putJson($base.'/pin',['pin'=>'123456','password'=>'password'],self::HEADERS)->assertForbidden();
        $this->getJson($base.'/lessons',self::HEADERS)->assertOk()->assertJsonCount(0,'data');
        for ($i=0;$i<5;$i++) $this->postJson($base.'/exit',['pin'=>'123456'],self::HEADERS)->assertUnprocessable();
        $this->postJson($base.'/exit',['pin'=>'001234'],self::HEADERS)->assertTooManyRequests();
        $this->travel(6)->minutes();
        $child->forceFill(['status'=>'suspended'])->save();
        $child->forceFill(['status'=>'active'])->save();
        $this->getJson($base,self::HEADERS)->assertJsonPath('data.child', null);
        $this->getJson($base.'/lessons',self::HEADERS)->assertForbidden();
        $this->postJson($base.'/exit',['pin'=>'001234'],self::HEADERS)->assertNoContent();
        $this->assertNotSame($childSession,session()->getId());
        $this->getJson(self::API.'/me',self::HEADERS)->assertJsonPath('data.id',$parent->id);
    }

    public function test_transition_requires_birthday_parent_authorization_and_email_confirmation(): void
    {
        Notification::fake();
        config(['sanctum.stateful'=>['localhost:5173']]);
        $parent = $this->parent();
        $this->actingAs($parent,'web');
        $child = $this->postJson(self::API.'/children', $this->fields(10))->assertCreated()->json('data.id');
        $path = self::API."/children/{$child}/transition";
        $data = ['email'=>'child-transition@example.test','parent_password'=>'password','approve_transition'=>'1'];
        $password = ['password'=>'ChildPassword123','password_confirmation'=>'ChildPassword123'];
        $this->postJson($path,$data)->assertConflict();
        $this->travel(1)->years();
        $this->postJson($path,[...$data,'parent_password'=>'wrong'])->assertForbidden();
        $this->postJson($path,[...$data,...$password])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson($path,$data)->assertNoContent();
        $record = User::findOrFail($child);
        $this->assertNull($record->email);
        $this->assertNull($record->password);
        $this->assertArrayNotHasKey('child_transition',$record->toArray());
        $teacher = User::factory()->create(['role'=>'teacher','status'=>'active']);
        $topic = DB::table('topics')->insertGetId(['name'=>'التجويد','level'=>'تأسيسي']);
        $lesson = DB::table('lessons')->insertGetId([
            'teacher_id'=>$teacher->id,'topic_id'=>$topic,'title'=>'المد','description'=>'تطبيق','price_credits'=>4,
        ]);
        $booking = DB::table('bookings')->insertGetId([
            'lesson_id'=>$lesson,'student_id'=>$child,'booked_by_id'=>$parent->id,
            'starts_at'=>'2026-12-01 12:00:00','ends_at'=>'2026-12-01 12:30:00','status'=>'completed','price_credits'=>4,
        ]);
        $link = null;
        Notification::assertSentOnDemand(ChildTransitionVerification::class, function ($sent) use (&$link): bool {
            $link = $sent->toMail(new \stdClass())->actionUrl;
            return true;
        });
        $this->get($link)->assertOk();
        $this->assertNull($record->fresh()->email);
        $this->post($link.'&tampered=1')->assertForbidden();
        $this->post($link,$password)->assertRedirect();
        $this->post($link,$password)->assertNotFound();
        $this->assertSame($child,$record->fresh()->id);
        $this->assertSame($parent->id,$record->fresh()->parent_id);
        $this->assertTrue($record->fresh()->hasVerifiedEmail());
        $this->assertTrue(Hash::check('ChildPassword123',$record->fresh()->password));
        $this->getJson(self::API."/children/{$child}")->assertNotFound();
        $this->assertDatabaseHas('bookings', ['id'=>$booking,'student_id'=>$child,'booked_by_id'=>$parent->id]);
        $this->postJson(self::API.'/login',['email'=>$data['email'],'password'=>$password['password']],self::HEADERS)
            ->assertOk()->assertJsonPath('data.id',$child);
    }

    private function fields(int $age = 8): array
    {
        return ['first_name'=>'ليان','last_name'=>'خالد','gender'=>'female',
            'date_of_birth'=>now('Asia/Amman')->subYearsNoOverflow($age)->toDateString()];
    }

    private function parent(): User
    {
        return User::factory()->create(['role'=>'parent','status'=>'active','verification_status'=>'approved']);
    }
}
