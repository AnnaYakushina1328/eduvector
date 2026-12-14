<?php
namespace Tests\Feature;

use App\Models\{Material,User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SqlPracticeTest extends TestCase
{
    use RefreshDatabase;
    public function test_sql_grading_and_hidden_fixtures(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        config(['judge.piston_url'=>'http://piston.test/api/v2','judge.local_demo'=>true]);
        Http::fake(['http://piston.test/api/v2/execute'=>function ($request) {
            $input=json_decode($request['stdin'],true);
            $this->assertSame('python',$request['language']);
            $this->assertSame('SELECT x FROM numbers',$input['query']);
            $rows=$input['fixture']?[[7]]:[[1]];
            return Http::response(['run'=>['code'=>0,'stdout'=>json_encode(['kind'=>'passed','rows'=>$rows]),'stderr'=>'','wall_time'=>40]]);
        }]);
        $m=Material::where('type','practice')->firstOrFail(); $url='/api/materials/'.$m->id;
        $teacher=User::where('role','teacher')->firstOrFail(); $student=User::where('role','student')->firstOrFail();
        Sanctum::actingAs($teacher);
        $data=['language'=>'sql','starter'=>'','sql_setup'=>'CREATE TABLE numbers(x INTEGER); INSERT INTO numbers VALUES(1);','cases'=>[['input'=>'','expected'=>'[[1]]','hidden'=>false],['input'=>'UPDATE numbers SET x=7;','expected'=>'[[7]]','hidden'=>true]]];
        $invalid=$data; $invalid['cases'][0]['expected']='{}';
        $this->putJson($url.'/task',$invalid)->assertUnprocessable();
        $this->putJson($url.'/task',$data)->assertNoContent();
        $code=['code'=>'SELECT x FROM numbers'];
        $this->postJson($url.'/reference',$code)->assertOk()->assertJsonPath('score',100)->assertJsonPath('results.1.expected','[[7]]');
        Sanctum::actingAs($student);
        $this->getJson($url.'/workspace')->assertOk()->assertJsonCount(1,'task.cases');
        $id=$this->postJson($url.'/submissions',$code)->assertCreated()->assertJsonPath('score',100)->assertJsonMissingPath('test_results.1.input')->assertJsonMissingPath('test_results.1.stdout')->json('id');
        $this->postJson($url.'/submissions/'.$id.'/recheck')->assertForbidden();
        Sanctum::actingAs($teacher);
        $this->postJson($url.'/submissions/'.$id.'/recheck')->assertOk()->assertJsonPath('score',100);
    }
}
