<?php
namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class PistonRunner {
    public const LANGUAGES = ['python'=>['3.12.0','main.py'],'javascript'=>['20.11.1','main.js'],'php'=>['8.2.3','main.php']];
    // Fixed private endpoint, reachable only through the dedicated WireGuard link.
    public const REMOTE_URL = 'http://10.77.0.2:8081/api/v2';
    public function remoteEnabled(): bool {
        return (bool) config('judge.remote_enabled')
            && rtrim((string) config('judge.piston_url'), '/') === self::REMOTE_URL
            && preg_match('/\A[a-f0-9]{64}\z/D', (string) config('judge.remote_password')) === 1;
    }
    public function localDemo(): bool {
        return !config('judge.remote_enabled') && config('app.env') !== 'production'
            && (bool) config('judge.piston_url') && (bool) config('judge.local_demo');
    }
    public function enabled(): bool { return $this->remoteEnabled() || $this->localDemo(); }
    private function client() {
        $client = Http::acceptJson()->connectTimeout(2)->timeout(6)->withoutRedirecting();
        if ($this->remoteEnabled()) $client = $client->withBasicAuth('eduvector', (string) config('judge.remote_password'));
        return $client;
    }
    private function url(string $path): string { return rtrim(config('judge.piston_url'),'/').$path; }
    public function ready(): bool {
        if (!$this->enabled()) return false;
        $rows=$this->client()->get($this->url('/runtimes'))->throw()->json();
        foreach(self::LANGUAGES as $lang=>[$version]) {
            if(!collect($rows)->contains(fn($r)=>($r['language']??null)===$lang && ($r['version']??null)===$version)) return false;
        }
        return true;
    }
    public function run(string $language,string $code,string $stdin): array {
        if(!$this->enabled() || !isset(self::LANGUAGES[$language])) throw new RuntimeException('Runner unavailable');
        [$version,$file]=self::LANGUAGES[$language];
        $response=$this->client()->post($this->url('/execute'),['language'=>$language,'version'=>$version,'files'=>[['name'=>$file,'content'=>$code]],'stdin'=>$stdin,'run_timeout'=>2000,'run_memory_limit'=>268435456])->throw()->json();
        $r=$response['run']??null;
        if(!is_array($r)||!array_key_exists('code',$r)||!is_string($r['stdout']??null)||!is_string($r['stderr']??null)) throw new RuntimeException('Invalid runner response');
        $ok=$r['code']===0 && empty($r['signal']) && empty($r['status']);
        return ['ok'=>$ok,'stdout'=>mb_substr($r['stdout'],0,8000),'stderr'=>mb_substr($r['stderr'],0,8000),'truncated'=>mb_strlen($r['stdout'])>8000,'time_ms'=>$r['wall_time']??null,'memory'=>$r['memory']??null,'runner_status'=>$r['status']??null,'signal'=>$r['signal']??null];
    }
    public static function publicResults(array $rows): array {
        return array_map(fn($row)=>!empty($row['hidden']) ? array_intersect_key($row,array_flip(['number','hidden','passed','status'])) : $row,$rows);
    }
    public function evaluate(string $language,string $code,array $cases): array {
        $passed=0; $results=[];
        foreach($cases as $i=>$c) {
            $r=$this->run($language,$code,$c['input']??'');
            $ok=$r['ok'] && !$r['truncated'] && rtrim(str_replace("\r\n","\n",$r['stdout']))===rtrim(str_replace("\r\n","\n",$c['expected']??''));
            $passed+=(int)$ok;
            $row=['number'=>$i+1,'hidden'=>(bool)$c['hidden'],'passed'=>$ok,'status'=>$ok?'Пройден':($r['ok']?'Неверный ответ':'Ошибка выполнения')];
            if(!$r['ok'] && in_array($r['runner_status'],['TO','TLE'],true)) $row['status']='Превышено время';
            $row+=['input'=>$c['input']??'','stdout'=>$r['stdout'],'stderr'=>$r['stderr'],'expected'=>$c['expected']??'','time_ms'=>$r['time_ms'],'memory'=>$r['memory']];
            $results[]=$row;
        }
        return ['score'=>(int)round(100*$passed/count($cases)),'feedback'=>"Пройдено тестов: $passed / ".count($cases),'results'=>$results];
    }
}
