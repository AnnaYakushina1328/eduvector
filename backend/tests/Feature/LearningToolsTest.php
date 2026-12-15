<?php
namespace Tests\Feature;
use App\Models\{Course, Group, Material, Quiz, User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Storage};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class LearningToolsTest extends TestCase {
    use RefreshDatabase;
    public function test_bank_and_random_selection_are_scoped(): void {
        $this->seed(EduVectorDemoSeeder::class);
        config(['app.key'=>'base64:'.base64_encode(str_repeat('x',32))]);
        $teacher=User::where('role','teacher')->firstOrFail(); $student=User::where('role','student')->firstOrFail();
        $source=Quiz::firstOrFail(); $target=Material::firstOrFail()->topic->quizzes()->create(['title'=>'Новый тест','question_limit'=>1]);
        Sanctum::actingAs($teacher);
        $this->postJson("/api/teaching/quizzes/$target->id/copy-question",['question_id'=>$source->questions()->firstOrFail()->id])->assertCreated();
        $this->postJson("/api/teaching/quizzes/$target->id/questions",['text'=>'Новый вопрос','position'=>2,'options'=>['A','B'],'correct'=>0])->assertOk();
        Sanctum::actingAs(User::factory()->create(['role'=>'teacher']));
        $this->postJson("/api/teaching/quizzes/$target->id/copy-question",['question_id'=>$source->questions()->firstOrFail()->id])->assertForbidden();
        Sanctum::actingAs($student);
        $data=$this->getJson("/api/quizzes/$target->id")->assertOk()->assertJsonCount(1,'questions')->assertJsonMissingPath('questions.0.options.0.is_correct')->json();
        $q=$target->questions()->findOrFail($data['questions'][0]['id']);
        $answer=['answers'=>[['question_id'=>$q->id,'option_id'=>$q->options()->where('is_correct',true)->firstOrFail()->id]]];
        $this->postJson("/api/quizzes/$target->id/submit",$answer)->assertUnprocessable();
        $this->postJson("/api/quizzes/$target->id/submit",$answer+['selection_token'=>'invalid'])->assertUnprocessable();
        $this->postJson("/api/quizzes/$target->id/submit",$answer+['selection_token'=>$data['selection_token']])->assertCreated()->assertJsonPath('grade',5);
    }
    public function test_demo_results_are_marked_and_repeatable(): void {
        $this->seed(EduVectorDemoSeeder::class);
        $course=Course::firstOrFail();
        foreach(['ivanov22','petrova22','sidorov22','smirnova22','kuznetsov22','volkova23','popov23','morozova23'] as $name) {
            $student=User::factory()->create(['email'=>$name.'@eduvector.test','role'=>'student']);
            $course->students()->attach($student->id);
        }
        $this->seed(\Database\Seeders\DemoLearningResultsSeeder::class);
        $count=DB::table('quiz_attempts')->count(); $this->assertGreaterThan(0,$count);
        $this->assertSame($count,DB::table('quiz_attempts')->where('is_demo',true)->count());
        $this->seed(\Database\Seeders\DemoLearningResultsSeeder::class);
        $this->assertDatabaseCount('quiz_attempts',$count);
        $original=User::where('email','student@eduvector.test')->firstOrFail();
        $this->assertFalse($original->attempts()->exists());
    }
    public function test_html_grading_and_hidden_checks(): void {
        $this->seed(EduVectorDemoSeeder::class); $m=Material::where('type','practice')->firstOrFail(); $url='/api/materials/'.$m->id;
        Sanctum::actingAs(User::where('role','teacher')->firstOrFail());
        $cases=[['input'=>'h1','expected'=>'Привет','hidden'=>false],['input'=>'button.action','expected'=>'','hidden'=>true]];
        $this->putJson($url.'/task',['language'=>'html','starter'=>'','cases'=>$cases])->assertNoContent();
        Sanctum::actingAs(User::where('role','student')->firstOrFail());
        $this->getJson($url.'/workspace')->assertJsonCount(1,'task.cases');
        $this->postJson($url.'/submissions',['code'=>'<h1>Привет</h1><button class="action">OK</button>'])->assertCreated()->assertJsonPath('score',100)->assertJsonMissingPath('test_results.1.input');
    }
    public function test_batch_enrollment_and_notebook_access(): void {
        $this->seed(EduVectorDemoSeeder::class); $course=Course::firstOrFail();$group=Group::create(['name'=>'demo']);$s=User::factory()->create(['role'=>'student','group_id'=>$group->id]);
        Sanctum::actingAs($s);$body=['course_ids'=>[$course->id],'group_ids'=>[$group->id]];
        $this->postJson('/api/admin/enroll-batch',$body)->assertForbidden();
        Sanctum::actingAs(User::where('role','admin')->firstOrFail());
        $this->postJson('/api/admin/enroll-batch',$body)->assertOk()->assertJsonPath('added',1);
        $this->postJson('/api/admin/enroll-batch',$body)->assertOk()->assertJsonPath('added',0);
        $this->postJson('/api/admin/import-students',['rows'=>[['name'=>'Imported Demo','email'=>'new-import@example.test','group'=>'demo']],'course_ids'=>[$course->id]])->assertCreated();
        $this->assertTrue(User::where('email','new-import@example.test')->firstOrFail()->courses()->where('courses.id',$course->id)->exists());
        $m=Material::firstOrFail();Storage::fake('local');Storage::disk('local')->put('learning/test.ipynb','{}');
        $id=DB::table('material_attachments')->insertGetId(['material_id'=>$m->id,'name'=>'test.ipynb','extension'=>'ipynb','path'=>'learning/test.ipynb','size'=>2,'created_at'=>now(),'updated_at'=>now()]);
        config(['judge.piston_url'=>'http://piston.test/api/v2','judge.local_demo'=>true]);
        Http::fake(['http://piston.test/api/v2/execute'=>fn()=>Http::response(['run'=>['code'=>0,'stdout'=>'5','stderr'=>'']])]);
        $url="/api/materials/$m->id/attachments/$id/run-notebook";
        Sanctum::actingAs(User::factory()->create(['role'=>'student']));$this->postJson($url,['cells'=>['2+3']])->assertForbidden();
        Sanctum::actingAs($s);$this->postJson($url,['cells'=>['2+3']])->assertOk()->assertJsonPath('stdout','5');
    }
}
