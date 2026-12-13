<?php
namespace Tests\Feature;
use App\Models\{Material,User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Storage,DB,Http};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class WorkspaceTest extends TestCase {
    use RefreshDatabase;
    public function test_private_files_and_practice_review(): void {
        $this->seed(EduVectorDemoSeeder::class); Storage::fake('local'); config(['judge.url'=>null]);
        $teacher=User::where('role','teacher')->firstOrFail(); $student=User::where('role','student')->firstOrFail();
        $m=Material::where('type','practice')->firstOrFail(); $url='/api/materials/'.$m->id;
        Sanctum::actingAs($teacher);
        $this->post($url.'/attachments',['file'=>UploadedFile::fake()->createWithContent('example.js','console.log(5)')],['Accept'=>'application/json'])->assertCreated();
        $a=DB::table('material_attachments')->first();
        $this->putJson($url.'/task',['language'=>'javascript','starter'=>'','cases'=>[['input'=>'','expected'=>'5','hidden'=>true]]])->assertNoContent();
        Sanctum::actingAs($student); $this->getJson($url.'/workspace')->assertOk()->assertJsonCount(0,'task.cases');
        $this->getJson($url.'/attachments/'.$a->id.'/preview')->assertOk()->assertJsonPath('text','console.log(5)');
        $this->postJson($url.'/complete')->assertUnprocessable();
        $id=$this->postJson($url.'/submissions',['code'=>'console.log(5)'])->assertCreated()->assertJsonPath('status','pending')->json('id');
        $this->assertDatabaseMissing('material_progress',['material_id'=>$m->id,'user_id'=>$student->id]);
        Sanctum::actingAs($teacher); $this->putJson($url.'/submissions/'.$id,['score'=>100,'feedback'=>'OK'])->assertNoContent();
        $this->assertDatabaseHas('material_progress',['material_id'=>$m->id,'user_id'=>$student->id]);
        Sanctum::actingAs(User::factory()->create(['role'=>'student'])); $this->getJson($url.'/workspace')->assertForbidden(); $this->getJson($url.'/attachments/'.$a->id)->assertForbidden();
    }
    public function test_judge_adapter_uses_private_cases(): void {
        $this->seed(EduVectorDemoSeeder::class); config(['judge.url'=>'http://judge.test']); Http::fake(['http://judge.test/*'=>Http::response(['status'=>['id'=>3]])]);
        $m=Material::where('type','practice')->firstOrFail(); $url='/api/materials/'.$m->id;
        Sanctum::actingAs(User::where('role','teacher')->firstOrFail()); $this->putJson($url.'/task',['language'=>'javascript','starter'=>'','cases'=>[['input'=>'','expected'=>'5','hidden'=>true]]])->assertNoContent();
        Sanctum::actingAs(User::where('role','student')->firstOrFail()); $this->postJson($url.'/submissions',['code'=>'console.log(5)'])->assertCreated()->assertJsonPath('score',100); Http::assertSentCount(1);
    }
}
