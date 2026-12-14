<?php
namespace Laminas\Mvc\Controller { class AbstractActionController {} }
namespace Laminas\View\Model { class ViewModel {} }
namespace {
require_once __DIR__.'/../src/Controller/IndexController.php';
use ExpressExhibitImporter\Controller\IndexController;

function captionCheck($condition,$message) {
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
}
function captionFailure($callback,$message) {
    try { $callback(); }
    catch (RuntimeException $e) {
        captionCheck(str_contains($e->getMessage(),$message),'expected '.$message.', got '.$e->getMessage());
        return;
    }
    throw new RuntimeException('FAIL: expected '.$message);
}
class CaptionDb {
    public function fetchAllAssociative($sql,$params) { return [['item_id'=>700]]; }
}
class CaptionItem {
    public function id() { return 700; }
    public function media() { return [new CaptionMedia($this)]; }
}
class CaptionMedia {
    private $owner;
    public function __construct($owner) { $this->owner=$owner; }
    public function id() { return 501; }
    public function item() { return $this->owner; }
}
class CaptionApi {
    public function read($type,$id) {
        captionCheck($type==='items' && $id===700,'expected local item');
        return new class {
            public function getContent() { return new CaptionItem(); }
        };
    }
}
class CaptionController extends IndexController {
    public $html;
    protected function document($host,$path,&$resolvedPath=null) {
        $resolvedPath=$path;
        $doc=new \DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">'.$this->html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        return $doc;
    }
    protected function fileApiPage($host,$path) { return []; }
}
function captionPreview($html,$purifier=null) {
    $controller=new CaptionController(new CaptionDb(),new CaptionApi(),$purifier);
    $controller->html=$html;
    $preview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($controller,'example.omeka.net','/exhibits/show/synthetic/page','https://example.omeka.net');
    return [$controller,$preview];
}
function captionPlan($controller,$preview) {
    return (new ReflectionMethod(IndexController::class,'plan'))->invoke($controller,$preview);
}
function captionPage($content) {
    return '<h1>Synthetic</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><div class="exhibit-items left">'.$content.'</div><p>Narrative only.</p></div></div>';
}
function imageAnchor($id=42) {
    return '<a href="/items/show/'.$id.'"><img src="/files/image.jpg" alt="Synthetic"></a>';
}

$fixture=file_get_contents(__DIR__.'/fixtures/caption-rich-content.html');
[$controller,$preview]=captionPreview($fixture);
$plan=captionPlan($controller,$preview);
$media=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='media'));
$texts=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='html'));
captionCheck(count($media)===2 && count($media[0]['o:attachment'])===2 && count($media[1]['o:attachment'])===3,'shared two- and three-image containers are preserved');
$first=$media[0]['o:attachment'][0]['o:caption'];
captionCheck(str_contains($first,'<p>First <em>image</em> <a href="https://example.org/source">caption</a>') && str_contains($first,'<p>First attribution</p>'),'caption paragraphs, attribution, link and emphasis are preserved');
captionCheck($media[0]['o:attachment'][1]['o:caption']==='<p>Second caption</p>','repeated item occurrences retain distinct captions');
captionCheck(array_column($media[1]['o:attachment'],'o:caption')===['<p>Third caption</p>','','<p>Fifth caption</p>'],'mixed captions retain attachment order');
captionCheck(str_contains($texts[0]['o:data']['html'],'Separate exhibition narrative.') && !str_contains($texts[0]['o:data']['html'],'First attribution'),'captions are not duplicated in narrative');
captionCheck(str_contains($texts[1]['o:data']['html'],'<ul><li>List item</li></ul>') && str_contains($texts[1]['o:data']['html'],'href="https://example.omeka.net/exhibits/show/reference"'),'lists and safe relative links are retained');
captionCheck(str_contains($texts[1]['o:data']['html'],'Additional container narrative.') && !str_contains($texts[1]['o:data']['html'],'Fifth caption'),'container narrative is retained without duplicating captions');
preg_match('~href="#([^"]+)"~',$first,$fragment);
captionCheck(isset($fragment[1]) && str_contains($texts[0]['o:data']['html'],'id="'.$fragment[1].'"'),'footnote reference targets the preserved destination in another block');
captionCheck(count($plan['media_resolutions'])===5 && array_column($plan['media_resolutions'],'media_id')===[501,501,501,501,501],'media resolution still runs per occurrence');
$emptyDestination=str_replace('<li id="note-1">','<li>',$fixture);
$emptyDestination=str_replace('</div>'."\n".'</body></html>','<div class="exhibit-block layout-text"><a id="note-1"></a></div></div>'."\n".'</body></html>',$emptyDestination);
[$controller,$preview]=captionPreview($emptyDestination);
$emptyPlan=captionPlan($controller,$preview);
$emptyTexts=array_values(array_filter($emptyPlan['blocks'],fn($block)=>$block['o:layout']==='html'));
captionCheck(str_contains(end($emptyTexts)['o:data']['html'],'id="'.$fragment[1].'"'),'standalone empty fragment destinations are retained');

$unsafe=captionPage(imageAnchor().'<div class="slide-meta"><div class="exhibit-item-caption"><p onclick="evil()">Text <a href="javascript:alert(1)">bad</a> <strong style="color:red">safe</strong><script>alert(1)</script><iframe src="https://evil.example"></iframe></p></div></div>');
[$controller,$preview]=captionPreview($unsafe);
$plan=captionPlan($controller,$preview);
$caption=$plan['blocks'][1]['o:attachment'][0]['o:caption'];
captionCheck(str_contains($caption,'<strong>safe</strong>') && !preg_match('~javascript:|onclick|style=|script|iframe|alert~i',$caption),'unsafe caption markup and attributes are removed');
captionCheck(count($plan['warnings'])>0,'discarded unsafe or unsupported formatting is reported');
$unsafeNarrative=str_replace('<p>Narrative only.</p>','<p onmouseover="evil()">Narrative <a href="data:text/html,evil">unsafe</a><script>evil()</script></p>',captionPage(imageAnchor()));
[$controller,$preview]=captionPreview($unsafeNarrative);
$plan=captionPlan($controller,$preview);
$narrative=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='html'))[0]['o:data']['html'];
captionCheck(!preg_match('~onmouseover|data:|script|evil\\(\\)~i',$narrative) && count($plan['warnings'])>0,'unsafe narrative markup is removed and reported');

$ambiguous=captionPage(imageAnchor().imageAnchor().'<div><div class="exhibit-item-caption">One</div><div class="exhibit-item-caption">Two</div></div>');
[$controller,$preview]=captionPreview($ambiguous);
captionFailure(fn()=>captionPlan($controller,$preview),'Ambiguous caption');
$orphan=captionPage(imageAnchor().imageAnchor().'<p>Intervening text</p><div class="exhibit-item-caption">Unassigned</div>');
[$controller,$preview]=captionPreview($orphan);
captionFailure(fn()=>captionPlan($controller,$preview),'Ambiguous caption');

$single=captionPage('<figure>'.imageAnchor().'<figcaption class="exhibit-item-caption">Single caption</figcaption></figure>');
[$controller,$preview]=captionPreview($single);
captionCheck(captionPlan($controller,$preview)['blocks'][1]['o:attachment'][0]['o:caption']==='Single caption','single-attachment caption behavior remains intact');

$stripIds=new class {
    public function purify($html) { return preg_replace('~ id="[^"]*"~','',$html); }
};
[$controller,$preview]=captionPreview($fixture,$stripIds);
captionFailure(fn()=>captionPlan($controller,$preview),'purification removes footnote destinations');
$stripLinks=new class {
    public function purify($html) { return preg_replace('~ href="#[^"]*"~','',$html); }
};
[$controller,$preview]=captionPreview($fixture,$stripLinks);
captionFailure(fn()=>captionPlan($controller,$preview),'purification removes footnote links');
$preserve=new class {
    public function purify($html) { return $html; }
};
[$controller,$preview]=captionPreview($fixture,$preserve);
captionCheck(count(captionPlan($controller,$preview)['blocks'])>1,'preflight accepts footnotes when the configured purifier preserves them');
$stripEmphasis=new class {
    public function purify($html) { return str_replace(['<em>','</em>'],'',$html); }
};
[$controller,$preview]=captionPreview($fixture,$stripEmphasis);
captionCheck(in_array('Omeka HTML purification may alter formatting; review the destination page.',captionPlan($controller,$preview)['warnings'],true),'purifier formatting loss is reported');

$duplicate=str_replace('<li id="note-1">','<li id="note-1"><span id="note-1"></span>',$fixture);
captionFailure(fn()=>captionPreview($duplicate),'duplicate fragment destination');
echo "Caption and rich content tests passed\n";
}
