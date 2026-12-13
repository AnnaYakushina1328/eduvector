<?php

namespace Database\Seeders;

use App\Models\{Course, Group, Material, Module, Question, QuestionOption, Quiz, Topic, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EduVectorDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new \RuntimeException('Demo data is only allowed in local or testing environments.');
        }
        DB::transaction(function () {
            $group = Group::firstOrCreate(['name' => 'ИТ-21']);
            foreach (['student' => 'Студент', 'teacher' => 'Преподаватель', 'admin' => 'Администратор'] as $role => $name) {
                $users[$role] = User::firstOrCreate(['email' => $role.'@eduvector.test'], ['name' => $name, 'password' => 'DemoEdu2026!']);
                $users[$role]->forceFill(['role' => $role, 'group_id' => $role === 'student' ? $group->id : null])->save();
            }
            $course = Course::firstOrCreate(['teacher_id' => $users['teacher']->id, 'title' => 'Основы программирования'], ['description' => 'Введение в JavaScript']);
            $course->students()->syncWithoutDetaching([$users['student']->id]);
            $module = Module::firstOrCreate(['course_id' => $course->id, 'title' => 'Базовые конструкции']);
            $variables = Topic::firstOrCreate(['module_id' => $module->id, 'title' => 'Переменные'], ['position' => 1]);
            $conditions = Topic::firstOrCreate(['module_id' => $module->id, 'title' => 'Условия'], ['position' => 2]);
            $loops = Topic::firstOrCreate(['module_id' => $module->id, 'title' => 'Циклы'], ['position' => 3]);
            $conditions->prerequisites()->syncWithoutDetaching([$variables->id]);
            $loops->prerequisites()->syncWithoutDetaching([$conditions->id]);
            foreach ([[$variables, 'let и const', 'let позволяет менять значение переменной, const запрещает повторное присваивание.'], [$conditions, 'Условие if', 'if выполняет блок кода, если условие истинно.'], [$loops, 'Цикл for', 'Цикл for повторяет блок кода. Например: for (let i = 0; i < 3; i++) { console.log(i); }']] as [$topic, $title, $content]) {
                Material::firstOrCreate(['topic_id' => $topic->id, 'title' => $title], ['type' => 'theory', 'difficulty' => 1, 'content' => $content]);
            }
            foreach ([[$variables, 'Практика: переменные', 'Объявите переменную через let, измените её значение и выведите результат.'], [$conditions, 'Практика: условия', 'Напишите условие, которое проверяет, больше ли число нуля.'], [$loops, 'Практика: циклы', 'Выведите числа от 1 до 5 с помощью for.']] as [$topic, $title, $content]) {
                Material::firstOrCreate(['topic_id' => $topic->id, 'title' => $title], ['type' => 'practice', 'difficulty' => 2, 'content' => $content]);
            }
            $quiz = Quiz::firstOrCreate(['topic_id' => $loops->id, 'title' => 'Проверка знаний: циклы']);
            $question = Question::firstOrCreate(['quiz_id' => $quiz->id, 'text' => 'Сколько раз выполнится for (let i = 0; i < 3; i++)?']);
            foreach (['2' => false, '3' => true, '4' => false] as $answer => $correct) {
                QuestionOption::firstOrCreate(['question_id' => $question->id, 'text' => (string) $answer], ['is_correct' => $correct]);
            }
        });
    }
}
