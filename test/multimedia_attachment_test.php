<?php
namespace Laminas\Mvc\Controller { class AbstractActionController {} }
namespace Laminas\View\Model { class ViewModel {} }
namespace {
require_once __DIR__.'/../src/Controller/IndexController.php';

use ExpressExhibitImporter\Controller\IndexController;
use ExpressExhibitImporter\Controller\MediaResolutionException;

function multimediaCheck($condition,$message) {
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
}
function multimediaFailure($callback,$status,$message) {
    try { $callback(); }
    catch (MediaResolutionException $e) {
        multimediaCheck($e->status===$status,$message.' (got '.$e->status.')');
        return;
    }
    throw new RuntimeException('FAIL: '.$message.' did not fail');
}
class MultimediaDatabase {
    public function fetchAllAssociative($sql,$params) { return [['item_id'=>700]]; }
    public function fetchOne($sql,$params) { return false; }
}
class MultimediaMedia {
    private $id;
    private $source;
    private $owner;
    private $mime;
    public function __construct($id,$source,$owner,$mime) { $this->id=$id; $this->source=$source; $this->owner=$owner; $this->mime=$mime; }
    public function id() { return $this->id; }
    public function source() { return $this->source; }
    public function item() { return $this->owner; }
    public function mediaType() { return $this->mime; }
}
class MultimediaItem {
    private $id;
    private $media=[];
    public function __construct($id) { $this->id=$id; }
    public function id() { return $this->id; }
    public function media() { return $this->media; }
    public function setMedia($media) { $this->media=$media; }
}
class MultimediaResponse {
    private $item;
    public function __construct($item) { $this->item=$item; }
    public function getContent() { return $this->item; }
}
class MultimediaApi {
    public $item;
    public function __construct($item) { $this->item=$item; }
    public function read($type,$id) {
        if ($type!=='items' || (int)$id!==700) throw new RuntimeException('Unexpected local item lookup.');
        return new MultimediaResponse($this->item);
    }
}
class MultimediaController extends IndexController {
    public $html;
    public $records=[];
    public $queries=[];
    protected function document($host,$path,&$resolvedPath=null) {
        $resolvedPath=$path;
        $doc=new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">'.$this->html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        return $doc;
    }
    protected function fileApiPage($host,$path) {
        $this->queries[]=$path;
        return $this->records;
    }
}
function multimediaController(array $localMedia,array $records=[]) {
    $item=new MultimediaItem(700);
    $media=[];
    foreach ($localMedia as [$id,$source,$mime]) $media[]=new MultimediaMedia($id,$source,$item,$mime);
    $item->setMedia($media);
    $controller=new MultimediaController(new MultimediaDatabase(),new MultimediaApi($item));
    $controller->records=$records;
    return [$controller,$item];
}
function multimediaPlan($controller,$html=null) {
    $controller->html=$html??file_get_contents(__DIR__.'/fixtures/pdf-archive-media.html');
    $preview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($controller,'example.omeka.net','/exhibits/show/synthetic/multimedia','https://example.omeka.net');
    return [$preview,(new ReflectionMethod(IndexController::class,'plan'))->invoke($controller,$preview)];
}
function pdfRecord($mime='application/pdf',$filename='synthetic-document.pdf',$url='https://example.omeka.net/files/original/synthetic-document.pdf',$item=42,$id=901) {
    return ['id'=>$id,'item'=>['id'=>$item],'mime_type'=>$mime,'original_filename'=>$filename,'file_urls'=>['original'=>$url]];
}

$archive=IndexController::validateEmbedUrl('https://archive.org/embed/synthetic-video-identifier');
multimediaCheck($archive['valid'] && $archive['provider']==='Internet Archive video','exact Internet Archive video URL validates');
foreach ([
    'https://www.archive.org/embed/synthetic-video-identifier',
    'https://archive.org.evil.invalid/embed/synthetic-video-identifier',
    'http://archive.org/embed/synthetic-video-identifier',
    'https://archive.org/embed/../other',
    'https://archive.org/embed/synthetic-video-identifier?token=synthetic-secret',
    'https://archive.org/details/synthetic-video-identifier',
] as $url) multimediaCheck(!IndexController::validateEmbedUrl($url)['valid'],'unsafe or unsupported Archive URL is rejected: '.$url);

$pdfViewer='https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf';
$describePdf=new ReflectionMethod(IndexController::class,'describePdfViewer');
multimediaCheck($describePdf->invoke(null,$pdfViewer,'example.omeka.net')['valid'],'supported PdfEmbed viewer extracts an original PDF URL');
foreach ([
    'https://evil.example/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fevil.example%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'http://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf&download=1',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf&file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fother.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.jpg',
    'https://example.omeka.net:443/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://user@example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/other/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2F%252e%252e%2Fsynthetic-document.pdf',
] as $url) multimediaCheck(!$describePdf->invoke(null,$url,'example.omeka.net')['valid'],'unsafe PdfEmbed URL is rejected');

$record=pdfRecord();
[$controller]=multimediaController([[1901,'https://example.omeka.net/files/original/synthetic-document.pdf','application/pdf']],[$record]);
[$preview,$plan]=multimediaPlan($controller);
multimediaCheck(count($preview['blocks'][0]['attachments'])===1 && $preview['blocks'][0]['attachments'][0]['type']==='pdf','PDF viewer is extracted as a PDF attachment');
multimediaCheck($preview['embeds'] && count($preview['embeds'])===1 && $preview['embeds'][0]['provider']==='Internet Archive video','Internet Archive video remains a separately detected external embed');
multimediaCheck(!str_contains($preview['blocks'][0]['html'],'PdfEmbed') && !str_contains($preview['blocks'][0]['html'],'synthetic-document.pdf'),'obsolete viewer URL and document URL are omitted from extracted preview HTML');
multimediaCheck($plan['requires_embed_review'],'Internet Archive video requires administrator approval');
$mediaBlocks=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='media'));
multimediaCheck(count($mediaBlocks)===1 && $mediaBlocks[0]['o:attachment'][0]['o:media']['o:id']===1901,'native Omeka media attachment uses the exact local PDF');
multimediaCheck($mediaBlocks[0]['o:attachment'][0]['o:caption']==='Synthetic document caption and attribution.','PDF caption and attribution are attached to the PDF occurrence');
multimediaCheck($plan['media_resolutions'][0]['type']==='pdf' && $plan['media_resolutions'][0]['method']==='Exact Classic PDF file source match','PDF resolution diagnostics identify the media type and exact match');
$html=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$plan['blocks']));
multimediaCheck(str_contains($html,'https://archive.org/embed/synthetic-video-identifier') && str_contains($html,'Open Synthetic Internet Archive video'),'video uses a descriptive external link fallback');
multimediaCheck(str_contains($html,'Synthetic video caption.'),'video caption is preserved with its individual media occurrence');
multimediaCheck(str_contains($html,'Synthetic multimedia narrative remains in source order.'),'narrative content is preserved alongside attachments');
multimediaCheck(!preg_match('~<iframe\b|pdf-embed-js|PdfEmbed~i',$html),'neither PDF viewer nor arbitrary iframe is migrated');

$signedHtml=str_replace(
    'files%2Foriginal%2Fsynthetic-document.pdf',
    'files%2Foriginal%2Fsynthetic-document.pdf%3Fsignature%3Dsynthetic-expiring-token',
    file_get_contents(__DIR__.'/fixtures/pdf-archive-media.html')
);
[$signedController]=multimediaController([[1901,'https://example.omeka.net/files/original/synthetic-document.pdf','application/pdf']],[$record]);
[$signedPreview,$signedPlan]=multimediaPlan($signedController,$signedHtml);
multimediaCheck($signedPlan['media_resolutions'][0]['media_id']===1901,'temporary PDF signing query is ignored only for exact matching existing local media');
multimediaCheck(!str_contains(json_encode($signedPreview),'synthetic-expiring-token'),'temporary PDF credentials are not exposed in preview output');

[$videoOnlyController]=multimediaController([],[]);
$videoOnly=$videoOnlyController;
$videoOnly->html='<h1>Video only</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><iframe title="Synthetic Internet Archive video" src="https://archive.org/embed/synthetic-video-identifier"></iframe><p>Video-only narrative.</p></div></div>';
$videoPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($videoOnly,'example.omeka.net','/exhibits/show/synthetic/video','https://example.omeka.net');
$videoPlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($videoOnly,$videoPreview);
multimediaCheck(!array_filter($videoPlan['blocks'],fn($block)=>$block['o:layout']==='media'),'valid video-only file-text blocks do not create an empty Omeka media block');
multimediaCheck(str_contains(implode(' ',array_column(array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']:['html'=>''],$videoPlan['blocks']),'html')),'Video-only narrative.'),'file-text blocks with a valid external video and no images are supported');
$timelineOnly=$videoOnly;
$timelineOnly->html='<h1>Timeline only</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><iframe title="Synthetic timeline" src="https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID"></iframe><p>Timeline-only narrative.</p></div></div>';
$timelinePreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($timelineOnly,'example.omeka.net','/exhibits/show/synthetic/timeline','https://example.omeka.net');
$timelinePlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($timelineOnly,$timelinePreview);
multimediaCheck($timelinePlan['requires_embed_review'] && !array_filter($timelinePlan['blocks'],fn($block)=>$block['o:layout']==='media'),'TimelineJS-only file-text content retains the reviewed fallback without an empty media block');
$orderedVideos=$videoOnly;
$orderedVideos->html='<h1>Ordered videos</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><iframe title="First video" src="https://archive.org/embed/synthetic-first-video"></iframe><div class="exhibit-item-caption">First video caption.</div><iframe title="Second video" src="https://archive.org/embed/synthetic-second-video"></iframe><div class="exhibit-item-caption">Second video caption.</div><p>Ordered video narrative.</p></div></div>';
$orderedPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($orderedVideos,'example.omeka.net','/exhibits/show/synthetic/ordered','https://example.omeka.net');
$orderedPlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($orderedVideos,$orderedPreview);
$orderedHtml=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$orderedPlan['blocks']));
multimediaCheck(strpos($orderedHtml,'synthetic-first-video')<strpos($orderedHtml,'synthetic-second-video'),'multiple external video fallbacks retain source order');
multimediaCheck(strpos($orderedHtml,'First video caption.')<strpos($orderedHtml,'Second video caption.'),'individual video captions retain source order');

[$wrongMimeController]=multimediaController([[1901,'https://example.omeka.net/files/original/synthetic-document.pdf','application/pdf']],[pdfRecord('image/jpeg')]);
multimediaFailure(fn()=>multimediaPlan($wrongMimeController),'missing','non-PDF Classic MIME type blocks PDF matching');
[$wrongLocalController]=multimediaController([[1901,'https://example.omeka.net/files/original/synthetic-document.pdf','image/jpeg']],[$record]);
multimediaFailure(fn()=>multimediaPlan($wrongLocalController),'missing','non-PDF local Omeka media cannot satisfy a PDF attachment');
[$missingController]=multimediaController([[1901,'https://example.omeka.net/files/original/other.pdf','application/pdf']],[]);
multimediaFailure(fn()=>multimediaPlan($missingController),'missing','unresolved PDF attachment is blocked rather than guessed');
[$wrongOwnerController]=multimediaController([[1901,'https://example.omeka.net/files/original/synthetic-document.pdf','application/pdf']],[pdfRecord('application/pdf','synthetic-document.pdf','https://example.omeka.net/files/original/synthetic-document.pdf',99)]);
multimediaFailure(fn()=>multimediaPlan($wrongOwnerController),'missing','incorrect Classic file item ownership blocks PDF matching');
[$ambiguousController]=multimediaController([
    [1901,'https://example.omeka.net/files/original/synthetic-document.pdf','application/pdf'],
    [1902,'https://example.omeka.net/files/original/synthetic-document.pdf','application/pdf'],
],[$record]);
multimediaFailure(fn()=>multimediaPlan($ambiguousController),'ambiguous','ambiguous existing PDF media is blocked');
$wrongOwnerItem=new MultimediaItem(999);
$ownerMismatch=new MultimediaMedia(1901,'https://example.omeka.net/files/original/synthetic-document.pdf',$wrongOwnerItem,'application/pdf');
$mappedItem=new MultimediaItem(700); $mappedItem->setMedia([$ownerMismatch]);
$ownerController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi($mappedItem)); $ownerController->records=[$record];
$ownerBlocked=false;
try { multimediaPlan($ownerController); }
catch (RuntimeException $e) { $ownerBlocked=str_contains($e->getMessage(),'ownership'); }
multimediaCheck($ownerBlocked,'media ownership mismatch blocks PDF resolution');

$standaloneController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$standaloneController->html='<h1>Standalone PDF</h1><div id="exhibit-blocks"><div class="exhibit-block layout-text"><p>Narrative.</p></div><iframe title="Standalone PDF" src="'.$pdfViewer.'"></iframe></div>';
$standalonePreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($standaloneController,'example.omeka.net','/exhibits/show/synthetic/standalone','https://example.omeka.net');
multimediaCheck(count($standalonePreview['standalone_attachments'])===1,'standalone PdfEmbed viewer is reported rather than silently discarded');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($standaloneController,$standalonePreview);
    throw new RuntimeException('FAIL: standalone PDF import was not blocked');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'outside a recognized content block'),'standalone PDF without safe item/caption association blocks import');
}

$unsupportedController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$unsupportedController->html='<h1>Unsupported media</h1><div id="exhibit-blocks"><div class="exhibit-block layout-text"><p>Narrative remains in source.</p><video controls><source src="https://media.example.invalid/synthetic.mp4" type="video/mp4"></video></div></div>';
$unsupportedPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($unsupportedController,'example.omeka.net','/exhibits/show/synthetic/unsupported','https://example.omeka.net');
multimediaCheck($unsupportedPreview['blocks'][0]['unsupported_media'][0]['type']==='video','unsupported HTML5 media is classified in preflight');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($unsupportedController,$unsupportedPreview);
    throw new RuntimeException('FAIL: unsupported media import was not blocked');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'Unsupported VIDEO attachment'),'unsupported multimedia loss is reported and blocks creation');
}

echo "Multimedia attachment tests passed\n";
}
