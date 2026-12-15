<?php
namespace App\Services;

use App\Models\{Course, Material, Quiz, User};

/** Mandatory curriculum order, independent of recommendation scores. */
class StudySequence
{
    public function catalog(Course $course, int $uid): array
    {
        app(CourseProgress::class)->load($course, $uid);
        $topics = [];
        $actions = [];
        foreach ($course->modules as $module) foreach ($module->topics as $topic) {
            $items = [];
            foreach (['theory','practice','quiz'] as $type) {
                $models = $type === 'quiz' ? $topic->quizzes : $topic->materials->where('type', $type);
                foreach ($models as $model) {
                    $kind = $type === 'quiz' ? 'quiz' : 'material';
                    $item = ['id'=>$model->id,'kind'=>$kind,'type'=>$type,'title'=>$model->title,
                        'topic_id'=>$topic->id,'course_id'=>$course->id,'learning_status'=>$model->learning_status,
                        'locked'=>$model->locked,'blocked_by'=>$model->blocked_by];
                    $items[] = $item;
                    $actions[$kind.'-'.$model->id] = $item;
                }
            }
            $topics[$topic->id] = ['id'=>$topic->id,'title'=>$topic->title,'course_id'=>$course->id,'course'=>$course->title,
                'learning_status'=>$topic->learning_status,'locked'=>$topic->locked,'blocked_by'=>$topic->blocked_by,
                'learning_progress'=>$topic->learning_progress,'actions'=>$items];
        }
        return ['topics'=>$topics,'actions'=>$actions,'progress'=>$course->learning_progress];
    }

    public function all(User $user): array
    {
        $topics=[]; $actions=[];
        foreach ($user->courses()->orderBy('courses.id')->get() as $course) {
            $catalog=$this->catalog($course,(int)$user->id);
            $topics += $catalog['topics']; $actions += $catalog['actions'];
        }
        return ['topics'=>$topics,'actions'=>$actions];
    }

    public function assertOpen(User $user, Material|Quiz $action): void
    {
        $course=$action->topic->module->course;
        LearningAccess::student($user,$course);
        $catalog=$this->catalog($course,(int)$user->id);
        $item=$catalog['actions'][($action instanceof Quiz?'quiz':'material').'-'.$action->id] ?? null;
        abort_unless($item,404);
        // A quiz with no questions is unavailable even in the current topic.
        abort_if($item['learning_status']==='unavailable',422,'В тесте пока нет вопросов.');
        abort_if($item['locked'],423,'Сначала завершите тему «'.($item['blocked_by']['title'] ?? '').'».');
    }

    public function navigation(User $user, Material|Quiz $action): array
    {
        $course=$action->topic->module->course;
        LearningAccess::student($user,$course);
        $catalog=$this->catalog($course,(int)$user->id);
        $key=($action instanceof Quiz?'quiz':'material').'-'.$action->id;
        $current=$catalog['actions'][$key] ?? null;
        abort_unless($current,404);
        abort_if($current['learning_status']==='unavailable',422,'В тесте пока нет вопросов.');
        abort_if($current['locked'],423,'Сначала завершите тему «'.($current['blocked_by']['title'] ?? '').'».');
        $next=null;
        if (!$current['locked'] && $current['learning_status']==='completed') {
            foreach ($catalog['actions'] as $item) {
                if (!$item['locked'] && !in_array($item['learning_status'],['completed','unavailable','pending'],true)) {
                    $next=$item; break;
                }
            }
        }
        return ['current'=>$current,'next'=>$next,'course_id'=>$course->id,'progress'=>$catalog['progress']];
    }

    public function decorate(array $data, array $catalog): array
    {
        foreach ($data['recommendations'] as &$rec) {
            $item=$catalog['actions'][$rec['kind'].'-'.$rec['id']] ?? null;
            $rec['locked']=$item['locked'] ?? true;
            $rec['blocked_by']=$item['blocked_by'] ?? null;
            $rec['learning_status']=$item['learning_status'] ?? 'unavailable';
        }
        unset($rec);
        $count=count(array_filter($catalog['actions'],fn($a)=>$a['learning_status']!=='unavailable'));
        $done=count(array_filter($catalog['actions'],fn($a)=>$a['learning_status']==='completed'));
        $data['learning_progress']=['completed'=>$done,'total'=>$count,'percent'=>$count?(int)round(100*$done/$count):0];
        return $data;
    }

    public function route(array $data, array $catalog, array $ranked): array
    {
        $nodes=array_column($data['topics'],null,'id');
        $recs=[];
        foreach ($data['recommendations'] as $r) $recs[$r['kind'].'-'.$r['id']]=$r;
        $ordered=array_column($ranked['steps'],null,'id');
        // Required work may remain even when the mastery threshold has been met.
        $steps=[];
        foreach ($ordered + $nodes as $id=>$node) {
            $topic=$catalog['topics'][$id] ?? null;
            if (!$topic || $topic['learning_status']==='empty') continue;
            $required=$topic['learning_status']!=='completed';
            if (!$required && !isset($ordered[$id])) continue;
            $items=[];
            foreach ($topic['actions'] as $item) {
                if ($item['learning_status']==='unavailable') continue;
                $r=$recs[$item['kind'].'-'.$item['id']] ?? null;
                if ($item['learning_status']==='completed' && ($required || !$r)) continue;
                $items[]=$item+['priority'=>$r['priority'] ?? 0,'reason'=>$r['reason'] ?? 'Обязательное учебное действие.'];
            }
            if (!$items) continue;
            $steps[]=array_merge($node,$topic,['actions'=>$items,'required'=>$required,'priority'=>$node['priority'] ?? 0,'prerequisites'=>$node['prerequisites'] ?? []]);
        }
        // Stable partition: available mandatory work, available review, locked future work.
        $buckets=[[],[],[]];
        foreach ($steps as $step) $buckets[$step['locked']?2:($step['required']?0:1)][]=$step;
        $positions=array_flip(array_keys($catalog['topics']));
        usort($buckets[2],fn($a,$b)=>$positions[$a['id']]<=>$positions[$b['id']]);
        $completed=array_values(array_filter($catalog['topics'],fn($t)=>$t['learning_status']==='completed'));
        $next=null;
        foreach ($buckets[0] as $step) foreach ($step['actions'] as $item) {
            if (!$item['locked'] && !in_array($item['learning_status'],['pending','completed','unavailable'],true)) { $next=$item; break 2; }
        }
        return array_merge($ranked,['steps'=>array_merge(...$buckets),'next'=>$next,
            'completed_topics'=>count($completed),
            'completed_steps'=>array_map(fn($t)=>array_intersect_key($t,array_flip(['id','title','course','course_id'])),$completed),
            'required_topics'=>count(array_filter($catalog['topics'],fn($t)=>$t['learning_status']!=='empty'))]);
    }
}
