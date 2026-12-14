<?php
namespace Tests\Feature;
use App\Models\{Material,User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class PracticeJournalTest extends TestCase {
    use RefreshDatabase;
    public function test_sql_setup_and_practice_journal_are_scoped(): void {
        $this->seed(EduVectorDemoSeeder::class);
        $teacher=User::where('role','teacher')->firstOrFail(); $student=User::where('role','student')->firstOrFail();
        $m=Material::where('type','practice')->firstOrFail(); $url='/api/materials/'.$m->id;
        $setup='CREATE TABLE products (id INTEGER); INSERT INTO products VALUES (1);';
        Sanctum::actingAs($teacher);
        $this->putJson($url.'/task',['language'=>'sql','starter'=>'SELECT * FROM products;','cases'=>[],'sql_setup'=>$setup])->assertNoContent();
        Sanctum::actingAs($student);
        $this->getJson($url.'/workspace')->assertOk()->assertJsonPath('task.sql_setup',$setup);
        $id=$this->postJson($url.'/submissions',['code'=>'SELECT * FROM products;'])->assertCreated()->json('id');
        $this->getJson('/api/practice-results')->assertOk()->assertJsonPath('0.status','pending')->assertJsonPath('0.score',null);
        Sanctum::actingAs($teacher);
        $this->putJson($url.'/submissions/'.$id,['score'=>85,'feedback'=>'OK'])->assertNoContent();
        $this->getJson('/api/practice-results')->assertOk()->assertJsonPath('0.score',85);
        $this->putJson($url.'/task',['language'=>'sql','starter'=>'','cases'=>[],'sql_setup'=>'SELECT 1;'])->assertConflict();
        Sanctum::actingAs($student);
        $this->getJson('/api/practice-results')->assertOk()->assertJsonPath('0.score',85);
        Sanctum::actingAs(User::factory()->create(['role'=>'student']));
        $this->getJson('/api/practice-results')->assertOk()->assertJsonCount(0);
        Sanctum::actingAs(User::factory()->create(['role'=>'teacher']));
        $this->getJson('/api/practice-results')->assertOk()->assertJsonCount(0);
    }
}
