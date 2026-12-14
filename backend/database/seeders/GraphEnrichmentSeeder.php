<?php
namespace Database\Seeders;
use App\Models\{Course, Module, Topic, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\{DB, Storage};
class GraphEnrichmentSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local','testing')) throw new \RuntimeException('Local demo only');
        $teacher=User::where('email','teacher@eduvector.test')->where('role','teacher')->firstOrFail();
        $student=User::where('email','student@eduvector.test')->where('role','student')->firstOrFail();
        $rows=json_decode(file_get_contents(__DIR__.'/data/graph_enrichment.json'),true,512,JSON_THROW_ON_ERROR);
        foreach ($rows as $i=>[$courseName,$moduleName,$topicName,$title,$theory,$practice,$question,$correct,$wrong1,$wrong2]) {
            DB::transaction(function () use ($teacher,$student,$i,$courseName,$moduleName,$topicName,$title,$theory,$practice,$question,$correct,$wrong1,$wrong2) {
                $course=Course::firstOrCreate(['teacher_id'=>$teacher->id,'title'=>$courseName],['description'=>'Учебный курс: '.$courseName]);
                $course->students()->syncWithoutDetaching([$student->id]);
                $module=Module::firstOrCreate(['course_id'=>$course->id,'title'=>$moduleName],['position'=>1]);
                $topic=Topic::firstOrCreate(['module_id'=>$module->id,'title'=>$topicName],['position'=>1+(int)$module->topics()->max('position')]);
                $lecture=$topic->materials()->firstOrCreate(['title'=>'Разбор: '.$title],['type'=>'theory','difficulty'=>1,'content'=>$theory]);
                $task=$topic->materials()->firstOrCreate(['title'=>'Тренировка: '.$title],['type'=>'practice','difficulty'=>2,'content'=>$practice]);
                $configs=[
                    'Циклы'=>['python',"n = int(input())\n# Вычислите сумму от 1 до n",[['input'=>'0','expected'=>'0','hidden'=>false],['input'=>'5','expected'=>'15','hidden'=>false],['input'=>'1','expected'=>'1','hidden'=>true],['input'=>'20','expected'=>'210','hidden'=>true]],null],
                    'SQL SELECT'=>['sql',"-- Выберите name и score\nSELECT * FROM students;",[['input'=>'','expected'=>'[["Мария",94],["Анна",85]]','hidden'=>false],['input'=>"INSERT INTO students VALUES (5,'Борис',85);",'expected'=>'[["Мария",94],["Анна",85],["Борис",85]]','hidden'=>true]],"CREATE TABLE students(id INTEGER PRIMARY KEY,name TEXT,score INTEGER); INSERT INTO students VALUES (1,'Анна',85),(2,'Иван',72),(3,'Мария',94),(4,'Олег',60);"],
                    'JavaScript и DOM'=>['html',"<p id=\"count\">0</p>\n<button>Нажать</button>",[],null],
                ];
                if ($task->type==='practice' && isset($configs[$topicName]) && !DB::table('practice_tasks')->where('material_id',$task->id)->exists()) {
                    [$language,$starter,$cases,$setup]=$configs[$topicName];
                    DB::table('practice_tasks')->insert(['material_id'=>$task->id,'language'=>$language,'starter'=>$starter,'cases'=>json_encode($cases,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'sql_setup'=>$setup,'created_at'=>now(),'updated_at'=>now()]);
                }
                $quiz=$topic->quizzes()->firstOrCreate(['title'=>'Самопроверка: '.$title]);
                if (!$quiz->attempts()->exists()) {
                    $q=$quiz->questions()->firstOrCreate(['text'=>$question],['position'=>1]);
                    if (!$q->options()->exists()) {
                        $answers=[[$correct,true],[$wrong1,false],[$wrong2,false]];
                        for($k=0;$k<$i%3;$k++) $answers[]=array_shift($answers);
                        foreach($answers as [$text,$isCorrect]) $q->options()->create(['text'=>$text,'is_correct'=>$isCorrect]);
                    }
                }
                $names=[sprintf('lesson-%02d.md',$i+1)];
                if ($topicName==='Массивы') $names[]='arrays.ipynb';
                if ($topicName==='SQL SELECT') array_push($names,'students.csv','students.sql');
                if ($topicName==='JavaScript и DOM') $names[]='counter.html';
                foreach($names as $name) {
                    if (DB::table('material_attachments')->where('material_id',$lecture->id)->where('name',$name)->exists()) continue;
                    $data=file_get_contents(__DIR__.'/data/graph_files/'.$name);
                    $path='learning/demo-graph-'.$lecture->id.'-'.$name;
                    if (!Storage::disk('local')->put($path,$data)) throw new \RuntimeException('Cannot write attachment');
                    DB::table('material_attachments')->insert(['material_id'=>$lecture->id,'name'=>$name,'path'=>$path,'extension'=>pathinfo($name,PATHINFO_EXTENSION),'size'=>strlen($data),'created_at'=>now(),'updated_at'=>now()]);
                }
            });
        }
        $this->command?->info(count($rows).' topic packs installed; existing content and grades preserved.');
    }
}
