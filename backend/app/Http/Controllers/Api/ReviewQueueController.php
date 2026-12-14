<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};

class ReviewQueueController extends Controller {
    public function index(Request $r) {
        $v=$r->validate(['course'=>'nullable|integer','status'=>'nullable|in:pending,processing,graded,returned','group'=>'nullable|integer','student'=>'nullable|string|max:100']);
        $q=DB::table('practice_submissions as s')->join('practice_tasks as p','p.id','=','s.practice_task_id')->join('materials as m','m.id','=','p.material_id')->join('topics as t','t.id','=','m.topic_id')->join('modules as mo','mo.id','=','t.module_id')->join('courses as c','c.id','=','mo.course_id')->join('users as u','u.id','=','s.user_id')->leftJoin('groups as g','g.id','=','u.group_id')->where('c.teacher_id',$r->user()->id);
        $counts=(clone $q)->select('s.status',DB::raw('count(*) as total'))->groupBy('s.status')->pluck('total','s.status');
        $courses=(clone $q)->select('c.id','c.title')->distinct()->orderBy('c.title')->get();
        $groups=(clone $q)->whereNotNull('g.id')->select('g.id','g.name')->distinct()->orderBy('g.name')->get();
        if(!empty($v['course'])) $q->where('c.id',$v['course']);
        if(!empty($v['group'])) $q->where('g.id',$v['group']);
        if(!empty($v['status'])) $q->where('s.status',$v['status']);
        if(!empty($v['student'])) $q->where('u.name','like','%'.$v['student'].'%');
        $rows=$q->select('s.id','s.status','s.score','s.feedback','s.test_results','s.created_at','s.code','m.id as material_id','m.title as material','c.title as course','u.name as student','g.name as group_name','p.language')->orderByDesc('s.id')->paginate(15);
        return response()->json(compact('counts','courses','groups','rows'))->header('Cache-Control','private, no-store');
    }
    public function judge(Request $r) {
        if(app(\App\Services\PistonRunner::class)->enabled()) { try { $ready=app(\App\Services\PistonRunner::class)->ready(); return response()->json(['ready'=>$ready,'message'=>$ready?'Piston: Python, JavaScript и PHP доступны (локальный режим).':'Piston: не все языки зарегистрированы.']); } catch(\Throwable $e) { return response()->json(['ready'=>false,'message'=>'Piston недоступен.']); } }
        if(!config('judge.url')) return response()->json(['ready'=>false,'message'=>'JUDGE0_URL не задан. Работы направляются преподавателю.']);
        try {
            $client=Http::timeout(5)->connectTimeout(3)->acceptJson();
            if(config('judge.token')) $client=$client->withHeaders(['X-Auth-Token'=>config('judge.token')]);
            $languages=$client->get(rtrim(config('judge.url'),'/').'/languages')->throw()->json();
            $ids=array_column($languages,'id'); $missing=array_diff(array_values(config('judge.languages')), $ids);
            return response()->json(['ready'=>!$missing,'message'=>$missing?'Некоторые языки отсутствуют у исполнителя.':'API доступен, идентификаторы языков найдены. Проверьте запуск контрольной задачи.']);
        } catch(\Throwable $e) { return response()->json(['ready'=>false,'message'=>'Не удалось подключиться к исполнителю.']); }
    }
}
