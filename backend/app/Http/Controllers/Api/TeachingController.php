<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Course, Module, Topic, Material, Quiz, Question, User, QuizAttempt, MaterialProgress};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeachingController extends Controller
{
    private function scope(Request $r) {
        return Course::query()->where('teacher_id', $r->user()->id);
    }
    private function resources(): array {
        return [
            'courses' => [Course::class, null, null, ['title'=>'required|string|max:255','description'=>'nullable|string|max:20000']],
            'modules' => [Module::class, Course::class, 'course_id', ['title'=>'required|string|max:255','position'=>'required|integer|min:0|max:10000']],
            'topics' => [Topic::class, Module::class, 'module_id', ['title'=>'required|string|max:255','position'=>'required|integer|min:0|max:10000']],
            'materials' => [Material::class, Topic::class, 'topic_id', ['title'=>'required|string|max:255','type'=>'required|in:theory,practice','difficulty'=>'required|integer|min:1|max:5','content'=>'required|string|max:50000']],
            'quizzes' => [Quiz::class, Topic::class, 'topic_id', ['title'=>'required|string|max:255','question_limit'=>'sometimes|integer|min:0|max:100']],
        ];
    }
    private function course($model): Course {
        return match (true) {
            $model instanceof Course => $model,
            $model instanceof Module => $model->course,
            $model instanceof Topic => $model->module->course,
            $model instanceof Material, $model instanceof Quiz => $model->topic->module->course,
            $model instanceof Question => $model->quiz->topic->module->course,
        };
    }
    private function owned(Request $r, $model): void {
        abort_unless($this->course($model)->teacher_id == $r->user()->id, 403);
    }
    private function unlocked(Quiz $quiz): void {
        abort_if($quiz->attempts()->exists(), 409, 'Тест уже проходили. Создайте новый тест, чтобы сохранить историю оценок.');
    }
    public function copyQuestion(Request $r, Quiz $quiz) {
        $this->owned($r,$quiz);
        $v=$r->validate(['question_id'=>'required|integer']);
        $source=Question::with('options')->findOrFail($v['question_id']);
        $this->owned($r,$source);
        abort_if($source->quiz_id===$quiz->id,422,'Вопрос уже находится в этом тесте.');
        abort_unless($source->options->count()>=2 && $source->options->where('is_correct',true)->count()===1,422,'Некорректный вопрос.');
        return DB::transaction(function() use($quiz,$source) {
            $quiz->newQuery()->whereKey($quiz->id)->lockForUpdate()->firstOrFail();
            $this->unlocked($quiz);
            abort_if($quiz->questions()->where('text',$source->text)->exists(),422,'Вопрос с таким текстом уже есть.');
            $q=$quiz->questions()->create(['text'=>$source->text,'position'=>1+(int)$quiz->questions()->max('position')]);
            foreach($source->options as $o) $q->options()->create(['text'=>$o->text,'is_correct'=>$o->is_correct]);
            return response()->json($q,201);
        });
    }
    public function graph(Request $r) {
        $courses = $this->scope($r)->orderBy('title')->get(['id','title']);
        return response()->json(['courses'=>$courses] + app(\App\Services\ContentGraph::class)->forCourses($courses->pluck('id')));
    }
    public function index(Request $r) {
        $courses = $this->scope($r)->with(['modules.topics.materials','modules.topics.quizzes.questions.options','modules.topics.prerequisites:topics.id','students:users.id,name,email'])->get();
        foreach ($courses as $course) foreach ($course->modules as $module) foreach ($module->topics as $topic) foreach ($topic->quizzes as $quiz) {
            $quiz->setAttribute('locked', $quiz->attempts()->exists());
            foreach ($quiz->questions as $question) $question->options->each(fn ($o) => $o->makeVisible('is_correct'));
        }
        return response()->json(['courses'=>$courses,'students'=>User::where('role','student')->orderBy('name')->get(['id','name','email'])]);
    }
    public function save(Request $r, string $kind, ?int $id = null) {
        $spec = $this->resources()[$kind] ?? null; abort_unless($spec, 404);
        [$class,$parentClass,$fk,$rules] = $spec;
        $model = $id ? $class::findOrFail($id) : new $class;
        if ($id) $this->owned($r,$model);
        if (!$id && $fk) $rules[$fk]='required|integer';
        $data = $r->validate($rules);
        if (!$id) {
            if ($fk) $this->owned($r,$parentClass::findOrFail($data[$fk]));
            else $data['teacher_id']=$r->user()->id;
        }
        if ($id && $model instanceof Material && $model->type !== $data['type']) abort_if(DB::table('practice_tasks')->where('material_id',$id)->exists(),409,'У материала есть настройки практики.');
        if ($id && $model instanceof Quiz) {
            DB::transaction(function () use ($model,$data) {
                $model->newQuery()->whereKey($model->id)->lockForUpdate()->firstOrFail();
                $this->unlocked($model); $model->fill($data)->save();
            });
        } else $model->fill($data)->save();
        return response()->json($model, $id ? 200 : 201);
    }
    public function remove(Request $r, string $kind, int $id) {
        $spec=$this->resources()[$kind] ?? null; abort_unless($spec,404);
        $model=$spec[0]::findOrFail($id); $this->owned($r,$model);
        // Protect historical scores and completed materials, including descendants.
        if ($model instanceof Material) abort_if($model->progress()->exists() || DB::table('practice_tasks')->where('material_id',$id)->exists() || DB::table('material_attachments')->where('material_id',$id)->exists(),409,'Материал содержит вложения, настройки или результаты.');
        elseif ($model instanceof Quiz) {
            return DB::transaction(function () use ($model) {
                $model->newQuery()->whereKey($model->id)->lockForUpdate()->firstOrFail();
                $this->unlocked($model); $model->delete(); return response()->noContent();
            });
        }
        else {
            $topics=Topic::query();
            if ($model instanceof Topic) $topics->whereKey($id);
            elseif ($model instanceof Module) $topics->where('module_id',$id);
            else $topics->whereHas('module',fn($q)=>$q->where('course_id',$id));
            $ids=$topics->pluck('id');
            $materialIds=Material::whereIn('topic_id',$ids)->pluck('id');
            abort_if(DB::table('practice_tasks')->whereIn('material_id',$materialIds)->exists() || DB::table('material_attachments')->whereIn('material_id',$materialIds)->exists(),409,'Существуют вложения или практические задания.');
            abort_if(QuizAttempt::whereHas('quiz',fn($q)=>$q->whereIn('topic_id',$ids))->exists() || MaterialProgress::whereHas('material',fn($q)=>$q->whereIn('topic_id',$ids))->exists(),409,'Существуют результаты обучения. Удаление запрещено.');
        }
        $model->delete(); return response()->noContent();
    }
    public function question(Request $r, Quiz $quiz, ?Question $question = null) {
        $this->owned($r,$quiz);
        if ($question) abort_unless($question->quiz_id == $quiz->id,404);
        $data=$r->validate(['text'=>'required|string|max:5000','position'=>'required|integer|min:0|max:10000','options'=>'required|array|list|min:2|max:8','options.*'=>'required|string|max:2000|distinct','correct'=>'required|integer|min:0']);
        abort_if($data['correct'] >= count($data['options']),422,'Выберите правильный ответ.');
        return DB::transaction(function () use ($quiz,$question,$data) {
            $quiz->newQuery()->whereKey($quiz->id)->lockForUpdate()->firstOrFail(); $this->unlocked($quiz);
            $question ??= new Question(['quiz_id'=>$quiz->id]);
            $question->fill(['text'=>$data['text'],'position'=>$data['position']])->save();
            $question->options()->delete();
            foreach (array_values($data['options']) as $i=>$text) $question->options()->create(['text'=>$text,'is_correct'=>$i===(int)$data['correct']]);
            return response()->json(['id'=>$question->id]);
        });
    }
    public function removeQuestion(Request $r, Quiz $quiz, Question $question) {
        $this->owned($r,$quiz); abort_unless($question->quiz_id == $quiz->id,404);
        return DB::transaction(function () use ($quiz,$question) { $quiz->newQuery()->whereKey($quiz->id)->lockForUpdate()->firstOrFail(); $this->unlocked($quiz); $question->delete(); return response()->noContent(); });
    }
    public function enroll(Request $r, Course $course) {
        $this->owned($r,$course); $data=$r->validate(['student_id'=>'required|integer','enrolled'=>'required|boolean']);
        $student=User::where('role','student')->findOrFail($data['student_id']);
        if ($data['enrolled']) $course->students()->syncWithoutDetaching([$student->id]); else $course->students()->detach($student->id);
        return response()->noContent();
    }
    public function prerequisite(Request $r, Topic $topic) {
        $this->owned($r,$topic); $data=$r->validate(['prerequisite_id'=>'required|integer','linked'=>'required|boolean']);
        $parent=Topic::findOrFail($data['prerequisite_id']); $this->owned($r,$parent);
        if (!$data['linked']) { $topic->prerequisites()->detach($parent->id); return response()->noContent(); }
        $queue=[$parent->id]; $seen=[];
        while ($queue) { $id=array_pop($queue); abort_if($id==$topic->id,422,'Связь создаёт цикл.'); if(isset($seen[$id])) continue; $seen[$id]=true; foreach(Topic::findOrFail($id)->prerequisites()->pluck('topics.id') as $next) $queue[]=$next; }
        $topic->prerequisites()->syncWithoutDetaching([$parent->id]); return response()->noContent();
    }
}
