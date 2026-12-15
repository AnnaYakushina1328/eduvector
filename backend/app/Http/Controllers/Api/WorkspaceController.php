<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\{PistonRunner, SqlPracticeRunner, HtmlPracticeRunner};
use App\Models\{Material, MaterialProgress};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage, Http};
use Illuminate\Support\Str;
class WorkspaceController extends Controller {
    private function access(Request $r, Material $m, bool $write=false): void {
        $u=$r->user(); $c=$m->topic->module->course;
        abort_unless(($u->role==='teacher' && $c->teacher_id==$u->id) || (!$write && ($u->role==='admin' || ($u->role==='student' && $u->courses()->where('courses.id',$c->id)->exists()))),403);
        if ($u->role==='student') app(\App\Services\StudySequence::class)->assertOpen($u,$m);
    }
    private function task(Material $m) { return DB::table('practice_tasks')->where('material_id',$m->id)->first(); }
    public function show(Request $r, Material $material) {
        $this->access($r,$material); $task=$this->task($material); $teacher=$r->user()->role==='teacher';
        if($r->user()->role==='student') DB::table('material_views')->upsert([['material_id'=>$material->id,'user_id'=>$r->user()->id,'viewed_at'=>now()]],['material_id','user_id'],['viewed_at']);
        $submissions=[];
        if($task) { $task->cases=json_decode($task->cases,true); $task->case_count=count($task->cases); if(!$teacher) $task->cases=array_values(array_filter($task->cases,fn($c)=>!$c['hidden']));
            $q=DB::table('practice_submissions')->join('users','users.id','=','practice_submissions.user_id')->where('practice_task_id',$task->id);
            if(!$teacher) $q->where('user_id',$r->user()->id);
            $submissions=$q->select('practice_submissions.*','users.name')->latest('practice_submissions.id')->limit(100)->get();
            if(!$teacher) foreach($submissions as $submission) $submission->test_results=json_encode(PistonRunner::publicResults(json_decode($submission->test_results??'[]',true)??[]),JSON_THROW_ON_ERROR); }
        return response()->json(['material'=>$material,'attachments'=>DB::table('material_attachments')->where('material_id',$material->id)->get(['id','name','extension','size']),'task'=>$task,'submissions'=>$submissions,'judge_enabled'=>(bool)config('judge.url') || app(PistonRunner::class)->enabled(), 'piston_enabled'=>app(PistonRunner::class)->enabled()])->header('Cache-Control','private, no-store');
    }
    public function upload(Request $r, Material $material) {
        $this->access($r,$material,true); $r->validate(['file'=>'required|file|max:20480']); $f=$r->file('file'); $ext=strtolower($f->getClientOriginalExtension());
        abort_unless(in_array($ext,['pdf','docx','pptx','xlsx','ipynb','js','py','php','sql','html','css','txt','md','json','csv','zip','png','jpg','jpeg','webp'],true),422,'Недопустимый формат.');
        $path=$f->storeAs('learning',Str::uuid().'.'.$ext,'local'); abort_unless($path,500);
        try { DB::table('material_attachments')->insert(['material_id'=>$material->id,'name'=>Str::limit(basename(str_replace('\\','/',$f->getClientOriginalName())),240,''),'path'=>$path,'extension'=>$ext,'size'=>$f->getSize(),'created_at'=>now(),'updated_at'=>now()]); } catch(\Throwable $e) { Storage::disk('local')->delete($path); throw $e; }
        return response()->json(['saved'=>true],201);
    }
    private function attachment(Material $m,int $id) { $a=DB::table('material_attachments')->where('material_id',$m->id)->where('id',$id)->first(); abort_unless($a,404); return $a; }
    public function download(Request $r, Material $material,int $id) { $this->access($r,$material); $a=$this->attachment($material,$id); return Storage::disk('local')->download($a->path,$a->name,['Content-Type'=>'application/octet-stream','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']); }
    public function preview(Request $r, Material $material,int $id) { $this->access($r,$material); $a=$this->attachment($material,$id); $types=['pdf'=>'application/pdf','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp'];
        if(isset($types[$a->extension])) { abort_if($a->size>20*1024*1024,422); $disk=Storage::disk('local'); abort_unless($disk->exists($a->path),404); $type=$types[$a->extension]; abort_unless((new \finfo(FILEINFO_MIME_TYPE))->file($disk->path($a->path))===$type,422,'Формат файла не соответствует расширению.'); return $disk->response($a->path,null,['Content-Type'=>$type,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store','Content-Security-Policy'=>"sandbox; default-src 'none'"],'inline'); }
        abort_if($a->size>2*1024*1024,422,'Файл слишком большой для просмотра.'); abort_unless(in_array($a->extension,['ipynb','js','py','php','sql','html','css','txt','md','json','csv']),422,'Доступно скачивание.'); $text=Storage::disk('local')->get($a->path); abort_unless(is_string($text)&&mb_check_encoding($text,'UTF-8'),422,'Нужен UTF-8.'); return response()->json(['text'=>$text]); }
    public function runNotebook(Request $r, Material $material,int $id) {
        $this->access($r,$material);
        abort_unless(in_array($r->user()->role,['student','teacher'],true),403);
        $a=$this->attachment($material,$id); abort_unless($a->extension==='ipynb',422,'Нужен файл IPYNB.');
        $v=$r->validate(['cells'=>'required|array|list|min:1|max:40','cells.*'=>'present|nullable|string|max:20000']);
        $payload=json_encode($v['cells'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        abort_if(strlen($payload)>60000,422,'Суммарный размер кода слишком большой.');
        $wrapper=<<<'PYTHON'
import ast, json, sys
cells = json.load(sys.stdin)
namespace = {'__name__': '__main__'}
for i, source in enumerate(cells, 1):
    print(f'--- Ячейка {i} ---', flush=True)
    tree = ast.parse(source or '', filename=f'cell_{i}', mode='exec')
    if tree.body and isinstance(tree.body[-1], ast.Expr):
        last = tree.body.pop()
        exec(compile(tree, f'cell_{i}', 'exec'), namespace)
        value = eval(compile(ast.Expression(last.value), f'cell_{i}', 'eval'), namespace)
        if value is not None:
            print(repr(value))
    else:
        exec(compile(tree, f'cell_{i}', 'exec'), namespace)
PYTHON;
        try { return response()->json(app(PistonRunner::class)->run('python',$wrapper,$payload))->header('Cache-Control','private, no-store'); }
        catch(\Throwable $e) { abort(503,'Исполнитель Python недоступен.'); }
    }
    public function remove(Request $r, Material $material,int $id) { $this->access($r,$material,true); $a=$this->attachment($material,$id); DB::table('material_attachments')->where('id',$id)->delete(); Storage::disk('local')->delete($a->path); return response()->noContent(); }
    public function configure(Request $r, Material $material) {
        $this->access($r,$material,true); abort_unless($material->type==='practice',422);
        $v=$r->validate(['language'=>'required|in:javascript,python,php,sql,html,text','starter'=>'nullable|string|max:50000','sql_setup'=>'nullable|string|max:60000','cases'=>'present|array|max:10','cases.*.input'=>'present|nullable|string|max:4000','cases.*.expected'=>'present|nullable|string|max:4000','cases.*.hidden'=>'required|boolean']);
        if ($v['language']==='sql') foreach ($v['cases'] as $case) abort_unless(SqlPracticeRunner::validExpected($case['expected']??null),422,'Ожидаемый результат SQL — JSON-массив строк, например [[1,\"Анна\"]].');
        if ($v['language']==='html') foreach($v['cases'] as $case) abort_unless(HtmlPracticeRunner::validSelector($case['input']??''),422,'HTML: укажите тег, #id, .class или тег.class / тег#id.');
        DB::transaction(function() use($material,$v) { Material::whereKey($material->id)->lockForUpdate()->firstOrFail(); $task=$this->task($material); abort_if($task && DB::table('practice_submissions')->where('practice_task_id',$task->id)->exists(),409,'Есть решения. Создайте новый материал.'); DB::table('practice_tasks')->updateOrInsert(['material_id'=>$material->id],['language'=>$v['language'],'starter'=>$v['starter']??'','sql_setup'=>$v['language']==='sql'?($v['sql_setup']??null):null,'cases'=>json_encode($v['cases'],JSON_THROW_ON_ERROR),'updated_at'=>now()]); });
        return response()->noContent();
    }
    public function submit(Request $r,Material $material) {
        $this->access($r,$material); abort_unless($r->user()->role==='student' && $material->type==='practice',403); $v=$r->validate(['code'=>'required|string|max:50000']);
        [$task,$id]=DB::transaction(function() use($material,$r,$v) { Material::whereKey($material->id)->lockForUpdate()->firstOrFail(); $task=$this->task($material); if(!$task) { DB::table('practice_tasks')->insert(['material_id'=>$material->id,'language'=>'text','starter'=>'','cases'=>'[]','created_at'=>now(),'updated_at'=>now()]); $task=$this->task($material); } $id=DB::table('practice_submissions')->insertGetId(['practice_task_id'=>$task->id,'user_id'=>$r->user()->id,'code'=>$v['code'],'status'=>'processing','created_at'=>now(),'updated_at'=>now()]); return [$task,$id]; });
        $cases=json_decode($task->cases,true); $language=config('judge.languages')[$task->language]??null; $details=[]; $score=null; $status='pending'; $feedback='Ожидает проверки преподавателем.';
        if($task->language==='html' && count($cases)) {
            try { $evaluation=app(HtmlPracticeRunner::class)->evaluate($v['code'],$cases); $score=$evaluation['score']; $status='graded'; $feedback=$evaluation['feedback']; $details=$evaluation['results']; } catch(\Throwable $e) { $feedback='Автопроверка недоступна. Решение передано преподавателю.'; }
        } elseif($task->language==='sql' && count($cases) && app(PistonRunner::class)->enabled()) {
            try { $evaluation=app(SqlPracticeRunner::class)->evaluate($v['code'],$task->sql_setup,$cases); $score=$evaluation['score']; $status='graded'; $feedback=$evaluation['feedback']; $details=$evaluation['results']; } catch(\Throwable $e) { $feedback='Автопроверка недоступна. Решение передано преподавателю.'; }
        } elseif(app(PistonRunner::class)->enabled() && $language && count($cases)) {
            try { $evaluation=app(PistonRunner::class)->evaluate($task->language,$v['code'],$cases); $score=$evaluation['score']; $status='graded'; $feedback=$evaluation['feedback']; $details=$evaluation['results']; } catch(\Throwable $e) { $feedback='Автопроверка недоступна. Решение передано преподавателю.'; }
        } elseif(config('judge.url') && $language && count($cases)) {
            try { $passed=0; foreach($cases as $c) { $client=Http::timeout(15)->connectTimeout(3)->acceptJson(); if(config('judge.token')) $client=$client->withHeaders(['X-Auth-Token'=>config('judge.token')]); $res=$client->post(rtrim(config('judge.url'),'/').'/submissions?base64_encoded=true&wait=true',['source_code'=>base64_encode($v['code']),'language_id'=>$language,'stdin'=>base64_encode($c['input']??''),'expected_output'=>base64_encode($c['expected']??''),'cpu_time_limit'=>2,'wall_time_limit'=>5,'memory_limit'=>128000,'max_file_size'=>128,'enable_network'=>false])->throw()->json(); $s=$res['status']['id']??0; if(!in_array($s,[3,4,5,6,7,8,9,10,11,12],true)) throw new \RuntimeException('Judge unavailable'); $passed+=(int)($s===3); } $score=(int)round(100*$passed/count($cases)); $status='graded'; $feedback="Пройдено тестов: $passed / ".count($cases); } catch(\Throwable $e) { $feedback='Автопроверка недоступна. Решение передано преподавателю.'; }
        }
        DB::transaction(function() use($id,$r,$score,$status,$feedback,$material,$details) { DB::table('practice_submissions')->where('id',$id)->update(['status'=>$status,'score'=>$score,'feedback'=>$feedback,'test_results'=>json_encode($details,JSON_THROW_ON_ERROR),'updated_at'=>now()]); if($score===100) $this->complete($material->id,$r->user()->id); LearningWorkflowController::notice($material->topic->module->course->teacher_id,$material->id,'Получена новая практическая работа'); if($status==='graded') LearningWorkflowController::notice($r->user()->id,$material->id,'Автопроверка завершена'); }); return response()->json(['id'=>$id,'score'=>$score,'status'=>$status,'feedback'=>$feedback,'test_results'=>PistonRunner::publicResults($details)],201);
    }
    public function run(Request $r, Material $material) {
        $this->access($r,$material); abort_unless(in_array($r->user()->role,['student','teacher'],true) && $material->type==='practice',403);
        $v=$r->validate(['code'=>'required|string|max:50000','stdin'=>'nullable|string|max:4000']); $task=$this->task($material);
        abort_unless($task && isset(PistonRunner::LANGUAGES[$task->language]),422,'Сначала сохраните язык задания.');
        try { return response()->json(app(PistonRunner::class)->run($task->language,$v['code'],$v['stdin']??'')); } catch(\Throwable $e) { abort(503,'Исполнитель недоступен.'); }
    }
    public function reference(Request $r, Material $material) {
        $this->access($r,$material,true); abort_unless($material->type==='practice',422);
        $v=$r->validate(['code'=>'required|string|max:50000']); $task=$this->task($material); abort_unless($task,422,'Сначала сохраните настройки.');
        $cases=json_decode($task->cases,true); abort_unless(count($cases),422,'Добавьте тесты.');
        try { return response()->json(($task->language==='html'?app(HtmlPracticeRunner::class)->evaluate($v['code'],$cases):($task->language==='sql'?app(SqlPracticeRunner::class)->evaluate($v['code'],$task->sql_setup,$cases):app(PistonRunner::class)->evaluate($task->language,$v['code'],$cases)))); } catch(\Throwable $e) { abort(503,'Исполнитель недоступен.'); }
    }
    public function recheck(Request $r, Material $material, int $id) {
        $this->access($r,$material,true);
        $task=$this->task($material); abort_unless($task,404);
        $runner=app(PistonRunner::class); $cases=json_decode($task->cases,true);
        abort_unless(($task->language==='html' || ($runner->enabled() && (isset(PistonRunner::LANGUAGES[$task->language]) || $task->language==='sql'))) && count($cases),422,'Для задания нет доступных автотестов.');
        $s=DB::table('practice_submissions')->where('practice_task_id',$task->id)->where('id',$id)->first();
        abort_unless($s,404); abort_if(in_array($s->status,['processing','returned'],true),409,'Проверка уже выполняется.');
        try { $result=$task->language==='html'?app(HtmlPracticeRunner::class)->evaluate($s->code,$cases):($task->language==='sql'?app(SqlPracticeRunner::class)->evaluate($s->code,$task->sql_setup,$cases):$runner->evaluate($task->language,$s->code,$cases)); } catch(\Throwable $e) { abort(503,'Автопроверка недоступна. Прежняя оценка сохранена.'); }
        DB::transaction(function() use($s,$result,$task,$material) {
            $current=DB::table('practice_submissions')->where('practice_task_id',$task->id)->where('id',$s->id)->lockForUpdate()->first();
            abort_unless($current,404);
            foreach(['updated_at','status','score','feedback','test_results'] as $field) abort_if($current->$field!==$s->$field,409,'Работа была изменена. Обновите список.');
            DB::table('practice_submissions')->where('id',$s->id)->update(['score'=>$result['score'],'feedback'=>$result['feedback'],'status'=>'graded','test_results'=>json_encode($result['results'],JSON_THROW_ON_ERROR),'updated_at'=>now()]);
            if($result['score']===100) $this->complete($material->id,$s->user_id); LearningWorkflowController::notice($s->user_id,$material->id,'Автопроверка повторена');
        });
        return response()->json($result)->header('Cache-Control','private, no-store');
    }
    private function complete(int $mid,int $uid): void { MaterialProgress::upsert([['material_id'=>$mid,'user_id'=>$uid,'completed_at'=>now()]],['material_id','user_id'],['completed_at']); }
    public function review(Request $r,Material $material,int $id) { $this->access($r,$material,true); $v=$r->validate(['score'=>'required|integer|min:0|max:100','feedback'=>'nullable|string|max:5000']); $task=$this->task($material); abort_unless($task,404); DB::transaction(function() use($task,$id,$v,$material) { $s=DB::table('practice_submissions')->where('practice_task_id',$task->id)->where('id',$id)->lockForUpdate()->first(); abort_unless($s,404); abort_if(in_array($s->status,['processing','returned'],true),409,'Проверка ещё выполняется.'); DB::table('practice_submissions')->where('id',$id)->update(['score'=>$v['score'],'feedback'=>$v['feedback']??'','status'=>'graded','updated_at'=>now()]); if($v['score']>=60) $this->complete($material->id,$s->user_id); LearningWorkflowController::notice($s->user_id,$material->id,'Преподаватель оценил работу'); }); return response()->noContent(); }
}
