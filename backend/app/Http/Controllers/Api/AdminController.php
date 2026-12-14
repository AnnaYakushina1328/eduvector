<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{User, Group, Course};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function options() {
        return ['groups'=>Group::orderBy('name')->get(), 'courses'=>Course::select('id','title','teacher_id')->with('teacher:id,name')->withCount('students')->orderBy('title')->get()];
    }
    public function save(Request $r, ?User $user = null) {
        $data=$r->validate([
            'name'=>'required|string|max:255', 'email'=>['required','email','max:255',Rule::unique('users')->ignore($user?->id)],
            'role'=>[$user?'sometimes':'required',Rule::in(['student','teacher','admin'])],
            'group_id'=>'nullable|exists:groups,id', 'password'=>[$user?'nullable':'required','string','min:12','max:72'],
        ]);
        $new=$user===null; $user??=new User;
        $role=$new?$data['role']:$user->role;
        abort_if(!$new && isset($data['role']) && $data['role']!==$role,422,'Роль существующей записи не изменяется.');
        abort_if(!$new && $role==='admin' && $user->id!==$r->user()->id,403);
        DB::transaction(function () use ($user,$data,$role,$new) {
            $user->name=$data['name']; $user->email=$data['email']; $user->role=$role;
            $user->group_id=$role==='student'?($data['group_id']??null):null;
            if (!empty($data['password'])) { $user->password=Hash::make($data['password']); $user->remember_token=Str::random(60); }
            $user->save();
            if (!$new && !empty($data['password'])) $this->revoke($user);
        });
        return response()->json($user->load('group'),$new?201:200);
    }
    private function revoke(User $user): void {
        $user->tokens()->delete();
        if (config('session.driver')==='database') DB::connection(config('session.connection'))->table(config('session.table','sessions'))->where('user_id',$user->id)->delete();
    }
    public function status(Request $r, User $user) {
        abort_if($user->role==='admin',403,'Администраторов нельзя блокировать.');
        $data=$r->validate(['blocked'=>'required|boolean']);
        DB::transaction(function () use ($user,$data) {
            $user->blocked_at=$data['blocked']?now():null;
            $user->remember_token=Str::random(60); $user->save(); $this->revoke($user);
        });
        return response()->json($user->load('group'));
    }
    public function group(Request $r) {
        $data=$r->validate(['name'=>'required|string|max:255|unique:groups,name']);
        return response()->json(Group::create($data),201);
    }
    public function assign(Request $r, Course $course) {
        $data=$r->validate(['teacher_id'=>['required',Rule::exists('users','id')->where('role','teacher')->whereNull('blocked_at')]]);
        $course->update($data); return response()->noContent();
    }
    public function enrollBatch(Request $r) {
        $v=$r->validate(['group_ids'=>'required|array|min:1|max:100','group_ids.*'=>'required|integer|distinct|exists:groups,id','course_ids'=>'required|array|min:1|max:100','course_ids.*'=>'required|integer|distinct|exists:courses,id']);
        $ids=User::where('role','student')->whereIn('group_id',$v['group_ids'])->whereNull('blocked_at')->pluck('id')->all();
        return DB::transaction(function() use($ids,$v) {
            $added=0;
            foreach(Course::whereIn('id',$v['course_ids'])->orderBy('id')->lockForUpdate()->get() as $course) $added+=count($course->students()->syncWithoutDetaching($ids)['attached']);
            return ['added'=>$added,'students'=>count($ids),'courses'=>count($v['course_ids'])];
        });
    }
    public function enroll(Request $r, Course $course) {
        $data=$r->validate(['group_id'=>'required|exists:groups,id']);
        $ids=User::where('role','student')->where('group_id',$data['group_id'])->whereNull('blocked_at')->pluck('id');
        $result=$course->students()->syncWithoutDetaching($ids->all());
        return ['added'=>count($result['attached']), 'total'=>$course->students()->count()];
    }
}
