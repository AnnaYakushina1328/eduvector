<?php

namespace App\Services;

use App\Models\Topic;
use Illuminate\Support\Facades\{Cache, DB, Storage};

/** Deterministic, prerequisite hypotheses, not causal proof. */
class ContentGraph
{
    public function forCourses(iterable $courseIds): array
    {
        $ids = is_array($courseIds) ? $courseIds : iterator_to_array($courseIds);
        $topics = Topic::whereHas('module', fn ($q) => $q->whereIn('course_id', $ids))
            ->with(['module', 'materials' => fn ($q) => $q->orderBy('id'), 'quizzes' => fn ($q) => $q->orderBy('id'), 'quizzes.questions' => fn ($q) => $q->orderBy('id')])->orderBy('id')->get();
        $documents = [];
        $attachments = DB::table('material_attachments')->whereIn('material_id',$topics->flatMap(fn($t)=>$t->materials->pluck('id')))->orderBy('id')->get()->groupBy('material_id');
        // Only content shared by the exact authorized course set is cached.
        // Scores and personal recommendations are always calculated from current data.
        $ids = array_values(array_unique(array_map('intval', $ids))); sort($ids);
        $fingerprint = $topics->sortBy('id')->map(fn ($t) => [
            $t->id, $t->title, $t->position, $t->module->course_id, $t->module->title, $t->module->position,
            $t->materials->sortBy('id')->map(fn ($m) => [$m->id, $m->title, $m->content])->values()->all(),
            $t->quizzes->sortBy('id')->map(fn ($q) => [$q->id, $q->title, $q->questions->sortBy('id')->map(fn ($question) => [$question->id, $question->text])->values()->all()])->values()->all(),
        ])->values()->all();
        $files = $attachments->flatten(1)->sortBy('id')->values()->all();
        $semantic = app(SemanticContent::class);
        $key = 'content-graph:v2:'.hash('sha256', serialize([$ids, $fingerprint, $files, $semantic->enabled(), config('embeddings.url')]));
        if (($cached = Cache::get($key)) !== null) return $cached;
        $extracted = [];
        foreach (array_chunk($attachments->flatten(1)->pluck('path')->all(),40) as $paths) {
            $res=$semantic->request('extract',['paths'=>$paths]);
            if ($res) $extracted += $res['texts']??[];
        }
        foreach ($topics as $t) {
            $text = [];
            foreach ($t->materials as $m) {
                $text[] = $m->title.' '.$m->content;
                foreach ($attachments->get($m->id,collect()) as $a) {
                    $value=$extracted[$a->path]??null;
                    if ($value===null && in_array($a->extension,['txt','md','csv','sql','py','js','php'],true) && $a->size<=1000000) $value=Storage::disk('local')->get($a->path);
                    if (is_string($value) && mb_check_encoding($value,'UTF-8')) $text[]=mb_substr($value,0,12000);
                }
            }
            foreach ($t->quizzes as $q) {
                $text[] = $q->title;
                foreach ($q->questions as $question) $text[] = $question->text;
            }
            $documents[] = ['id'=>$t->id, 'title'=>$t->title, 'course_id'=>$t->module->course_id,
                'module'=>$t->module->title, 'module_position'=>$t->module->position, 'position'=>$t->position,
                'text'=>implode(' ', $text), 'materials_count'=>$t->materials->count(), 'quizzes_count'=>$t->quizzes->count()];
        }
        $vectors=$semantic->vectors($documents);
        $edges = $this->infer($documents,$vectors,true);
        foreach ($documents as &$document) unset($document['text']);
        $result = ['topics'=>$documents, 'edges'=>$edges, 'method'=>$vectors!==null && count($vectors)>0?'hybrid-e5-v1':'tfidf-v1'];
        // Retry a temporarily unavailable model soon, instead of persisting the degraded graph.
        Cache::put($key, $result, $semantic->enabled() && $vectors === null ? 15 : 120);
        return $result;
    }

    private function terms(string $text): array
    {
        $text = mb_strtolower(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'UTF-8');
        preg_match_all('/[\p{L}][\p{L}\p{N}_+#]*/u', $text, $matches);
        $stop = explode(' ', 'для это как при что или его она они оно над под без все еще уже если чтобы который которая также тема темы материал материалы задание задания тест тесты вопрос вопросы ответ ответы изучение основы базовые понятия введение напишите выполните пример примеры the and for with from this that are you your into using use example');
        $out = [];
        foreach ($matches[0] as $term) {
            if (mb_strlen($term) < 3 || in_array($term, $stop, true)) continue;
            // Light Russian suffix normalization; not a full morphological analyzer.
            if (preg_match('/^[а-яё]{5,}$/u', $term)) $term = preg_replace('/(иями|ами|ями|ого|ему|ому|ыми|ими|ение|ения|ий|ый|ая|ое|ые|ов|ев|ам|ям|ах|ях|ом|ем|ы|и|а|я|у|ю|е)$/u', '', $term);
            if (mb_strlen($term) >= 3) $out[] = $term;
        }
        return $out;
    }

    public function infer(array $documents, ?array $embeddings = null, bool $cross = false): array
    {
        $groups = [];
        foreach ($documents as $d) $groups[$d['course_id']][] = $d;
        $edges = [];
        foreach ($groups as $docs) {
            usort($docs, fn ($a,$b) => [$a['module_position'],$a['position'],$a['id']] <=> [$b['module_position'],$b['position'],$b['id']]);
            $df = []; $counts = []; $titles = []; $body = [];
            foreach ($docs as $i=>$d) {
                $titles[$i] = array_values(array_unique($this->terms($d['title'])));
                $body[$i] = array_fill_keys($this->terms($d['text']), true);
                $counts[$i] = array_count_values(array_merge($titles[$i], $titles[$i], $this->terms($d['text'])));
                foreach ($counts[$i] as $term=>$count) $df[$term] = ($df[$term] ?? 0)+1;
            }
            $vectors = [];
            foreach ($counts as $i=>$terms) {
                $v = []; $norm = 0;
                foreach ($terms as $term=>$count) { $w = (1+log($count))*(1+log((count($docs)+1)/($df[$term]+1))); $v[$term]=$w; $norm += $w*$w; }
                $norm = sqrt($norm);
                $vectors[$i] = $norm ? array_map(fn ($w)=>$w/$norm,$v) : [];
            }
            foreach ($docs as $j=>$target) {
                $candidates = [];
                for ($i=0; $i<$j; $i++) {
                    $source = $docs[$i]; $cos = 0; $shared = [];
                    foreach ($vectors[$i] as $term=>$w) if (isset($vectors[$j][$term])) { $product=$w*$vectors[$j][$term]; $cos += $product; $shared[$term]=$product; }
                    $mentions = array_values(array_filter($titles[$i], fn ($term)=>isset($body[$j][$term])));
                    $coverage = count($titles[$i]) ? count($mentions)/count($titles[$i]) : 0;
                    $semantic=null;
                    if (isset($embeddings[$source['id']],$embeddings[$target['id']])) {
                        $semantic=0.; foreach ($embeddings[$source['id']] as $k=>$v) $semantic += $v*$embeddings[$target['id']][$k];
                        $semantic=max(0.,min(1.,$semantic));
                    }
                    $score = .65*$cos+.35*$coverage;
                    if ($semantic===null) { if ($cos < .12 || $coverage < .34 || $score < .25) continue; }
                    else {
                        $score=.35*$cos+.35*$coverage+.30*$semantic;
                        if ($coverage < .34 || $semantic < .76 || $score < .39) continue;
                    }
                    $original=[];
                    preg_match_all('/[\p{L}][\p{L}\p{N}_+#]*/u',$target['text'],$words);
                    foreach ($words[0] as $word) foreach ($this->terms($word) as $stem) if (isset($shared[$stem])&&!isset($original[$stem])) $original[$stem]=$word;
                    $evidence='';
                    foreach (preg_split('/[.!?\n]+/u',strip_tags($target['text'])) as $sentence) {
                        if (array_intersect($mentions,$this->terms($sentence))) { $evidence=mb_substr(trim($sentence),0,250); break; }
                    }
                    arsort($shared);
                    $candidates[] = ['source'=>$source['id'], 'target'=>$target['id'], 'score'=>round($score,4),
                        'similarity'=>round($cos,4), 'title_coverage'=>round($coverage,4), 'terms'=>array_map(fn($term)=>$original[$term]??$term,array_slice(array_keys($shared),0,6)), 'semantic_similarity'=>$semantic, 'evidence'=>$evidence,
                        'reason'=>'Термины более ранней темы встречаются в материалах или вопросах последующей темы; направление задано учебным порядком.'];
                }
                usort($candidates, fn ($a,$b)=>($b['score'] <=> $a['score']) ?: ($a['source'] <=> $b['source']));
                array_push($edges, ...array_slice($candidates,0,2));
            }
        }
        if (!$cross) return $edges;
        // Cross-course direction requires explicit asymmetric title evidence, not course IDs or similarity alone.
        $candidates=[]; $titles=[]; $bodies=[];
        foreach ($documents as $d) {
            $titles[$d['id']]=array_unique($this->terms($d['title']));
            $bodies[$d['id']]=array_unique($this->terms($d['text']));
        }
        foreach ($documents as $a) foreach ($documents as $b) {
            if ($a['course_id']===$b['course_id']) continue;
            $x=$a['id']; $y=$b['id']; $ta=$titles[$x]; $tb=$titles[$y];
            if (!$ta || !$tb || count(array_intersect($ta,$tb))===count($ta)) continue;
            $forward=count(array_intersect($ta,$bodies[$y]))/count($ta);
            $reverse=count(array_intersect($tb,$bodies[$x]))/count($tb);
            if ($forward<1 || $reverse>=.5) continue;
            $evidence='';
            foreach (preg_split('/[.!?\n]+/u',strip_tags($b['text'])) as $sentence) {
                if (count(array_intersect($ta,$this->terms($sentence)))===count($ta) && preg_match('/(?:использ|примен|требу|опира|необходим|основан|понадоб|предварительн|завис|с помощью)/ui',$sentence)) { $evidence=mb_substr(trim($sentence),0,250); break; }
            }
            if (!$evidence) continue;
            $common=count(array_intersect($bodies[$x],$bodies[$y]));
            $lex=$common/max(1,sqrt(count($bodies[$x])*count($bodies[$y])));
            $sem=null;
            if (isset($embeddings[$x],$embeddings[$y])) {
                $sem=0.; foreach ($embeddings[$x] as $k=>$v) $sem+=$v*$embeddings[$y][$k];
                $sem=max(0.,min(1.,$sem));
            }
            if ($lex<.12 || ($sem!==null && $sem<.76)) continue;
            $score=$sem===null?.55*$forward+.45*$lex:.40*$forward+.30*$lex+.30*$sem;
            $candidates[]=['source'=>$x,'target'=>$y,'score'=>round($score,4),'similarity'=>round($lex,4),'title_coverage'=>$forward,'terms'=>[$a['title']],'semantic_similarity'=>$sem,'evidence'=>$evidence,'cross_course'=>true,'reason'=>'Междисциплинарная гипотеза: явное асимметричное упоминание предварительной темы в учебном тексте.'];
        }
        usort($candidates,fn($a,$b)=>($b['score']<=>$a['score'])?:([$a['source'],$a['target']]<=>[$b['source'],$b['target']]));
        $adj=[]; $incoming=[];
        foreach ($edges as $e) $adj[$e['source']][]=$e['target'];
        foreach ($candidates as $e) {
            if (($incoming[$e['target']]??0)>=1) continue;
            $queue=[$e['target']]; $seen=[];
            while ($queue) { $id=array_pop($queue); if(isset($seen[$id]))continue; $seen[$id]=true; foreach($adj[$id]??[] as $next)$queue[]=$next; }
            if (isset($seen[$e['source']])) continue;
            $edges[]=$e; $adj[$e['source']][]=$e['target']; $incoming[$e['target']]=1;
        }
        return $edges;
    }
}
