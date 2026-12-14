<?php
namespace App\Services;

// Static DOM checks only. Never executes scripts or loads external resources.
class HtmlPracticeRunner {
    public static function validSelector(string $selector): bool {
        return preg_match('/^(?:[a-zA-Z][a-zA-Z0-9-]*)(?:[.#][a-zA-Z_][a-zA-Z0-9_-]*)?$|^[.#][a-zA-Z_][a-zA-Z0-9_-]*$/D',trim($selector))===1;
    }
    private function xpath(string $selector): string {
        if(!self::validSelector($selector)) throw new \InvalidArgumentException('Invalid selector');
        preg_match('/^([a-zA-Z][a-zA-Z0-9-]*)?(?:([.#])([a-zA-Z_][a-zA-Z0-9_-]*))?$/D',trim($selector),$m);
        $tag=strtolower($m[1]??'')?:'*'; $type=$m[2]??''; $value=$m[3]??'';
        return '//'.$tag.match($type) {
            '#'=>"[@id='$value']",
            '.'=>"[contains(concat(' ', normalize-space(@class), ' '), ' $value ')]",
            default=>'',
        };
    }
    private function normalize(string $s): string { return trim(preg_replace('/\s+/u',' ',$s)??$s); }
    public function evaluate(string $code,array $cases): array {
        if(!$cases) throw new \InvalidArgumentException('No cases');
        $doc=new \DOMDocument();
        $previous=libxml_use_internal_errors(true);
        try { $doc->loadHTML('<?xml encoding="UTF-8">'.$code,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING); }
        finally { libxml_clear_errors();libxml_use_internal_errors($previous); }
        $xpath=new \DOMXPath($doc); $rows=[]; $passed=0;
        foreach($cases as $i=>$c) {
            $selector=trim($c['input']??''); $expected=$this->normalize($c['expected']??'');
            $nodes=$xpath->query($this->xpath($selector)); $actual=[]; $ok=false;
            foreach($nodes as $node) {
                $text=$this->normalize($node->textContent);
                if(count($actual)<5) $actual[]=mb_substr($text,0,500);
                if($expected==='' || $text===$expected) $ok=true;
            }
            $passed+=(int)$ok;
            $rows[]=['number'=>$i+1,'hidden'=>(bool)$c['hidden'],'passed'=>$ok,'status'=>$ok?'Пройден':'Элемент или текст не найден','input'=>$selector,'expected'=>$expected?:'Элемент существует','stdout'=>$nodes->length?implode("\n",$actual):'Элемент не найден','stderr'=>''];
        }
        return ['score'=>(int)round(100*$passed/count($cases)),'feedback'=>'Проверка структуры HTML: '.$passed.' / '.count($cases),'results'=>$rows];
    }
}
