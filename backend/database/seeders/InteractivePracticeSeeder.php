<?php
namespace Database\Seeders;

use App\Models\{Course, Module, Topic, Material, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InteractivePracticeSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) throw new \RuntimeException('Local demo only');
        $teacher = User::where('email','teacher@eduvector.test')->where('role','teacher')->firstOrFail();
        $student = User::where('email','student@eduvector.test')->where('role','student')->firstOrFail();
        $cases = [['input'=>'2 3','expected'=>'5','hidden'=>false],['input'=>'0 0','expected'=>'0','hidden'=>false],['input'=>'-5 3','expected'=>'-2','hidden'=>true],['input'=>'100 -1','expected'=>'99','hidden'=>true]];
        $setup = "CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, category TEXT, price INTEGER);\nINSERT INTO products VALUES (1,'Ноутбук','Электроника',65000),(2,'Мышь','Аксессуары',1500),(3,'Монитор','Электроника',24000),(4,'Клавиатура','Аксессуары',3500);";
        $tasks = [
            ['Python','Сумма чисел — Python','Считайте два целых числа из одной строки и выведите их сумму.',"a, b = map(int, input().split())\n# Ваш код",'python',$cases,null],
            ['JavaScript','Сумма чисел — JavaScript','Считайте два целых числа из stdin и выведите сумму.',"const [a,b] = require('fs').readFileSync(0,'utf8').trim().split(/\\s+/).map(Number);\n// Ваш код",'javascript',$cases,null],
            ['PHP','Сумма чисел — PHP','Считайте два целых числа из stdin и выведите сумму.', '<?php' . "\n" . '[$a,$b] = array_map(\'intval\', preg_split(\'/\\s+/\', trim(fgets(STDIN))));' . "\n// Ваш код",'php',$cases,null],
            ['SQL','Каталог товаров','Выведите name и price товаров категории Электроника по убыванию цены.',"-- Запрос к products\nSELECT * FROM products;",'sql',[],$setup],
            ['Веб-разработка','Интерактивный счётчик','Создайте кнопку, увеличивающую число на странице на единицу при каждом нажатии.',"<h1>Счётчик</h1>\n<p id=\"count\">0</p>\n<button>Нажать</button>",'html',[],null],
        ];
        DB::transaction(function () use ($teacher,$student,$tasks) {
            $course = Course::firstOrCreate(['teacher_id'=>$teacher->id,'title'=>'Практикум: программирование и данные'],['description'=>'Практические задания на пяти языках и учебных средах.']);
            $course->students()->syncWithoutDetaching([$student->id]);
            $module = Module::firstOrCreate(['course_id'=>$course->id,'title'=>'Интерактивные задания'],['position'=>1]);
            foreach ($tasks as $i=>[$topicName,$title,$content,$starter,$language,$cases,$setup]) {
                $topic = Topic::firstOrCreate(['module_id'=>$module->id,'title'=>$topicName],['position'=>$i+1]);
                $material = Material::firstOrCreate(['topic_id'=>$topic->id,'title'=>$title],['type'=>'practice','difficulty'=>2,'content'=>$content]);
                if ($material->type !== 'practice') continue;
                if (!DB::table('practice_tasks')->where('material_id',$material->id)->exists()) {
                    DB::table('practice_tasks')->insert(['material_id'=>$material->id,'language'=>$language,'starter'=>$starter,'cases'=>json_encode($cases,JSON_THROW_ON_ERROR),'sql_setup'=>$setup,'created_at'=>now(),'updated_at'=>now()]);
                }
            }
        });
    }
}
