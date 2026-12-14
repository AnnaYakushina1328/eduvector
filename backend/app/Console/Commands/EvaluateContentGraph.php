<?php
namespace App\Console\Commands;
use App\Services\{ContentGraph, SemanticContent};
use App\Models\Course;
use Illuminate\Console\Command;
class EvaluateContentGraph extends Command
{
    protected $signature='eduvector:evaluate-graph {--live : Also analyze demo teacher courses}';
    protected $description='Compare lexical and hybrid prerequisite inference on a small labeled fixture';
    public function handle(): int
    {
        config(['embeddings.timeout'=>180]);
        $fixture=json_decode(file_get_contents(database_path('seeders/data/graph_benchmark.json')),true,512,JSON_THROW_ON_ERROR);
        $docs=$fixture['documents']; $gold=array_map(fn($p)=>implode(':',$p),$fixture['expected']);
        $graph=app(ContentGraph::class); $semantic=app(SemanticContent::class);
        $vectors=$semantic->vectors($docs);
        $methods=['tfidf'=>$graph->infer($docs)];
        if ($vectors!==null) $methods['hybrid']=$graph->infer($docs,$vectors);
        $report=['fixture'=>'graph_benchmark.json','gold'=>$gold,'semantic_available'=>$vectors!==null,'methods'=>[]];
        foreach($methods as $name=>$edges) {
            $pred=array_map(fn($e)=>$e['source'].':'.$e['target'],$edges);
            $tp=count(array_intersect($pred,$gold)); $precision=count($pred)?$tp/count($pred):0; $recall=$tp/count($gold);
            $f1=$precision+$recall?2*$precision*$recall/($precision+$recall):0;
            $report['methods'][$name]=['precision'=>$precision,'recall'=>$recall,'f1'=>$f1,'edges'=>$edges,'false_positive'=>array_values(array_diff($pred,$gold)),'false_negative'=>array_values(array_diff($gold,$pred))];
            $this->line(sprintf('%s: precision=%.3f recall=%.3f F1=%.3f (%d edges)',$name,$precision,$recall,$f1,count($pred)));
        }
        if ($this->option('live')) {
            $ids=Course::whereHas('teacher',fn($q)=>$q->where('email','teacher@eduvector.test'))->pluck('id');
            $report['live']=$graph->forCourses($ids);
            $this->line('Live graph: '.count($report['live']['topics']).' topics, '.count($report['live']['edges']).' edges; '.$report['live']['method']);
        }
        $dir=storage_path('app/experiments'); if (!is_dir($dir)) mkdir($dir,0775,true);
        $path=$dir.'/content-graph-'.now()->format('Ymd-His').'.json';
        file_put_contents($path,json_encode($report,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        $this->info($path);
        if ($vectors===null) $this->warn('Semantic service unavailable; only lexical result measured.');
        return self::SUCCESS;
    }
}
