<?php
namespace Tests\Feature;
use App\Models\{Material,User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class ReviewQueueTest extends TestCase {
    use RefreshDatabase;
    public function test_teacher_queue_is_private_and_filterable(): void {
        $this->seed(EduVectorDemoSeeder::class); config(['judge.url'=>null]);
        $teacher=User::where('role','teacher')->firstOrFail(); $student=User::where('role','student')->firstOrFail();
        $m=Material::where('type','practice')->firstOrFail();
        Sanctum::actingAs($student);
        $id=$this->postJson('/api/materials/'.$m->id.'/submissions',['code'=>'answer'])->assertCreated()->json('id');
        $this->getJson('/api/teaching/reviews')->assertForbidden();
        Sanctum::actingAs($teacher);
        $this->getJson('/api/teaching/reviews?status=pending')->assertOk()->assertJsonPath('rows.data.0.id',$id)->assertJsonPath('rows.data.0.code','answer');
        $this->getJson('/api/teaching/reviews?status=graded')->assertOk()->assertJsonCount(0,'rows.data');
        Sanctum::actingAs(User::factory()->create(['role'=>'teacher']));
        $this->getJson('/api/teaching/reviews')->assertOk()->assertJsonCount(0,'rows.data');
    }
    public function test_judge_diagnostics(): void {
        $this->seed(EduVectorDemoSeeder::class); Sanctum::actingAs(User::where('role','teacher')->firstOrFail());
        config(['judge.url'=>null]); $this->getJson('/api/teaching/judge-status')->assertOk()->assertJsonPath('ready',false);
        config(['judge.url'=>'http://judge.test']); Http::fake(['http://judge.test/languages'=>Http::response([['id'=>63],['id'=>71],['id'=>68]])]);
        $this->getJson('/api/teaching/judge-status')->assertOk()->assertJsonPath('ready',true);
    }
}
