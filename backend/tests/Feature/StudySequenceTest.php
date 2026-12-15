<?php
namespace Tests\Feature;

use App\Models\{Course, MaterialProgress, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudySequenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sequence_is_enforced_across_modules_without_losing_saved_results(): void
    {
        $teacher=User::factory()->create(['role'=>'teacher']);
        $student=User::factory()->create(['role'=>'student']);
        $other=User::factory()->create(['role'=>'student']);
        $course=Course::create(['title'=>'Учебный курс','teacher_id'=>$teacher->id]);
        $course->students()->attach([$student->id,$other->id]);
        // Insert later module first: order must be determined by position, not creation ID.
        $later=$course->modules()->create(['title'=>'Модуль 2','position'=>2])->topics()->create(['title'=>'Вторая тема','position'=>1]);
        $module=$course->modules()->create(['title'=>'Модуль 1','position'=>1]);
        $module->topics()->create(['title'=>'Пустая тема','position'=>0]);
        $first=$module->topics()->create(['title'=>'Первая тема','position'=>1]);
        $theory=$first->materials()->create(['title'=>'Теория','type'=>'theory','difficulty'=>1,'content'=>'Текст']);
        $practice=$first->materials()->create(['title'=>'Практика','type'=>'practice','difficulty'=>2,'content'=>'Решение']);
        $quiz=$first->quizzes()->create(['title'=>'Контроль']);
        $question=$quiz->questions()->create(['text'=>'2+2','position'=>1]);
        $correct=$question->options()->create(['text'=>'4','is_correct'=>true]);
        $wrong=$question->options()->create(['text'=>'3','is_correct'=>false]);
        $first->quizzes()->create(['title'=>'Черновой тест']);
        $next=$later->materials()->create(['title'=>'Следующая лекция','type'=>'theory','difficulty'=>1,'content'=>'Закрытое содержание']);
        $futurePractice=$later->materials()->create(['title'=>'Следующая практика','type'=>'practice','difficulty'=>1,'content'=>'Задание']);
        $futureQuiz=$later->quizzes()->create(['title'=>'Итоговый тест']);
        $q2=$futureQuiz->questions()->create(['text'=>'Вопрос','position'=>1]);
        $q2->options()->create(['text'=>'Ответ','is_correct'=>true]);
        $nav='/api/materials/'.$theory->id.'/navigation';
        $nextUrl='/api/materials/'.$next->id;
        $practiceUrl='/api/materials/'.$practice->id;
        $futureUrl='/api/materials/'.$futurePractice->id;
        $quizUrl='/api/quizzes/'.$quiz->id;
        $futureQuizUrl='/api/quizzes/'.$futureQuiz->id;
        MaterialProgress::create(['material_id'=>$theory->id,'user_id'=>$other->id,'completed_at'=>now()]);
        Sanctum::actingAs($student);
        $this->getJson($nav)->assertOk()->assertJsonPath('current.learning_status','not_started')->assertJsonPath('next',null);
        $catalog=$this->getJson('/api/courses/'.$course->id)->assertOk()->json();
        $this->assertTrue($catalog['modules'][1]['topics'][0]['locked']);
        $this->assertArrayNotHasKey('content',$catalog['modules'][1]['topics'][0]['materials'][0]);
        $this->getJson($nextUrl.'/workspace')->assertStatus(423);
        $this->postJson($nextUrl.'/complete')->assertStatus(423);
        $this->getJson($nextUrl.'/navigation')->assertStatus(423);
        $this->getJson($nextUrl.'/attachments/1')->assertStatus(423);
        $this->getJson($nextUrl.'/attachments/1/preview')->assertStatus(423);
        $this->postJson($nextUrl.'/attachments/1/run-notebook',['cells'=>['1']])->assertStatus(423);
        $this->getJson($futureUrl.'/draft')->assertStatus(423);
        $this->putJson($futureUrl.'/draft',['code'=>'answer'])->assertStatus(423);
        $this->postJson($futureUrl.'/run',['code'=>'answer'])->assertStatus(423);
        $this->postJson($futureUrl.'/submissions',['code'=>'answer'])->assertStatus(423);
        $this->getJson($futureQuizUrl)->assertStatus(423);
        $this->postJson($futureQuizUrl.'/submit',['answers'=>[]])->assertStatus(423);
        $this->getJson('/api/learning-route')->assertOk()->assertJsonPath('next.id',$theory->id);
        $this->postJson('/api/materials/'.$theory->id.'/complete')->assertOk();
        $this->getJson($nav)->assertOk()->assertJsonPath('next.id',$practice->id);
        $submission=$this->postJson($practiceUrl.'/submissions',['code'=>'answer'])->assertCreated()->assertJsonPath('status','pending')->json('id');
        $this->getJson($nextUrl.'/workspace')->assertStatus(423);
        Sanctum::actingAs($teacher);
        $this->getJson($nextUrl.'/workspace')->assertOk();
        $this->putJson($practiceUrl.'/submissions/'.$submission,['score'=>60,'feedback'=>'Зачтено'])->assertNoContent();
        Sanctum::actingAs($student);
        $this->getJson($practiceUrl.'/navigation')->assertOk()->assertJsonPath('next.kind','quiz')->assertJsonPath('next.id',$quiz->id);
        $this->postJson($quizUrl.'/submit',['answers'=>[['question_id'=>$question->id,'option_id'=>$wrong->id]]])->assertCreated()->assertJsonPath('grade',2);
        $this->getJson($nextUrl.'/workspace')->assertStatus(423);
        $this->postJson($quizUrl.'/submit',['answers'=>[['question_id'=>$question->id,'option_id'=>$correct->id]]])->assertCreated()->assertJsonPath('grade',5);
        $this->getJson($quizUrl.'/navigation')->assertOk()->assertJsonPath('next.id',$next->id)->assertJsonPath('progress.completed',3)->assertJsonPath('progress.total',6);
        $this->getJson($nextUrl.'/workspace')->assertOk();
        $this->getJson('/api/learning-route')->assertOk()->assertJsonPath('next.id',$next->id)->assertJsonPath('completed_topics',1);
        // A later failed retake does not revoke a previously passed test.
        $this->postJson($quizUrl.'/submit',['answers'=>[['question_id'=>$question->id,'option_id'=>$wrong->id]]])->assertCreated();
        $this->getJson($nextUrl.'/workspace')->assertOk();
        Sanctum::actingAs($other);
        $this->getJson($nextUrl.'/workspace')->assertStatus(423);
        Sanctum::actingAs(User::factory()->create(['role'=>'student']));
        $this->getJson($nextUrl.'/workspace')->assertForbidden();
    }

    public function test_mastery_does_not_replace_mandatory_completion(): void
    {
        $teacher=User::factory()->create(['role'=>'teacher']);
        $student=User::factory()->create(['role'=>'student']);
        $course=Course::create(['title'=>'Учебный курс','teacher_id'=>$teacher->id]);
        $course->students()->attach($student->id);
        $topic=$course->modules()->create(['title'=>'Модуль','position'=>1])->topics()->create(['title'=>'Тема','position'=>1]);
        $theory=$topic->materials()->create(['title'=>'Не прочитанная лекция','type'=>'theory','difficulty'=>1,'content'=>'Текст']);
        $quiz=$topic->quizzes()->create(['title'=>'Тест']);
        $q=$quiz->questions()->create(['text'=>'Вопрос','position'=>1]);
        $q->options()->create(['text'=>'Ответ','is_correct'=>true]);
        $quiz->attempts()->create(['user_id'=>$student->id,'score'=>100,'question_count'=>1,'correct_count'=>1,'submitted_at'=>now()]);
        Sanctum::actingAs($student);
        $this->getJson('/api/adaptive')->assertOk()->assertJsonPath('learning_progress.completed',1)->assertJsonPath('learning_progress.total',2)->assertJsonPath('topics.0.mastery',80);
        $this->getJson('/api/learning-route')->assertOk()->assertJsonPath('mastered',1)->assertJsonPath('completed_topics',0)->assertJsonPath('steps.0.required',true)->assertJsonPath('next.id',$theory->id);
        $this->postJson('/api/materials/'.$theory->id.'/complete')->assertOk();
        $this->getJson('/api/learning-route')->assertOk()->assertJsonPath('completed_topics',1)->assertJsonPath('next',null)->assertJsonCount(0,'steps');
    }
}
