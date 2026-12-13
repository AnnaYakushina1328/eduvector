<?php
namespace Database\Seeders;

use App\Models\{Course, Module, Topic, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ExpandedCurriculumSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local','testing')) throw new \RuntimeException('Demo only');
        $this->call(EduVectorDemoSeeder::class);
        $data=json_decode(file_get_contents(__DIR__.'/data/curriculum.json'),true,512,JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($data) {
            $teacher=User::where('email','teacher@eduvector.test')->firstOrFail();
            $student=User::where('email','student@eduvector.test')->firstOrFail();
            $topics=[];
            foreach ($data as $name=>$rows) {
                $course=Course::firstOrCreate(['teacher_id'=>$teacher->id,'title'=>$name],['description'=>'Учебный курс: '.$name]);
                $course->students()->syncWithoutDetaching([$student->id]);
                $module=Module::firstOrCreate(['course_id'=>$course->id,'title'=>$name==='Основы программирования'?'Базовые конструкции':'Основные понятия'],['position'=>1]);
                $previous=null;
                foreach ($rows as $i=>[$title,$theory,$practice,$questions]) {
                    $topic=Topic::firstOrCreate(['module_id'=>$module->id,'title'=>$title],['position'=>$i+1]);
                    $topics[$name][$title]=$topic;
                    if ($previous) $topic->prerequisites()->syncWithoutDetaching([$previous->id]);
                    $previous=$topic;
                    $topic->materials()->firstOrCreate(['title'=>'Конспект: '.$title],['type'=>'theory','difficulty'=>1,'content'=>$theory]);
                    $topic->materials()->firstOrCreate(['title'=>'Задание: '.$title],['type'=>'practice','difficulty'=>2,'content'=>$practice]);
                    $quiz=$topic->quizzes()->firstOrCreate(['title'=>'Тренировочный тест: '.$title]);
                    if ($quiz->attempts()->exists()) continue;
                    foreach ($questions as $j=>[$text,$correct,$wrong1,$wrong2]) {
                        $question=$quiz->questions()->firstOrCreate(['text'=>$text],['position'=>$j+1]);
                        // Deterministic rotation; no change to previously created options.
                        if (!$question->options()->exists()) {
                            $options=[[$correct,true],[$wrong1,false],[$wrong2,false]];
                            for($k=0;$k<($i+$j)%3;$k++) $options[]=array_shift($options);
                            foreach($options as [$answer,$isCorrect]) $question->options()->create(['text'=>$answer,'is_correct'=>$isCorrect]);
                        }
                    }
                }
            }
            foreach ([['Основы программирования','Условия','Математика','Логика'],['Базы данных','Реляционная модель','Математика','Множества'],['Веб-разработка','JavaScript и DOM','Основы программирования','Функции JavaScript'],['Алгоритмы и структуры данных','Сложность алгоритмов','Основы программирования','Циклы'],['Алгоритмы и структуры данных','Поиск','Основы программирования','Массивы'],['Разработка программного обеспечения','Проектирование API','Веб-разработка','REST API'],['Разработка программного обеспечения','Безопасность веб-приложений','Базы данных','SQL SELECT']] as [$a,$b,$c,$d]) $topics[$a][$b]->prerequisites()->syncWithoutDetaching([$topics[$c][$d]->id]);
        });
    }
}
