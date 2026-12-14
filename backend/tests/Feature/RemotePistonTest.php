<?php
namespace Tests\Feature;
use App\Services\PistonRunner;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemotePistonTest extends TestCase
{
    public function test_remote_runner_requires_private_url_and_password_and_authenticates(): void
    {
        $password=str_repeat('a',64);
        config(['app.env'=>'production','judge.local_demo'=>true,'judge.remote_enabled'=>false,'judge.piston_url'=>'http://localhost:2000/api/v2']);
        $runner=app(PistonRunner::class);
        $this->assertFalse($runner->enabled());
        config(['judge.remote_enabled'=>true,'judge.remote_password'=>$password]);
        $this->assertFalse($runner->enabled());
        config(['judge.piston_url'=>PistonRunner::REMOTE_URL,'judge.remote_password'=>'']);
        $this->assertFalse($runner->enabled());
        config(['judge.remote_password'=>$password]);
        $this->assertTrue($runner->enabled());
        $this->assertFalse($runner->localDemo());
        Http::fake([PistonRunner::REMOTE_URL.'/runtimes'=>Http::response([['language'=>'python','version'=>'3.12.0'],['language'=>'javascript','version'=>'20.11.1'],['language'=>'php','version'=>'8.2.3']]),PistonRunner::REMOTE_URL.'/execute'=>Http::response(['run'=>['code'=>0,'stdout'=>"5\n",'stderr'=>'']])]);
        $this->assertTrue($runner->ready());
        $this->assertSame("5\n",$runner->run('python','print(5)','')['stdout']);
        Http::assertSentCount(2);
        Http::assertSent(fn($r)=>$r->url()===PistonRunner::REMOTE_URL.'/runtimes' && $r->hasHeader('Authorization','Basic '.base64_encode('eduvector:'.$password)));
        Http::assertSent(fn($r)=>$r->url()===PistonRunner::REMOTE_URL.'/execute' && $r->hasHeader('Authorization','Basic '.base64_encode('eduvector:'.$password)) && $r['run_memory_limit']===268435456);
    }
}
