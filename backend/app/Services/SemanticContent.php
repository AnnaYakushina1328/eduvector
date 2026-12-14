<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
class SemanticContent
{
    private bool $failed = false;
    public function enabled(): bool { return !app()->environment('testing') && (bool)config('embeddings.url'); }
    public function request(string $route, array $data): ?array
    {
        if (!$this->enabled() || $this->failed) return null;
        try { return Http::connectTimeout(2)->timeout(config('embeddings.timeout',20))->post(rtrim(config('embeddings.url'),'/').'/'.$route,$data)->throw()->json(); }
        catch (\Throwable $e) { $this->failed = true; return null; }
    }
    public function vectors(array $documents): ?array
    {
        if (!$this->enabled() || !$documents) return null;
        $vectors=[];
        foreach (array_chunk($documents,40) as $batch) {
            $res=$this->request('embed',['texts'=>array_map(fn($d)=>mb_substr($d['title'].' '.$d['text'],0,24000),$batch)]);
            if (!is_array($res['vectors']??null) || count($res['vectors'])!==count($batch)) return null;
            foreach ($batch as $i=>$d) {
                $v=$res['vectors'][$i];
                if (!is_array($v)||count($v)!==384) return null;
                $vectors[$d['id']]=$v;
            }
        }
        return $vectors;
    }
}
