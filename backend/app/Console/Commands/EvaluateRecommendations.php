<?php

namespace App\Console\Commands;

use App\Models\{Course, Topic, User};
use App\Services\{RankingMetrics, RecommendationEngine};
use Database\Seeders\ExpandedCurriculumSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EvaluateRecommendations extends Command
{
    protected $signature = 'eduvector:evaluate {--profiles=60} {--seed=2026} {--practice}';
    protected $description = 'Evaluate recommendation rankings using synthetic profiles in isolated SQLite memory';

    private function random(int $seed, string $key): float
    {
        return hexdec(substr(hash('sha256', "$seed:$key"), 0, 7)) / 268435455;
    }

    public function handle(RecommendationEngine $engine): int
    {
        // Refuse to migrate unless the actual connection is an isolated in-memory SQLite database.
        if (!app()->environment('testing') || config('database.default') !== 'sqlite' ||
            config('database.connections.sqlite.database') !== ':memory:' || config('database.connections.sqlite.url') ||
            DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            $this->error('Requires APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory: and empty DB_URL.');
            return self::FAILURE;
        }
        $n = filter_var($this->option('profiles'), FILTER_VALIDATE_INT);
        $seed = filter_var($this->option('seed'), FILTER_VALIDATE_INT);
        if ($n === false || $n < 6 || $n > 500 || $seed === false) {
            $this->error('Profiles must be 6–500; seed must be an integer.');
            return self::FAILURE;
        }
        if ($this->call('migrate', ['--force' => true]) !== 0 || $this->call('db:seed', ['--class' => ExpandedCurriculumSeeder::class, '--force' => true]) !== 0) return self::FAILURE;
        $courses = Course::pluck('id');
        $topics = Topic::with(['materials', 'quizzes.questions', 'prerequisites'])->orderBy('id')->get();
        $variants = [
            'baseline_no_graph' => [false,.8,.85], 'eduvector' => [true,.8,.85],
            'test_only' => [true,1.0,.85], 'weight_06' => [true,.6,.85],
            'decay_05' => [true,.8,.5], 'decay_10' => [true,.8,1.0],
        ];
        $practiceMode = (bool) $this->option('practice');
        $tasks = [];
        if ($practiceMode) {
            $variants = ['original_graph'=>[true,.8,.85,false], 'practice_graph'=>[true,.8,.85,true], 'practice_no_graph'=>[false,.8,.85,true]];
            foreach ($topics as $topic) {
                foreach ($topic->materials->where('type','practice') as $m) {
                    $tasks[$m->id] = DB::table('practice_tasks')->insertGetId(['material_id'=>$m->id,'language'=>'text','starter'=>'','cases'=>'[]','created_at'=>now(),'updated_at'=>now()]);
                }
            }
        } else {
            $variants = array_map(fn ($v) => [...$v,false], $variants);
        }
        $rows = []; $profileRows = []; $rankingRows = [];
        for ($i = 0; $i < $n; $i++) {
            $scenario = ['independent', 'correlated', 'sparse'][$i % 3];
            $student = User::factory()->create(['role'=>'student', 'email'=>"experiment-$i@example.test"]);
            $student->courses()->sync($courses);
            $latent = []; $truth = [];
            foreach ($topics as $topic) {
                $latent[$topic->id] = 100 * $this->random($seed,"$i:latent:{$topic->id}");
            }
            // Correlated scenarios share latent ability between related topics; independent ones do not.
            if ($scenario !== 'independent') {
                $original = $latent;
                foreach ($topics as $topic) {
                    $parents = $topic->prerequisites->pluck('id')->all();
                    if ($parents) $latent[$topic->id] = .55 * $original[$topic->id] + .45 * array_sum(array_map(fn ($p) => $original[$p], $parents)) / count($parents);
                }
            }
            foreach ($topics as $topic) {
                $id = $topic->id; $ability = $latent[$id];
                // Ground truth is hidden from the engine; it is not derived from recommendation scores.
                $rel = $ability < 60 ? 2 : ($ability < 80 ? 1 : 0);
                foreach ($topic->materials as $m) {
                    $truth['material:'.$m->id] = $rel;
                    if ($practiceMode && isset($tasks[$m->id]) && $this->random($seed,"$i:practice-observed:{$m->id}") < .65) {
                        $noise = 40 * ($this->random($seed,"$i:practice-score:{$m->id}") - .5);
                        $score = (int) round(max(0,min(100,$ability+$noise)));
                        DB::table('practice_submissions')->insert(['practice_task_id'=>$tasks[$m->id],'user_id'=>$student->id,'code'=>'synthetic','status'=>'graded','score'=>$score,'created_at'=>now(),'updated_at'=>now()]);
                    }
                    if ($this->random($seed,"$i:done:{$m->id}") < .15 + .7 * $ability / 100) {
                        $m->progress()->create(['user_id'=>$student->id,'completed_at'=>now()]);
                    }
                }
                foreach ($topic->quizzes as $quiz) $truth['quiz:'.$quiz->id] = $rel;
                $observed = $this->random($seed,"$i:observed:$id") < ($scenario === 'sparse' ? .25 : .65);
                $quiz = $topic->quizzes->sortByDesc(fn ($q) => $q->questions->count())->first();
                if ($observed && $quiz && $quiz->questions->count()) {
                    $count = $quiz->questions->count();
                    for ($a=0; $a<2; $a++) {
                        $correct = 0;
                        for ($q=0; $q<$count; $q++) $correct += (int) ($this->random($seed,"$i:answer:$id:$a:$q") < $ability / 100);
                        $quiz->attempts()->create(['user_id'=>$student->id,'correct_count'=>$correct,'question_count'=>$count,'score'=>round(100*$correct/$count,2),'submitted_at'=>now()->subMinutes(2-$a)]);
                    }
                }
                $profileRows[] = [$i,$scenario,$id,$topic->title,round($ability,4),$rel,(int)($observed && $quiz && $quiz->questions->count())];
            }
            foreach ($variants as $name => [$graph,$weight,$decay,$usePractice]) {
                $start = hrtime(true);
                $result = $engine->build($student,$graph,$weight,$decay,$usePractice);
                $ms = (hrtime(true)-$start)/1e6;
                $ranking = array_map(fn ($r) => $r['kind'].':'.$r['id'], $result['recommendations']);
                foreach (array_slice($ranking,0,10) as $rank=>$key) $rankingRows[] = [$i,$scenario,$name,$rank+1,$key,$truth[$key]??0];
                foreach ([5,10] as $k) {
                    $m = RankingMetrics::calculate($ranking,$truth,$k);
                    $rows[] = [$i,$scenario,$name,$k,$m['precision'],$m['recall'],$m['ndcg'],$ms,count($ranking)];
                }
            }
        }
        $summary = [];
        foreach (['all','independent','correlated','sparse'] as $scenario) foreach (array_keys($variants) as $name) foreach ([5,10] as $k) {
            $subset = array_values(array_filter($rows,fn ($r)=>($scenario==='all'||$r[1]===$scenario)&&$r[2]===$name&&$r[3]===$k));
            $avg = function ($column) use ($subset) { $values = array_values(array_filter(array_column($subset,$column),fn ($v)=>$v!==null)); return $values ? array_sum($values)/count($values) : null; };
            $times = array_column($subset,7); sort($times,SORT_NUMERIC);
            $summary[] = [$scenario,$name,$k,count($subset),$avg(4),$avg(5),$avg(6),$avg(7),$times[(int)ceil(.95*count($times))-1]];
        }
        $dir = storage_path('app/experiments/'.($practiceMode?'practice-':'').'seed-'.$seed.'-n-'.$n.'-'.bin2hex(random_bytes(4)));
        if (!mkdir($dir,0775,true)) throw new \RuntimeException('Cannot create report directory');
        $this->csv($dir.'/per_profile.csv',['profile','scenario','method','k','precision','recall','ndcg','time_ms','recommendations'],$rows);
        $this->csv($dir.'/summary.csv',['scenario','method','k','profiles','precision','recall','ndcg','mean_ms','p95_ms'],$summary);
        $this->csv($dir.'/profiles.csv',['profile','scenario','topic_id','topic','latent_ability','relevance','observed'],$profileRows);
        $this->csv($dir.'/top10.csv',['profile','scenario','method','rank','item','relevance'],$rankingRows);
        file_put_contents($dir.'/metadata.json',json_encode(['seed'=>$seed,'profiles'=>$n,'topics'=>$topics->count(),'variants'=>$variants,'php'=>PHP_VERSION,'database'=>'sqlite :memory:','synthetic'=>true,'practice_mode'=>$practiceMode,'practice_observation_probability'=> $practiceMode ? .65 : null,'practice_noise_range'=> $practiceMode ? [-20,20] : null],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        $this->table(['Method','P@10','R@10','NDCG@10','Mean ms'],array_map(fn ($r)=>[$r[1],round($r[4],4),round($r[5],4),round($r[6],4),round($r[7],3)],array_values(array_filter($summary,fn ($r)=>$r[0]==='all'&&$r[2]===10))));
        $this->info('Reports: '.$dir);
        return self::SUCCESS;
    }

    private function csv(string $path,array $header,array $rows): void
    {
        $fp = fopen($path,'wb');
        if (!$fp) throw new \RuntimeException('Cannot write '.$path);
        fputcsv($fp,$header,',','"','');
        foreach ($rows as $row) fputcsv($fp,$row,',','"','');
        fclose($fp);
    }
}
