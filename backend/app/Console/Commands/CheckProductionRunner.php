<?php
namespace App\Console\Commands;

use App\Services\{PistonRunner, SqlPracticeRunner};
use Illuminate\Console\Command;

class CheckProductionRunner extends Command
{
    protected $signature = 'eduvector:check-runner';
    protected $description = 'Check the private execution gateway using harmless sample programs';
    public function handle(PistonRunner $runner, SqlPracticeRunner $sql): int
    {
        if (!$runner->enabled()) { $this->error('Runner disabled or incomplete configuration.'); return self::FAILURE; }
        try {
            if (!$runner->ready()) throw new \RuntimeException('Runtime versions missing');
            foreach (['python'=>'print(2+3)', 'javascript'=>'console.log(2+3)', 'php'=>'<?php echo 2+3;'] as $language=>$code) {
                $r=$runner->run($language,$code,'');
                if (!$r['ok'] || trim($r['stdout'])!=='5') throw new \RuntimeException('Smoke check failed');
                $this->info($language.': OK');
            }
            $r=$sql->evaluate('SELECT n FROM example ORDER BY n', 'CREATE TABLE example(n INTEGER); INSERT INTO example VALUES (2),(1);', [['input'=>'','expected'=>'[[1],[2]]','hidden'=>false]]);
            if ($r['score']!==100) throw new \RuntimeException('SQL check failed');
            $this->info('SQL (SQLite via Python): OK');
            $this->info($runner->remoteEnabled()?'Remote mode: OK':'Local demo: OK');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            // No raw exception text: it can contain service endpoints or request data.
            $this->error('Execution gateway check failed. Verify private network, credentials, runtimes and service logs.');
            return self::FAILURE;
        }
    }
}
