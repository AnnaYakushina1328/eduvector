<?php
namespace Tests\Feature;
use App\Models\{Material,User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class PistonWorkspaceTest extends TestCase {
    use RefreshDatabase;
    public function test_piston_runs_and_hides_private_outputs(): void {
        $this->seed(EduVectorDemoSeeder::class);
        config(['judge.piston_url'=>'http://piston.test/api/v2','judge.local_demo'=>true]);
        Http::fake(['http://piston.test/api/v2/execute'=>Http::response(['run'=>['code'=>0,'stdout'=>"5\n",'stderr'=>'','wall_time'=>42]])]);
        $m=Material::where('type','practice')->firstOrFail(); $url='/api/materials/'.$m->id;
        Sanctum::actingAs(User::where('role','teacher')->firstOrFail());
        $this->putJson($url.'/task',['language'=>'javascript','starter'=>'','cases'=>[['input'=>'2 3','expected'=>'5','hidden'=>false],['input'=>'SECRET','expected'=>'6','hidden'=>true]]])->assertNoContent();
        $this->postJson($url.'/reference',['code'=>'console.log(5)'])->assertOk()->assertJsonPath('score',50)->assertJsonPath('results.1.input','SECRET')->assertJsonPath('results.1.expected','6');
        Sanctum::actingAs(User::where('role','student')->firstOrFail());
        $this->postJson($url.'/reference',['code'=>'console.log(5)'])->assertForbidden();
        $this->postJson($url.'/run',['code'=>'console.log(5)','stdin'=>'2 3'])->assertOk()->assertJsonPath('stdout',"5\n");
        $this->postJson($url.'/submissions',['code'=>'console.log(5)'])->assertCreated()->assertJsonPath('score',50)->assertJsonMissingPath('test_results.1.expected')->assertJsonMissingPath('test_results.1.stdout');
        $studentHistory=$this->getJson($url.'/workspace')->assertOk()->json('submissions.0.test_results');
        $hidden=json_decode($studentHistory,true)[1];
        $this->assertSame(['number','hidden','passed','status'],array_keys($hidden));
        Sanctum::actingAs(User::where('role','teacher')->firstOrFail());
        $history=$this->getJson($url.'/workspace')->assertOk()->json('submissions.0.test_results');
        $this->assertSame('SECRET',json_decode($history,true)[1]['input']);
        $id=$this->getJson($url.'/workspace')->json('submissions.0.id');
        $this->postJson($url.'/submissions/'.$id.'/recheck')->assertOk()->assertJsonPath('score',50);
        Sanctum::actingAs(User::where('role','student')->firstOrFail());
        $this->postJson($url.'/submissions/'.$id.'/recheck')->assertForbidden();
        Sanctum::actingAs(User::where('role','teacher')->firstOrFail());
        Http::assertSent(fn($r)=>$r['language']==='javascript' && $r['version']==='20.11.1');
    }
}
