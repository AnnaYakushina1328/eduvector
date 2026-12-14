<?php
namespace Database\Seeders;
use App\Models\{User, Quiz};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class DemoLearningResultsSeeder extends Seeder {
    public function run(): void {
        if(!app()->environment('local','testing')) throw new \RuntimeException('Only local demo data');
        $names=['ivanov22','petrova22','sidorov22','smirnova22','kuznetsov22','volkova23','popov23','morozova23'];
        $emails=array_map(fn($n)=>$n.'@eduvector.test',$names);
        $students=User::where('role','student')->whereIn('email',$emails)->whereNull('blocked_at')->get();
        $count=0;
        foreach($students as $student) {
            $rank=array_search($student->email,$emails,true);
            $courseIds=$student->courses()->pluck('courses.id');
            $quizzes=Quiz::whereHas('topic.module',fn($q)=>$q->whereIn('course_id',$courseIds))->with('questions.options')->orderBy('id')->get();
            foreach($quizzes->groupBy('topic_id') as $topicId=>$pool) {
                if(crc32($student->email.':skip:'.$topicId)%7===0) continue;
                $quiz=$pool->sortByDesc(fn($q)=>$q->questions->count())->first();
                $questions=$quiz->questions->filter(fn($q)=>$q->options->where('is_correct',true)->count()===1 && $q->options->where('is_correct',false)->isNotEmpty())->values();
                if($questions->isEmpty()) continue;
                if($quiz->question_limit>0) $questions=$questions->take($quiz->question_limit);
                $target=[75,95,48,90,65,82,35,88][$rank];
                $target=max(0,min(100,$target+(int)(crc32($student->email.':'.$topicId)%41)-20));
                $correctCount=(int)round(count($questions)*$target/100);
                $rows=[];
                foreach($questions as $i=>$question) {
                    $correct=$i<$correctCount;
                    $option=$question->options->firstWhere('is_correct',$correct);
                    $rows[]=['question_id'=>$question->id,'question_option_id'=>$option->id,'is_correct'=>$correct];
                }
                $inserted=DB::transaction(function() use($pool,$quiz,$student,$rows,$correctCount) {
                    Quiz::whereKey($quiz->id)->lockForUpdate()->firstOrFail();
                    if(DB::table('quiz_attempts')->where('user_id',$student->id)->whereIn('quiz_id',$pool->pluck('id'))->exists()) return false;
                    $a=$quiz->attempts()->create(['user_id'=>$student->id,'correct_count'=>$correctCount,'question_count'=>count($rows),'score'=>round(100*$correctCount/count($rows),2),'submitted_at'=>now()->subDays(1),'is_demo'=>true]);
                    $a->answers()->createMany($rows); return true;
                });
                $count+=(int)$inserted;
            }
        }
        $this->command?->info("Synthetic demo attempts added: $count; existing attempts untouched. Demo accounts: ".$students->count());
    }
}
