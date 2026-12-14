<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\PistonRunner;
use Illuminate\Support\Facades\{DB, Cache, Http};
class SystemStatusController extends Controller {
    public function __invoke(PistonRunner $runner) {
        $checks=[];
        try { DB::select('SELECT 1'); $checks['database']='ready'; } catch (\Throwable $e) { $checks['database']='unavailable'; }
        try {
            $key='diagnostics:'.bin2hex(random_bytes(12));
            Cache::put($key, true, 10); $checks['cache']=Cache::get($key)===true?'ready':'unavailable'; Cache::forget($key);
        } catch (\Throwable $e) { $checks['cache']='unavailable'; }
        $checks['embeddings']='disabled';
        if (config('embeddings.url')) {
            try {
                $data=Http::connectTimeout(2)->timeout(3)->get(rtrim(config('embeddings.url'),'/').'/health')->throw()->json();
                $checks['embeddings']=($data['loaded']??false)===true?'ready':'cold';
            } catch (\Throwable $e) { $checks['embeddings']='unavailable'; }
        }
        $checks['piston']='disabled';
        if ($runner->enabled()) {
            try { $checks['piston']=$runner->ready()?'ready':'unavailable'; } catch (\Throwable $e) { $checks['piston']='unavailable'; }
        }
        return response()->json(['checks'=>$checks,'local_demo'=>$runner->localDemo(),'remote_runner'=>$runner->remoteEnabled(),'debug'=>(bool)config('app.debug'),'checked_at'=>now()->toIso8601String()]);
    }
}
