<?php
namespace Tests\Feature;
use App\Models\{Material,User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class LearningWorkflowTest extends TestCase {
    use RefreshDatabase;
    public function test_private_drafts_deadlines_returns_and_notifications(): void {
        $this->seed(EduVectorDemoSeeder::class);
        $teacher=User::where('role','teacher')->firstOrFail();$student=User::where('role','student')->firstOrFail();$m=Material::where('type','practice')->firstOrFail();$url='/api/materials/'.$m->id;
        Sanctum::actingAs($teacher);
        $this->putJson($url.'/task',['language'=>'text','starter'=>'','cases'=>[]])->assertNoContent();
        $this->putJson($url.'/deadline',['due_at'=>'2027-01-10T12:00:00Z'])->assertNoContent();
        Sanctum::actingAs($student);
        $this->putJson($url.'/draft',['code'=>'my draft'])->assertNoContent();
        $this->getJson($url.'/draft')->assertOk()->assertJsonPath('draft.code','my draft');
        $this->putJson($url.'/deadline',['due_at'=>null])->assertForbidden();
        $this->getJson('/api/calendar')->assertOk()->assertJsonCount(1);
        $id=$this->postJson($url.'/submissions',['code'=>'my work'])->assertCreated()->json('id');
        $this->postJson($url.'/submissions/'.$id.'/return',['feedback'=>'redo'])->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role'=>'student']));
        $this->getJson($url.'/draft')->assertForbidden();$this->getJson('/api/calendar')->assertOk()->assertJsonCount(0);$this->getJson('/api/notices')->assertJsonPath('unread',0);
        Sanctum::actingAs($teacher);
        $this->getJson('/api/notices')->assertJsonPath('unread',1);
        $this->postJson($url.'/submissions/'.$id.'/return',['feedback'=>'redo'])->assertNoContent();
        $this->putJson($url.'/submissions/'.$id,['score'=>90])->assertConflict();
        Sanctum::actingAs($student);
        $this->getJson('/api/notices')->assertJsonPath('unread',1);
        $this->getJson('/api/practice-results')->assertJsonPath('0.status','returned')->assertJsonPath('0.score',null);
        $this->postJson('/api/notices/read')->assertNoContent();$this->getJson('/api/notices')->assertJsonPath('unread',0);
        $second=$this->postJson($url.'/submissions',['code'=>'fixed'])->assertCreated()->json('id');
        Sanctum::actingAs($teacher);$this->putJson($url.'/submissions/'.$second,['score'=>95])->assertNoContent();
        Sanctum::actingAs($student);$this->getJson('/api/calendar')->assertJsonPath('0.completed',true);$this->getJson('/api/notices')->assertJsonPath('unread',1);
    }
    public function test_import_is_admin_only_and_does_not_replace_users(): void {
        $rows=['rows'=>[['name'=>'New Student','email'=>'csv@example.test','group'=>'CSV-1']]];
        Sanctum::actingAs(User::factory()->create(['role'=>'teacher']));$this->postJson('/api/admin/import-students',$rows)->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role'=>'admin']));$result=$this->postJson('/api/admin/import-students',$rows)->assertCreated();
        $u=User::where('email','csv@example.test')->firstOrFail();$this->assertSame('student',$u->role);$this->assertSame('CSV-1',$u->group->name);$this->assertTrue(Hash::check($result->json('created.0.password'),$u->password));$this->postJson('/api/admin/import-students',$rows)->assertUnprocessable();
    }
}
