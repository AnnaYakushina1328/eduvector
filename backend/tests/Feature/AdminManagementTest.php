<?php
namespace Tests\Feature;
use App\Models\{User, Course};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class AdminManagementTest extends TestCase {
    use RefreshDatabase;
    public function test_admin_manages_users_groups_and_enrollment(): void {
        $admin=User::factory()->create(['role'=>'admin']);
        $teacher=User::factory()->create(['role'=>'teacher']);
        $other=User::factory()->create(['role'=>'teacher']);
        $course=Course::create(['title'=>'Course','teacher_id'=>$teacher->id]);
        Sanctum::actingAs($admin);
        $group=$this->postJson('/api/admin/groups',['name'=>'IT-99'])->assertCreated()->json('id');
        $id=$this->postJson('/api/admin/users',['name'=>'New Student','email'=>'new@example.test','role'=>'student','group_id'=>$group,'password'=>'ExamplePass2026!'])->assertCreated()->assertJsonMissingPath('password')->json('id');
        $this->postJson("/api/admin/courses/{$course->id}/enroll-group",['group_id'=>$group])->assertOk()->assertJsonPath('added',1);
        $this->postJson("/api/admin/courses/{$course->id}/enroll-group",['group_id'=>$group])->assertOk()->assertJsonPath('added',0);
        $this->putJson("/api/admin/courses/{$course->id}/teacher",['teacher_id'=>$other->id])->assertNoContent();
        $this->assertDatabaseHas('courses',['id'=>$course->id,'teacher_id'=>$other->id]);
        $this->putJson("/api/admin/users/{$admin->id}/status",['blocked'=>true])->assertForbidden();
        $this->putJson("/api/admin/users/$id/status",['blocked'=>true])->assertOk();
        Sanctum::actingAs(User::findOrFail($id));
        $this->getJson('/api/dashboard')->assertForbidden();
        $this->postJson('/api/admin/groups',['name'=>'Denied'])->assertForbidden();
        Sanctum::actingAs($admin);
        $this->putJson("/api/admin/users/$id/status",['blocked'=>false])->assertOk();
        Sanctum::actingAs(User::findOrFail($id));
        $this->getJson('/api/dashboard')->assertOk();
        $this->postJson('/api/admin/groups',['name'=>'Denied'])->assertForbidden();
    }
}
