<?php
namespace Laminas\Mvc\Controller { class AbstractActionController {} }
namespace Laminas\View\Model { class ViewModel {
    public $data;
    public function __construct($data) { $this->data=$data; }
    public function setTemplate($template) {}
} }
namespace Laminas\Session { class Container {
    public static $values=[];
    public function __construct($name) {}
    public function __get($key) { return self::$values[$key]??null; }
    public function __set($key,$value) { self::$values[$key]=$value; }
    public function __unset($key) { unset(self::$values[$key]); }
} }
namespace Omeka\Module { class Manager { const STATE_ACTIVE='active'; } }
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
    public $localPdfCandidates=[];
    public $pdfMappings=[];
    public $itemMappings=null;
    public $itemMappingsById=null;
    public $queries=[];
    public $conflict=false;
    public function fetchAllAssociative($sql,$params) {
        $this->queries[]=[$sql,$params];
        if (str_contains($sql,'FROM media m')) return $this->localPdfCandidates;
        if (str_contains($sql,'r.item_id = ?')) return $this->pdfMappings;
        if (str_contains($sql,'remote_type = ?')) {
            if ($this->itemMappingsById!==null) return $this->itemMappingsById[end($params)]??[];
            return $this->itemMappings ?? [['item_id'=>700]];
        }
        return [['item_id'=>700]];
    }
    public function fetchOne($sql,$params) { return $this->conflict ? 42 : false; }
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
    public function hasThumbnails() { return true; }
}
class MissingThumbMedia extends MultimediaMedia {
    public function hasThumbnails() { return false; }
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
class MismatchedMapApi {
    public function read($type,$id) {
        return new MultimediaResponse(new MultimediaItem(701));
    }
}
class MapFixtureApi {
    public $items=[];
    public function read($type,$id) {
        if ($type!=='items' || !isset($this->items[$id])) throw new RuntimeException('Unexpected local map item lookup.');
        return new MultimediaResponse($this->items[$id]);
    }
}
class MapFixtureManager {
    public $state='active';
    public $version='2.4.1';
    public $codeVersion='2.4.1';
    public $installed=true;
    public function getModule($name) { return $name==='Mapping' && $this->installed ? $this : false; }
    public function getState() { return $this->state; }
    public function getDb($key) { return $key==='version' ? $this->version : null; }
    public function getIni($key) { return $key==='version' ? $this->codeVersion : null; }
}
class MultimediaController extends IndexController {
    public $html;
    public $records=[];
    public $recordsByItem=null;
    public $queries=[];
    public $rateLimited=false;
    public $apiFailure=false;
    protected function document($host,$path,&$resolvedPath=null) {
        $resolvedPath=$path;
        $doc=new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">'.$this->html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        return $doc;
    }
    protected function fileApiPage($host,$path) {
        $this->queries[]=$path;
        if ($this->rateLimited) throw new \ExpressExhibitImporter\Controller\SourceRateLimitException('HTTP 429');
        if ($this->apiFailure) throw new RuntimeException('Synthetic API failure.');
        if ($this->recordsByItem!==null) {
            parse_str((string)parse_url($path,PHP_URL_QUERY),$query);
            return $this->recordsByItem[(int)$query['item']]??[];
        }
        return $this->records;
    }
}
class MultimediaBatchController extends MultimediaController {
    public $pages=[];
    protected function document($host,$path,&$resolvedPath=null) {
        $resolvedPath=$path;
        if (!isset($this->pages[$path])) throw new RuntimeException('Unexpected synthetic page.');
        $doc=new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">'.$this->pages[$path],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        return $doc;
    }
}
class BatchActionParams {
    public $query=[];
    public $post=[];
    public function fromQuery($key,$default=null) { return $this->query[$key]??$default; }
    public function fromPost($key,$default=null) { return $this->post[$key]??$default; }
}
class BatchActionController extends MultimediaBatchController {
    public $input;
    public $isPost=false;
    public function params() { return $this->input; }
    public function getRequest() { return new class($this->isPost) {
        private $post;
        public function __construct($post) { $this->post=$post; }
        public function isPost() { return $this->post; }
    }; }
}
class TransportBatchActionController extends IndexController {
    public $input;
    public $isPost=false;
    public $pages=[];
    public $requests=[];
    public $rateLimitedPath=null;
    public function params() { return $this->input; }
    public function getRequest() { return new class($this->isPost) {
        private $post;
        public function __construct($post) { $this->post=$post; }
        public function isPost() { return $this->post; }
    }; }
    protected function sourceFetch($host,$path) {
        return self::fetchSource($host,$path,fn($host)=>'93.184.216.34',function($host,$path,$ip) {
            $this->requests[]=$path;
            if ($path===$this->rateLimitedPath) return ['status'=>429,'body'=>'','retry_after'=>'120'];
            if (str_starts_with($path,'/api/files?')) return ['status'=>200,'body'=>'[]'];
            if (!isset($this->pages[$path])) throw new RuntimeException('Unexpected synthetic request: '.$path);
            return ['status'=>200,'body'=>$this->pages[$path]];
        });
    }
}
class BatchActionApi extends MultimediaApi {
    public $created=[];
    public function search($type) { return new MultimediaResponse([$this->site()]); }
    public function read($type,$id) {
        if ($type==='sites') return new MultimediaResponse($this->site());
        return parent::read($type,$id);
    }
    public function create($type,$data) {
        $this->created[]=$data;
        return new MultimediaResponse(new class { public function id() { return 100; } });
    }
    private function site() { return new class {
        public function isPublic() { return false; }
        public function id() { return 1; }
        public function title() { return 'Private site'; }
    }; }
}
class BatchViewRenderer {
    public function escapeHtml($value) { return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    public function url($route,$params=[]) { return '/admin'; }
    public function pageTitle($title) { return $this->escapeHtml($title); }
    public function render($data) {
        extract($data);
        ob_start();
        include __DIR__.'/../view/express-exhibit-importer/admin/index/index.phtml';
        return ob_get_clean();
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
function directPdfController($sourceUrl,array $localRows,array $mappingRows,array $remoteFiles,array $localMedia) {
    $item=new MultimediaItem(700);
    $media=[];
    foreach ($localMedia as [$id,$source,$mime]) $media[]=new MultimediaMedia($id,$source,$item,$mime);
    $item->setMedia($media);
    $database=new MultimediaDatabase();
    $database->localPdfCandidates=$localRows;
    $database->pdfMappings=$mappingRows;
    $controller=new MultimediaController($database,new MultimediaApi($item));
    $controller->records=$remoteFiles;
    $controller->html='<h1>Direct synthetic PDF</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><div class="exhibit-items left"><div class="exhibit-item"><iframe title="Direct synthetic PDF" src="'.htmlspecialchars($sourceUrl,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"></iframe><div class="exhibit-item-caption">Direct PDF caption and attribution.</div></div><div class="exhibit-item"><iframe title="Synthetic Internet Archive video" src="https://archive.org/embed/synthetic-mixed-video"></iframe><div class="exhibit-item-caption">Mixed video caption.</div></div></div><p>Mixed PDF/video narrative in source order.</p></div></div>';
    return [$controller,$item,$database];
}
function multimediaPlan($controller,$html=null) {
    if ($html!==null) $controller->html=$html;
    elseif (empty($controller->html)) $controller->html=file_get_contents(__DIR__.'/fixtures/pdf-archive-media.html');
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
$localizedViewer=str_replace('.pdf','.pdf#locale=fr-FR',$pdfViewer);
multimediaCheck($describePdf->invoke(null,$localizedViewer,'example.omeka.net')['valid'],'PdfEmbed locale fragment is allowed without changing the PDF source identity');
foreach ([
    'https://evil.example/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'http://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf&download=1',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf&file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fother.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.jpg',
    'https://example.omeka.net:443/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://user@example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/other/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=%2Ffiles%2Foriginal%2Fsynthetic-document.pdf',
    'https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.omeka.net%2Ffiles%2Foriginal%2F%252e%252e%2Fsynthetic-document.pdf',
] as $url) multimediaCheck(!$describePdf->invoke(null,$url,'example.omeka.net')['valid'],'unsafe PdfEmbed URL is rejected: '.$url);
$externalPdfViewer='https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fstorage.example.invalid%2Fhistoric%2Fproposal.pdf';
multimediaCheck($describePdf->invoke(null,$externalPdfViewer,'example.omeka.net')['valid'],'approved local PDF viewer may reference a historical external PDF URL without fetching it');
$describePdfEmbed=new ReflectionMethod(IndexController::class,'describePdfEmbed');
$pdfPageUrl='https://example.omeka.net/exhibits/show/synthetic/proposal';
$protocolRelativePdf='//storage.example.invalid/historic/path/original-proposal.pdf?X-Amz-Signature=synthetic-secret&X-Amz-Date=synthetic-date#page=3';
$normalizedProtocolRelative=$describePdfEmbed->invoke(null,$protocolRelativePdf,'example.omeka.net',$pdfPageUrl);
multimediaCheck($normalizedProtocolRelative['valid'] && $normalizedProtocolRelative['source_identity']==='https://storage.example.invalid/historic/path/original-proposal.pdf','protocol-relative direct PDF URLs normalize to HTTPS, omit temporary signing data, and strip a safe page fragment');
$relativePdf=$describePdfEmbed->invoke(null,'/files/original/synthetic-document.pdf','example.omeka.net',$pdfPageUrl);
multimediaCheck($relativePdf['valid'] && $relativePdf['source_identity']==='https://example.omeka.net/files/original/synthetic-document.pdf','root-relative direct PDF URLs resolve against the selected HTTPS source host');
$sameOriginPdf='https://example.omeka.net/files/original/synthetic-document.pdf';
$sameOriginRow=['media_id'=>1905,'item_id'=>700,'source'=>$sameOriginPdf,'media_type'=>'application/pdf'];
[$relativeController]=directPdfController('/files/original/synthetic-document.pdf',[$sameOriginRow],[['remote_id'=>42]],[pdfRecord('application/pdf',$sameOriginPdf,$sameOriginPdf,42,909)],[[1905,$sameOriginPdf,'application/pdf']]);
[,$relativePlan]=multimediaPlan($relativeController);
multimediaCheck($relativePlan['media_resolutions'][0]['media_id']===1905,'root-relative direct PDF references resolve and match existing source-host Omeka media');
$pageRelativePdf=$describePdfEmbed->invoke(null,'../../files/original/synthetic-document.pdf','example.omeka.net',$pdfPageUrl);
multimediaCheck(!$pageRelativePdf['valid'] && $pageRelativePdf['candidate'] && str_contains($pageRelativePdf['reason'],'could not be safely resolved'),'path traversal in relative PDF references is diagnosed and rejected');
$portPdf=$describePdfEmbed->invoke(null,'https://storage.example.invalid:8443/historic/proposal.pdf','example.omeka.net',$pdfPageUrl);
multimediaCheck(!$portPdf['valid'] && str_contains($portPdf['reason'],'Explicit ports'),'explicit PDF source ports remain rejected with a stage-specific diagnostic');
$badFragmentPdf=$describePdfEmbed->invoke(null,'https://storage.example.invalid/historic/proposal.pdf#javascript:alert(1)','example.omeka.net',$pdfPageUrl);
multimediaCheck(!$badFragmentPdf['valid'] && $badFragmentPdf['stage']==='fragment validation','nonstandard PDF fragments are not accepted');
$doubleEncodedViewer='https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file='.rawurlencode(rawurlencode('https://storage.example.invalid/historic/proposal.pdf'));
$doubleEncodedPdf=$describePdfEmbed->invoke(null,$doubleEncodedViewer,'example.omeka.net',$pdfPageUrl);
multimediaCheck(!$doubleEncodedPdf['valid'] && $doubleEncodedPdf['candidate'] && $doubleEncodedPdf['stage']==='PDF viewer file parameter','nested double-encoded viewer URLs are rejected at the viewer-parameter stage');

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
multimediaCheck($plan['media_resolutions'][0]['type']==='pdf' && $plan['media_resolutions'][0]['method']==='Exact embedded PDF URL match via Classic file metadata','PDF resolution diagnostics identify the media type and exact match');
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

$historicalPdf='https://storage.example.invalid/historic/path/original-proposal.pdf';
$cloudFront='https://d1234567890.cloudfront.net/current-storage-name.pdf';
$historicalRecord=pdfRecord('application/pdf',$historicalPdf,$cloudFront,42,902);
$historicalLocalRow=['media_id'=>1903,'item_id'=>700,'source'=>$historicalPdf,'media_type'=>'application/pdf'];
[$directController]=directPdfController(
    $historicalPdf,
    [$historicalLocalRow],
    [['remote_id'=>42]],
    [$historicalRecord],
    [[1903,$historicalPdf,'application/pdf']]
);
[$directPreview,$directPlan]=multimediaPlan($directController);
[$limitedPdf,$limitedPdfItem]=directPdfController($historicalPdf,[$historicalLocalRow],[['remote_id'=>42]],[$historicalRecord],[[1903,$historicalPdf,'application/pdf']]);
$limitedPdf->rateLimited=true;
foreach ([
    fn()=>(new ReflectionMethod(IndexController::class,'resolvePdfMedia'))->invoke($limitedPdf,'example.omeka.net',42,$historicalPdf,$limitedPdfItem),
    fn()=>multimediaPlan($limitedPdf),
] as $attempt) {
    try { $attempt(); throw new RuntimeException('Expected PDF rate limit'); }
    catch (\ExpressExhibitImporter\Controller\SourceRateLimitException $e) { multimediaCheck(str_contains($e->getMessage(),'429'),'PDF media resolution preserves the rate-limit failure'); }
}
$protocolRelativeRecord=pdfRecord('application/pdf',$historicalPdf,'https://d1234567890.cloudfront.net/current-storage-name.pdf',42,908);
[$protocolRelativeController]=directPdfController($protocolRelativePdf,[$historicalLocalRow],[['remote_id'=>42]],[$protocolRelativeRecord],[[1903,$historicalPdf,'application/pdf']]);
[$protocolRelativePreview,$protocolRelativePlan]=multimediaPlan($protocolRelativeController);
multimediaCheck($protocolRelativePreview['blocks'][0]['attachments'][0]['type']==='pdf' && $protocolRelativePlan['media_resolutions'][0]['media_id']===1903 && count($protocolRelativeController->queries)===1,'protocol-relative direct PDF extraction reaches exact mapped-file resolution during preflight');
$directMedia=array_values(array_filter($directPlan['blocks'],fn($block)=>$block['o:layout']==='media'));
multimediaCheck(count($directPreview['blocks'][0]['attachments'])===1 && $directPreview['blocks'][0]['attachments'][0]['id']===null,'direct PDF URL is recognized without an explicit item link');
multimediaCheck($directMedia[0]['o:attachment'][0]['o:item']['o:id']===700 && $directMedia[0]['o:attachment'][0]['o:media']['o:id']===1903,'historical direct PDF source resolves through mapped existing local media');
multimediaCheck($directPlan['media_resolutions'][0]===['type'=>'pdf','remote_item_id'=>42,'local_item_id'=>700,'media_id'=>1903,'method'=>'Exact embedded PDF URL match via Classic original_filename'],'direct PDF resolution records source item, local item, media, and exact matching method');
multimediaCheck($directController->queries===['/api/files?item=42&page=1&per_page=50'],'PDF resolution uses only the validated source Files API transport and never fetches the external PDF URL');
multimediaCheck($directMedia[0]['o:attachment'][0]['o:caption']==='Direct PDF caption and attribution.','direct PDF caption remains associated with the native media attachment');
$directHtml=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$directPlan['blocks']));
multimediaCheck(str_contains($directHtml,'https://archive.org/embed/synthetic-mixed-video') && str_contains($directHtml,'Mixed video caption.') && str_contains($directHtml,'Mixed PDF/video narrative in source order.'),'mixed direct PDF, Internet Archive video, captions, and narrative are preserved without unresolved multimedia errors');
multimediaCheck(!str_contains($directHtml,'historic/path/original-proposal.pdf') && !str_contains($directHtml,'cloudfront.net'),'historical or expiring PDF URLs are never emitted in page HTML');
$credentialBearingHtml='<h1>Entity encoded synthetic PDF</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><div class="exhibit-items"><div class="exhibit-item"><iframe title="Historical proposal" src="//storage.example.invalid/historic/path/original-proposal.pdf?X-Amz-Signature=synthetic-secret&amp;X-Amz-Date=synthetic-date#page=3"></iframe><div class="exhibit-item-caption">Entity encoded caption.</div></div></div><p>Entity encoded narrative.</p></div></div>';
[$entityController]=directPdfController($historicalPdf,[$historicalLocalRow],[['remote_id'=>42]],[$historicalRecord],[[1903,$historicalPdf,'application/pdf']]);
[$entityPreview,$entityPlan]=multimediaPlan($entityController,$credentialBearingHtml);
multimediaCheck($entityPreview['blocks'][0]['attachments'][0]['type']==='pdf' && $entityPlan['media_resolutions'][0]['media_id']===1903,'DOM-decoded HTML entities and nested signed query values do not prevent exact direct PDF resolution');
multimediaCheck(!str_contains(json_encode($entityPreview),'synthetic-secret') && !str_contains(json_encode($entityPlan),'synthetic-secret'),'PDF signing credentials are absent from preview and planned output');
$fileUrlsMatch=pdfRecord('application/pdf','legacy-upload-label',$cloudFront,42,905);
$fileUrlsMatch['file_urls']['original']=$historicalPdf;
[$fileUrlsController]=directPdfController($historicalPdf,[$historicalLocalRow],[['remote_id'=>42]],[$fileUrlsMatch],[[1903,$historicalPdf,'application/pdf']]);
[, $fileUrlsPlan]=multimediaPlan($fileUrlsController);
multimediaCheck(str_contains($fileUrlsPlan['media_resolutions'][0]['method'],'file_urls.original'),'exact Classic file_urls.original identity resolves even when original_filename is not a URL');
$viewerWithoutItemLink='https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file='.rawurlencode($historicalPdf);
[$viewerController]=directPdfController($historicalPdf,[$historicalLocalRow],[['remote_id'=>42]],[$historicalRecord],[[1903,$historicalPdf,'application/pdf']]);
$viewerController->html='<h1>Viewer without item link</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><iframe title="Historical proposal" src="'.htmlspecialchars($viewerWithoutItemLink,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"></iframe><div class="exhibit-item-caption">Viewer PDF caption.</div><p>Viewer PDF narrative.</p></div></div>';
[$viewerPreview,$viewerPlan]=multimediaPlan($viewerController);
multimediaCheck($viewerPreview['blocks'][0]['attachments'][0]['id']===null && $viewerPlan['media_resolutions'][0]['media_id']===1903,'PdfEmbed viewer without an explicit item link resolves the exact existing local PDF');

$titlePdf='https://synthetic-bucket.s3.amazonaws.com/historical/proposal.pdf';
$viewerPdf='https://synthetic.cloudfront.net/files/current.pdf';
$titleRow=['media_id'=>1906,'item_id'=>700,'source'=>$titlePdf,'media_type'=>'application/pdf'];
$titleRecord=pdfRecord('application/pdf',$titlePdf,$viewerPdf,42,910);
$titleFixture=file_get_contents(__DIR__.'/fixtures/pdf-viewer-historical-title.html');
[$titleController,,$titleDatabase]=directPdfController($viewerPdf,[$titleRow],[['remote_id'=>42]],[$titleRecord],[[1906,$titlePdf,'application/pdf']]);
[$titlePreview,$titlePlan]=multimediaPlan($titleController,$titleFixture);
multimediaCheck($titlePreview['blocks'][0]['attachments'][0]['historical_source']===$titlePdf && $titlePreview['blocks'][0]['attachments'][0]['src']===$viewerPdf,'relative viewer extracts the historical title and decoded current PDF identities');
multimediaCheck($titlePlan['media_resolutions'][0]===['type'=>'pdf','remote_item_id'=>42,'local_item_id'=>700,'media_id'=>1906,'method'=>'Exact historical title and viewer URL match via Classic original_filename and file_urls.original'],'historical title and current viewer identities select the native local PDF');
multimediaCheck($titleController->queries===['/api/files?item=42&page=1&per_page=50'],'title matching queries only the mapped item Files API and never fetches either PDF');
$mappingQueries=array_values(array_filter($titleDatabase->queries,fn($query)=>str_contains($query[0],'r.item_id = ?')));
multimediaCheck(count($mappingQueries)===1 && $mappingQueries[0][1]===[700,'https://example.omeka.net/api','https://example.omeka.net/api/','item'],'historical title mapping lookup is restricted to the selected source endpoint and local parent');
multimediaCheck(!str_contains(json_encode($titlePreview),'synthetic-secret') && !str_contains(json_encode($titlePlan),'synthetic-secret') && !str_contains(json_encode($titlePreview),'synthetic-key'),'signed viewer credentials never appear in preview or output');
$titleMedia=array_values(array_filter($titlePlan['blocks'],fn($block)=>$block['o:layout']==='media'));
multimediaCheck($titleMedia[0]['o:attachment'][0]['o:caption']==='Synthetic PDF caption and attribution.','historical title matching preserves the caption');
$batchItem=new MultimediaItem(700);
$batchItem->setMedia([new MultimediaMedia(1906,$titlePdf,$batchItem,'application/pdf')]);
$batchDatabase=new MultimediaDatabase();
$batchDatabase->localPdfCandidates=[$titleRow];
$batchDatabase->pdfMappings=[['remote_id'=>42]];
$batchController=new MultimediaBatchController($batchDatabase,new MultimediaApi($batchItem));
$batchController->records=[$titleRecord];
$batchController->pages=[
    '/exhibits/show/synthetic'=>'<h1>Synthetic exhibit</h1><div id="content"><p>Exhibit introduction.</p><a href="/exhibits/show/synthetic/proposal">Proposal</a></div>',
    '/exhibits/show/synthetic/proposal'=>$titleFixture,
];
$batchPlan=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($batchController,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
multimediaCheck(!$batchPlan['blocked'] && $batchPlan['rows'][1]['media_resolutions'][0]['media_id']===1906,'batch preflight resolves the historical-title viewer to the existing native PDF');

$titleCases=[
    ['missing historical metadata',[pdfRecord('application/pdf','proposal.pdf',$viewerPdf,42,911)],'missing'],
    ['different viewer metadata',[pdfRecord('application/pdf',$titlePdf,'https://synthetic.cloudfront.net/files/other.pdf',42,912)],'missing'],
    ['identities on separate files',[pdfRecord('application/pdf',$titlePdf,'https://synthetic.cloudfront.net/files/other.pdf',42,913),pdfRecord('application/pdf','other.pdf',$viewerPdf,42,914)],'missing'],
    ['ambiguous historical identity',[$titleRecord,pdfRecord('application/pdf',$titlePdf,'https://synthetic.cloudfront.net/files/other.pdf',42,915)],'ambiguous'],
    ['ambiguous viewer identity',[$titleRecord,pdfRecord('application/pdf','other.pdf',$viewerPdf,42,916)],'ambiguous'],
    ['incorrect remote MIME',[pdfRecord('image/jpeg',$titlePdf,$viewerPdf,42,917)],'missing'],
    ['incorrect remote ownership',[pdfRecord('application/pdf',$titlePdf,$viewerPdf,99,918)],'missing'],
];
$conflictingOriginals=$titleRecord;
$conflictingOriginals['file_urls']['original']=[$viewerPdf,'https://synthetic.cloudfront.net/files/other.pdf'];
$titleCases[]=['conflicting original URLs on one file',[$conflictingOriginals],'ambiguous'];
foreach ($titleCases as [$label,$records,$status]) {
    [$caseController]=directPdfController($viewerPdf,[$titleRow],[['remote_id'=>42]],$records,[[1906,$titlePdf,'application/pdf']]);
    multimediaFailure(fn()=>multimediaPlan($caseController,$titleFixture),$status,'historical title matching blocks '.$label);
}
[$titleMissingMapping]=directPdfController($viewerPdf,[$titleRow],[],[$titleRecord],[[1906,$titlePdf,'application/pdf']]);
multimediaFailure(fn()=>multimediaPlan($titleMissingMapping,$titleFixture),'missing','historical title matching requires a source-endpoint mapping');
multimediaCheck($titleMissingMapping->queries===[],'missing mapping prevents remote file lookups');
[$titleAmbiguousMapping]=directPdfController($viewerPdf,[$titleRow],[['remote_id'=>42],['remote_id'=>43]],[$titleRecord],[[1906,$titlePdf,'application/pdf']]);
multimediaFailure(fn()=>multimediaPlan($titleAmbiguousMapping,$titleFixture),'ambiguous','historical title matching requires a unique source-endpoint mapping');
[$titleAmbiguousLocal]=directPdfController($viewerPdf,[$titleRow,['media_id'=>1907,'item_id'=>701,'source'=>$titlePdf,'media_type'=>'application/pdf']],[['remote_id'=>42]],[$titleRecord],[[1906,$titlePdf,'application/pdf']]);
multimediaFailure(fn()=>multimediaPlan($titleAmbiguousLocal,$titleFixture),'ambiguous','historical title matching requires a unique local PDF source');
[$titleBadMime]=directPdfController($viewerPdf,[array_merge($titleRow,['media_type'=>'image/jpeg'])],[['remote_id'=>42]],[$titleRecord],[[1906,$titlePdf,'image/jpeg']]);
multimediaFailure(fn()=>multimediaPlan($titleBadMime,$titleFixture),'missing','historical title matching requires local PDF MIME');
[$titleBadOwner,$titleItem]=directPdfController($viewerPdf,[$titleRow],[['remote_id'=>42]],[$titleRecord],[[1906,$titlePdf,'application/pdf']]);
$titleItem->setMedia([new MultimediaMedia(1906,$titlePdf,new MultimediaItem(999),'application/pdf')]);
try {
    multimediaPlan($titleBadOwner,$titleFixture);
    throw new RuntimeException('FAIL: wrong local owner was accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'ownership'),'historical title matching verifies local media ownership');
}
[$titleLinkedMismatch]=directPdfController($viewerPdf,[$titleRow],[['remote_id'=>42]],[$titleRecord],[[1906,$titlePdf,'application/pdf']]);
$mismatchedItemFixture=str_replace('<iframe title=','<a href="/items/show/43">Other item</a><iframe title=',$titleFixture);
multimediaFailure(fn()=>multimediaPlan($titleLinkedMismatch,$mismatchedItemFixture),'missing','an item link contradicting the historical source mapping blocks matching');
[$badTitleController]=directPdfController($viewerPdf,[$titleRow],[['remote_id'=>42]],[$titleRecord],[[1906,$titlePdf,'application/pdf']]);
$badTitleFixture=str_replace($titlePdf,'https://user:synthetic-secret@synthetic-bucket.s3.amazonaws.com/historical/proposal.pdf',$titleFixture);
try {
    multimediaPlan($badTitleController,$badTitleFixture);
    throw new RuntimeException('FAIL: unsafe historical title was accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'invalid historical source URL') && !str_contains($e->getMessage(),'synthetic-secret'),'invalid title is blocked without disclosing credentials');
}
multimediaCheck(!$describePdfEmbed->invoke(null,'https://user:synthetic-secret@synthetic.cloudfront.net/files/current.pdf#page=2','example.omeka.net',$pdfPageUrl)['valid'],'fragment normalization cannot discard URL credentials');

[$wrongEndpointController]=directPdfController($historicalPdf,[$historicalLocalRow],[],[$historicalRecord],[[1903,$historicalPdf,'application/pdf']]);
try {
    multimediaPlan($wrongEndpointController);
    throw new RuntimeException('FAIL: wrong source endpoint mapping was accepted');
} catch (MediaResolutionException $e) {
    multimediaCheck($e->status==='missing' && str_contains($e->getMessage(),'selected source endpoint'),'mapping from a different Classic Importer endpoint is not used');
}
$ambiguousLocalRow=['media_id'=>1904,'item_id'=>701,'source'=>$historicalPdf,'media_type'=>'application/pdf'];
[$ambiguousDirectController]=directPdfController($historicalPdf,[$historicalLocalRow,$ambiguousLocalRow],[['remote_id'=>42]],[$historicalRecord],[[1903,$historicalPdf,'application/pdf']]);
multimediaFailure(fn()=>multimediaPlan($ambiguousDirectController),'ambiguous','multiple exact local source matches block direct PDF resolution');
$ambiguousRemote=pdfRecord('application/pdf',$historicalPdf,$cloudFront,42,903);
[$ambiguousRemoteController]=directPdfController($historicalPdf,[$historicalLocalRow],[['remote_id'=>42]],[$historicalRecord,$ambiguousRemote],[[1903,$historicalPdf,'application/pdf']]);
multimediaFailure(fn()=>multimediaPlan($ambiguousRemoteController),'ambiguous','multiple exact remote file identities block direct PDF resolution');
[$filenameOnlyController]=directPdfController(
    $historicalPdf,
    [$historicalLocalRow],
    [['remote_id'=>42]],
    [pdfRecord('application/pdf','original-proposal.pdf',$cloudFront,42,906)],
    [[1903,$historicalPdf,'application/pdf']]
);
multimediaFailure(fn()=>multimediaPlan($filenameOnlyController),'missing','matching basename without an exact remote URL identity is rejected');
[$badMimeDirectController]=directPdfController($historicalPdf,[$historicalLocalRow],[['remote_id'=>42]],[pdfRecord('image/jpeg',$historicalPdf,$cloudFront,42,904)],[[1903,$historicalPdf,'application/pdf']]);
multimediaFailure(fn()=>multimediaPlan($badMimeDirectController),'missing','non-PDF direct remote file metadata blocks matching');
[$badOwnerDirectController]=directPdfController($historicalPdf,[$historicalLocalRow],[['remote_id'=>42]],[pdfRecord('application/pdf',$historicalPdf,$cloudFront,99,907)],[[1903,$historicalPdf,'application/pdf']]);
multimediaFailure(fn()=>multimediaPlan($badOwnerDirectController),'missing','direct PDF remote file ownership must match the selected mapped item');
$unsupportedDirectMixed=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$unsupportedDirectMixed->html='<h1>Rejected mixed media</h1><div id="exhibit-blocks"><div class="exhibit-block layout-gallery"><div class="exhibit-items"><div class="exhibit-item"><iframe title="Ported PDF" src="https://storage.example.invalid:8443/historic/proposal.pdf?token=synthetic-secret"></iframe><div class="exhibit-item-caption">PDF caption.</div></div><div class="exhibit-item"><iframe title="Valid archive video" src="https://archive.org/embed/synthetic-video"></iframe><div class="exhibit-item-caption">Video caption.</div></div></div><p>Mixed narrative.</p></div></div>';
$mixedDiagnosticPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($unsupportedDirectMixed,'example.omeka.net','/exhibits/show/synthetic/rejected-mixed','https://example.omeka.net');
multimediaCheck(count($mixedDiagnosticPreview['blocks'][0]['images'])===0 && count($mixedDiagnosticPreview['blocks'][0]['embeds'])===2,'mixed non-image attachments are classified without requiring image elements');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($unsupportedDirectMixed,$mixedDiagnosticPreview);
    throw new RuntimeException('FAIL: unsupported mixed PDF was ignored');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'Direct PDF recognition failed at PDF source validation') && str_contains($e->getMessage(),'Explicit ports') && !str_contains($e->getMessage(),'synthetic-secret'),'mixed-media preflight reports the exact safe PDF recognition stage instead of the generic missing-image error');
}
[$videoOnlyController]=multimediaController([],[]);
$videoOnly=$videoOnlyController;
$videoOnly->html='<h1>Video only</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><iframe title="Synthetic Internet Archive video" src="https://archive.org/embed/synthetic-video-identifier"></iframe><p>Video-only narrative.</p></div></div>';
$videoPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($videoOnly,'example.omeka.net','/exhibits/show/synthetic/video','https://example.omeka.net');
$videoPlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($videoOnly,$videoPreview);
multimediaCheck(!array_filter($videoPlan['blocks'],fn($block)=>$block['o:layout']==='media'),'valid video-only file-text blocks do not create an empty Omeka media block');
multimediaCheck(str_contains(implode(' ',array_column(array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']:['html'=>''],$videoPlan['blocks']),'html')),'Video-only narrative.'),'file-text blocks with a valid external video and no images are supported');
$galleryOnly=$videoOnly;
$galleryOnly->html='<h1>Video gallery</h1><div id="exhibit-blocks"><div class="exhibit-block layout-gallery"><div class="exhibit-items gallery"><iframe title="Gallery video" src="https://archive.org/embed/synthetic-gallery-video"></iframe><div class="exhibit-item-caption">Gallery video caption.</div></div><p>Gallery video narrative.</p></div></div>';
$galleryPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($galleryOnly,'example.omeka.net','/exhibits/show/synthetic/video-gallery','https://example.omeka.net');
$galleryPlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($galleryOnly,$galleryPreview);
$galleryHtml=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$galleryPlan['blocks']));
multimediaCheck(!array_filter($galleryPlan['blocks'],fn($block)=>$block['o:layout']==='media'),'recognized Internet Archive gallery does not produce an unresolved or empty media attachment');
multimediaCheck(str_contains($galleryHtml,'Open Gallery video') && str_contains($galleryHtml,'Gallery video caption.') && str_contains($galleryHtml,'Gallery video narrative.'),'Internet Archive gallery fallback preserves caption and narrative content');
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

$attachmentless=$videoOnly;
$attachmentless->html='<h1>Text-only attachment layout</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><div class="exhibit-items left"></div><p>Text-only narrative is preserved.</p></div></div>';
$attachmentlessPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($attachmentless,'example.omeka.net','/exhibits/show/synthetic/text-only','https://example.omeka.net');
$attachmentlessPlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($attachmentless,$attachmentlessPreview);
$attachmentlessHtml=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$attachmentlessPlan['blocks']));
multimediaCheck(str_contains($attachmentlessHtml,'Text-only narrative is preserved.') && !array_filter($attachmentlessPlan['blocks'],fn($block)=>$block['o:layout']==='media'),'text-bearing file-text blocks with empty attachment containers preserve narrative without media resolution');
$emptyGallery=$videoOnly;
$emptyGallery->html='<h1>Text-only gallery layout</h1><div id="exhibit-blocks"><div class="exhibit-block layout-gallery"><div class="exhibit-items gallery"></div><p>Gallery narrative is preserved.</p></div></div>';
$emptyGalleryPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($emptyGallery,'example.omeka.net','/exhibits/show/synthetic/empty-gallery','https://example.omeka.net');
$emptyGalleryPlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($emptyGallery,$emptyGalleryPreview);
multimediaCheck(str_contains(implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$emptyGalleryPlan['blocks'])),'Gallery narrative is preserved.'),'empty gallery attachment containers do not require media');
$emptyTrailingBlock=$videoOnly;
$emptyTrailingBlock->html='<h1>Mixed blocks</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><p>Substantive narrative remains.</p></div><div class="exhibit-block layout-file-text"><div class="exhibit-items left fullsize captions-center"></div></div></div>';
$emptyTrailingPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($emptyTrailingBlock,'example.omeka.net','/exhibits/show/synthetic/empty-trailing','https://example.omeka.net');
$emptyTrailingPlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($emptyTrailingBlock,$emptyTrailingPreview);
multimediaCheck(count($emptyTrailingPlan['blocks'])===2 && count($emptyTrailingPlan['warnings'])>0 && str_contains(implode(' ',$emptyTrailingPlan['warnings']),'Block 2 (layout "exhibit-block layout-file-text"; attachment types: none detected): Empty source block was omitted'),'empty blocks after substantive blocks are omitted with block-specific diagnostics');
$videoTextVideo=$videoOnly;
$videoTextVideo->html='<h1>Video text video</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><div class="exhibit-items left fullsize captions-center"></div><p><iframe title="First video" src="https://archive.org/embed/synthetic-first"></iframe></p></div><div class="exhibit-block layout-file-text"><div class="exhibit-items left fullsize captions-center"></div><p>Intervening narrative remains.</p></div><div class="exhibit-block layout-file-text"><div class="exhibit-items left fullsize captions-center"></div><p><iframe title="Second video" src="https://archive.org/embed/synthetic-second"></iframe></p></div></div>';
$videoTextVideoPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($videoTextVideo,'example.omeka.net','/exhibits/show/synthetic/video-text-video','https://example.omeka.net');
$videoTextVideoPlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($videoTextVideo,$videoTextVideoPreview);
$videoTextVideoHtml=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$videoTextVideoPlan['blocks']));
multimediaCheck(strpos($videoTextVideoHtml,'synthetic-first')<strpos($videoTextVideoHtml,'Intervening narrative remains.') && strpos($videoTextVideoHtml,'Intervening narrative remains.')<strpos($videoTextVideoHtml,'synthetic-second'),'empty attachment containers preserve the reviewed video-text-video source sequence');
$emptyPage=$videoOnly;
$emptyPage->html='<h1>Empty page</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><div class="exhibit-items left"></div></div></div>';
$emptyPagePreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($emptyPage,'example.omeka.net','/exhibits/show/synthetic/empty','https://example.omeka.net');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($emptyPage,$emptyPagePreview);
    throw new RuntimeException('FAIL: an empty source page was accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'Block 1 (layout "exhibit-block layout-file-text"; attachment types: none detected): Empty source block was omitted') && str_contains($e->getMessage(),'No importable substantive content remains'),'attachmentless empty pages remain blocked with explicit omitted-block diagnostics');
}
$emptySourceController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$emptySourceController->html=file_get_contents(__DIR__.'/fixtures/empty-exhibit-blocks.html');
$emptySourcePreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($emptySourceController,'example.omeka.net','/exhibits/show/synthetic/bibliography','https://example.omeka.net');
$emptySourcePlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($emptySourceController,$emptySourcePreview);
multimediaCheck($emptySourcePreview['empty_source'] && $emptySourcePlan['requires_empty_page_review'] && count($emptySourcePlan['blocks'])===1 && $emptySourcePlan['blocks'][0]['o:layout']==='pageTitle','structurally empty source containers produce a title-only plan that requires explicit administrator approval');
$notActuallyEmptyController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$notActuallyEmptyController->html='<h1>Extraction failure</h1><div id="exhibit-blocks"><script>unsupported source content</script></div>';
$notActuallyEmptyPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($notActuallyEmptyController,'example.omeka.net','/exhibits/show/synthetic/not-empty','https://example.omeka.net');
multimediaCheck(!$notActuallyEmptyPreview['empty_source'],'unsupported source content is not classified as a genuinely empty exhibit container');
$outsideContentController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$outsideContentController->html='<h1>Extraction failure</h1><div id="content">Narrative outside the block container<div id="exhibit-blocks"></div></div>';
$outsideContentPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($outsideContentController,'example.omeka.net','/exhibits/show/synthetic/outside-content','https://example.omeka.net');
multimediaCheck(!$outsideContentPreview['empty_source'],'text outside an empty exhibit container is not mistaken for a genuinely empty source page');
$outsideRootController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$outsideRootController->html='<h1>Extraction failure</h1><div id="exhibit-blocks"></div><p>Unextracted narrative</p>';
$outsideRootPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($outsideRootController,'example.omeka.net','/exhibits/show/synthetic/outside-root','https://example.omeka.net');
multimediaCheck(!$outsideRootPreview['empty_source'],'content outside the recognized wrapper is not mistaken for a genuinely empty source page');
$diagnosticController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$diagnosticController->html='<h1>Signed URL review</h1><div id="exhibit-blocks"><div class="exhibit-block layout-text"><p><a href="https://assets.example.invalid/document.pdf?X-Amz-Signature=synthetic-secret&amp;X-Amz-Date=synthetic-date">Document</a></p><img src="https://assets.example.invalid/image.jpg?token=synthetic-secret" srcset="https://assets.example.invalid/image-large.jpg?signature=synthetic-secret 2x" style="background:url(https://assets.example.invalid/bg.jpg?token=synthetic-secret)" alt="Example"></div></div>';
$diagnosticPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($diagnosticController,'example.omeka.net','/exhibits/show/synthetic/diagnostics','https://example.omeka.net');
multimediaCheck(!str_contains($diagnosticPreview['blocks'][0]['diagnostic_html'],'synthetic-secret') && !str_contains(json_encode($diagnosticPreview['blocks'][0]['links']),'synthetic-secret') && !str_contains(json_encode($diagnosticPreview['blocks'][0]['images']),'synthetic-secret'),'admin-preview link, image and extracted HTML diagnostics omit signed query strings');
$diagnosticBatch=new MultimediaBatchController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$diagnosticBatch->pages['/exhibits/show/synthetic']='<h1>Synthetic exhibit</h1><div id="content"><p>Exhibition introduction.</p><a href="/exhibits/show/synthetic/signed">Signed page</a></div>';
$diagnosticBatch->pages['/exhibits/show/synthetic/signed']='<h1>Signed page</h1><div id="exhibit-blocks"><div class="exhibit-block layout-text"><p><a href="https://assets.example.invalid/document.pdf?X-Amz-Signature=synthetic-secret">Document</a></p></div></div>';
$diagnosticBatchPlan=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($diagnosticBatch,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
$signedBatchRow=$diagnosticBatchPlan['rows'][1];
multimediaCheck(!str_contains(json_encode(array_map(fn($block)=>[$block['diagnostic_html']??null,array_map(fn($attachment)=>$attachment['diagnostic_caption']??null,$block['o:attachment']??[])],$signedBatchRow['diagnostic_blocks'])),'synthetic-secret'),'batch diagnostics redact signed query strings');
multimediaCheck(str_contains(json_encode($signedBatchRow['plan']['blocks']),'synthetic-secret'),'planned page links retain their source query');
$captionBlocks=[['o:layout'=>'media','o:attachment'=>[['o:item'=>['o:id'=>700],'o:media'=>['o:id'=>1],'o:caption'=>'<a href="https://assets.example.invalid/file?signature=synthetic-secret">Caption</a>']]]];
$captionDiagnostics=(new ReflectionMethod(IndexController::class,'diagnosticBlocks'))->invoke(null,$captionBlocks);
multimediaCheck(isset($captionDiagnostics[0]['o:attachment'][0]['diagnostic_caption']) && !str_contains($captionDiagnostics[0]['o:attachment'][0]['diagnostic_caption'],'synthetic-secret'),'batch attachment captions have redacted diagnostic copies');
multimediaCheck(str_contains($captionDiagnostics[0]['o:attachment'][0]['o:caption'],'synthetic-secret'),'diagnostic caption redaction preserves planned content');
$volatileBatch=new MultimediaBatchController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$volatileBatch->pages['/exhibits/show/synthetic']=$diagnosticBatch->pages['/exhibits/show/synthetic'];
$volatileBatch->pages['/exhibits/show/synthetic/signed']='<h1>Signed page</h1><div id="exhibit-blocks"><div class="exhibit-block layout-text"><p>Preserved narrative.</p><iframe title="Unsupported content" src="https://unsupported.example.invalid/embed?width=200&amp;signature=first"></iframe></div></div>';
$runVolatile=fn($site=1)=>(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($volatileBatch,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',$site);
$firstVolatile=$runVolatile();
$volatileBatch->pages['/exhibits/show/synthetic/signed']=str_replace('signature=first','signature=second',$volatileBatch->pages['/exhibits/show/synthetic/signed']);
$secondVolatile=$runVolatile();
multimediaCheck(!$firstVolatile['blocked'] && !$secondVolatile['blocked'] && $firstVolatile['requires_embed_review'] && $firstVolatile['fingerprint']===$secondVolatile['fingerprint'],'unsupported embed signing rotation does not alter the batch fingerprint or review requirement');
$volatileBatch->pages['/exhibits/show/synthetic/signed']=str_replace('width=200','width=201',$volatileBatch->pages['/exhibits/show/synthetic/signed']);
multimediaCheck($runVolatile()['fingerprint']!==$firstVolatile['fingerprint'],'non-signature embed changes still change the fingerprint');
multimediaCheck($runVolatile(2)['fingerprint']!==$runVolatile()['fingerprint'],'destination site changes still change the fingerprint');
$volatileBatch->pages['/exhibits/show/synthetic/signed']=str_replace('signature=second','token=one&amp;signature=second',$volatileBatch->pages['/exhibits/show/synthetic/signed']);
$tokenFingerprint=$runVolatile()['fingerprint'];
$volatileBatch->pages['/exhibits/show/synthetic/signed']=str_replace('token=one','token=two',$volatileBatch->pages['/exhibits/show/synthetic/signed']);
multimediaCheck($runVolatile()['fingerprint']!==$tokenFingerprint,'unrecognized query parameters remain fingerprinted even on a signed unsupported embed');
$signedLinkBefore=$diagnosticBatchPlan['fingerprint'];
$diagnosticBatch->pages['/exhibits/show/synthetic/signed']=str_replace('synthetic-secret','different-secret',$diagnosticBatch->pages['/exhibits/show/synthetic/signed']);
$signedLinkAfter=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($diagnosticBatch,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
multimediaCheck($signedLinkBefore!==$signedLinkAfter['fingerprint'],'changes to a persisted signed hyperlink still require a fresh review');
$captionPreviewController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$captionPreviewController->html='<h1>Caption</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text"><div class="exhibit-items"><div class="exhibit-item"><a href="/items/show/42"><img src="/files/example.jpg" alt="Example"></a><div class="exhibit-item-caption"><a href="https://assets.example.invalid/file?signature=synthetic-secret">Caption</a></div></div></div></div></div>';
$captionPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($captionPreviewController,'example.omeka.net','/exhibits/show/synthetic/caption','https://example.omeka.net');
$previewCaption=$captionPreview['blocks'][0]['attachments'][0];
multimediaCheck(str_contains($previewCaption['caption'],'synthetic-secret') && !str_contains($previewCaption['diagnostic_caption'],'synthetic-secret'),'single-page preview has a redacted diagnostic caption while retaining source content');
[$captionMediaController,$captionItem]=multimediaController([[1,'example.jpg','image/jpeg']]);
$captionBatch=new MultimediaBatchController(new MultimediaDatabase(),new MultimediaApi($captionItem));
$captionBatch->pages['/exhibits/show/synthetic']=$diagnosticBatch->pages['/exhibits/show/synthetic'];
$captionBatch->pages['/exhibits/show/synthetic/signed']=$captionPreviewController->html;
$captionBatchPlan=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($captionBatch,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
multimediaCheck(!$captionBatchPlan['blocked'] && str_contains(json_encode($captionBatchPlan['rows'][1]['plan']['blocks']),'synthetic-secret'),'caption source links remain in the planned batch');
$captionBatch->pages['/exhibits/show/synthetic/signed']=str_replace('/files/example.jpg','/files/example.jpg?signature=first',$captionBatch->pages['/exhibits/show/synthetic/signed']);
$galleryFirst=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($captionBatch,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
$captionBatch->pages['/exhibits/show/synthetic/signed']=str_replace('signature=first','signature=second',$captionBatch->pages['/exhibits/show/synthetic/signed']);
$gallerySecond=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($captionBatch,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
multimediaCheck(!$galleryFirst['blocked'] && $galleryFirst['fingerprint']===$gallerySecond['fingerprint'],'rotating thumbnail signatures do not change a successfully resolved batch plan');
[, $otherCaptionItem]=multimediaController([[2,'example.jpg','image/jpeg']]);
$captionBatchOther=new MultimediaBatchController(new MultimediaDatabase(),new MultimediaApi($otherCaptionItem));
$captionBatchOther->pages=$captionBatch->pages;
$changedMedia=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($captionBatchOther,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
multimediaCheck(!$changedMedia['blocked'] && $changedMedia['fingerprint']!==$gallerySecond['fingerprint'],'changing the selected local media still changes the batch fingerprint');
$actionDb=new MultimediaDatabase();
$actionApi=new BatchActionApi(new MultimediaItem(700));
$action=new BatchActionController($actionDb,$actionApi);
$action->pages=$volatileBatch->pages;
$action->input=new BatchActionParams();
$action->input->query=['source'=>'https://example.omeka.net','exhibit'=>'/exhibits/show/synthetic','mode'=>'batch','site_id'=>1];
$review=$action->indexAction()->data;
multimediaCheck(!$review['error'] && $review['batch']['requires_embed_review'],'initial batch preflight requests embed approval');
$previewView=$review;
$previewView['mode']='preview';
$previewView['preview']=$captionPreview;
$previewView['plan']=null;
multimediaCheck(!str_contains((new BatchViewRenderer())->render($previewView),'synthetic-secret'),'rendered single-page diagnostics do not expose caption URL queries');
$batchView=$review;
$batchView['batch']=$captionBatchPlan;
multimediaCheck(!str_contains((new BatchViewRenderer())->render($batchView),'synthetic-secret'),'rendered batch diagnostics do not expose caption URL queries');
$action->isPost=true;
$action->input->query['mode']='batch-create';
$action->input->post=['site_id'=>1,'token'=>$review['token'],'confirm'=>'yes','fingerprint'=>$review['batch']['fingerprint']];
$missingApproval=$action->indexAction()->data;
multimediaCheck(str_contains($missingApproval['error'],'explicitly approve') && !$actionApi->created,'creation still requires explicit embed approval');
$action->input->post['review_embeds']='yes';
$action->input->post['fingerprint']=str_repeat('0',64);
$changed=$action->indexAction()->data;
multimediaCheck(str_contains($changed['error'],'Preflight changed') && !$actionApi->created,'a changed fingerprint prevents creation with a distinct error');
$action->input->post['fingerprint']=$review['batch']['fingerprint'];
$actionDb->conflict=true;
$blocked=$action->indexAction()->data;
multimediaCheck(str_contains($blocked['error'],'now blocked') && str_contains($blocked['batch']['rows'][0]['error'],'Destination slug already exists') && !$actionApi->created,'a newly conflicting slug blocks creation without overwriting existing pages');
$blockedHtml=(new BatchViewRenderer())->render($blocked);
multimediaCheck(str_contains($blockedHtml,'Destination slug already exists') && !str_contains($blockedHtml,'Create exhibition pages</button>'),'creation-stage blocked reasons are displayed without another creation form');
$actionDb->conflict=false;
$action->pages['/exhibits/show/synthetic/signed']=str_replace('signature=second','signature=third',$action->pages['/exhibits/show/synthetic/signed']);
$createdAction=$action->indexAction()->data;
multimediaCheck(!$createdAction['error'] && count($actionApi->created)===2 && count($createdAction['batchCreated'])===2,'a reviewed batch can be created after unsupported embed signing rotates');

\Laminas\Session\Container::$values=[];
[, $transportItem]=multimediaController([[1,'example.jpg','image/jpeg']]);
$transportApi=new BatchActionApi($transportItem);
$transportAction=new TransportBatchActionController(new MultimediaDatabase(),$transportApi);
$transportAction->input=new BatchActionParams();
$transportAction->input->query=['source'=>'https://example.omeka.net','exhibit'=>'/exhibits/show/synthetic','mode'=>'batch','site_id'=>1];
$transportRoot='/exhibits/show/synthetic'; $transportPage=$transportRoot.'/first'; $transportLast=$transportRoot.'/last';
$transportAction->pages=[
    $transportRoot=>'<h1>Exhibit</h1><div id="content"><p>Introduction.</p><a href="'.$transportPage.'">First</a><a href="'.$transportLast.'">Last</a></div>',
    $transportPage=>$captionPreviewController->html,
    $transportLast=>'<h1>Last</h1><div id="exhibit-blocks"><div class="exhibit-block layout-text"><p>Original text.</p></div></div>',
];
$transportReview=$transportAction->indexAction()->data;
multimediaCheck(!$transportReview['error'] && !$transportReview['batch']['blocked'] && count(array_filter($transportAction->requests,fn($p)=>$p===$transportRoot))===1,'preflight fetches the landing page once and uses its cached response for preview');
$transportAction->isPost=true;
$transportAction->input->query['mode']='batch-create';
$transportAction->input->post=['site_id'=>1,'token'=>$transportReview['token'],'confirm'=>'yes','fingerprint'=>$transportReview['batch']['fingerprint']];
$transportAction->pages[$transportLast]=str_replace('Original text.','Changed text.',$transportAction->pages[$transportLast]);
$transportAction->requests=[];
$fresh=$transportAction->indexAction()->data;
multimediaCheck(str_contains($fresh['error'],'Preflight changed') && in_array($transportLast,$transportAction->requests,true) && !$transportApi->created,'creation fetches fresh content and rejects a changed fingerprint');
$transportAction->pages[$transportLast]=str_replace('Changed text.','Original text.',$transportAction->pages[$transportLast]);
$transportAction->rateLimitedPath='/api/files?item=42&page=1&per_page=50';
$transportAction->requests=[];
$limited=$transportAction->indexAction()->data;
multimediaCheck(str_contains($limited['error'],'HTTP 429') && end($transportAction->requests)===$transportAction->rateLimitedPath && !in_array($transportLast,$transportAction->requests,true) && !$transportApi->created,'creation-stage media 429 stops later page requests and creates nothing');
$limitedHtml=(new BatchViewRenderer())->render($limited);
multimediaCheck(str_contains($limitedHtml,'role="alert"') && str_contains($limitedHtml,'120 seconds') && !str_contains($limitedHtml,'Create exhibition pages</button>'),'rate limit and retry guidance are prominent without a creation form');
$transportAction->requests=[];
$cooldown=$transportAction->indexAction()->data;
multimediaCheck(str_contains($cooldown['error'],'HTTP 429') && !$transportAction->requests && !$transportApi->created,'future Retry-After prevents repeat requests in the administrator session');
$rateLimits=\Laminas\Session\Container::$values['sourceRateLimits'];
$rateLimits['example.omeka.net']['until']=time()-1;
\Laminas\Session\Container::$values['sourceRateLimits']=$rateLimits;
$transportAction->rateLimitedPath=null;
$transportAction->input->query['mode']='batch';
$transportAction->isPost=false;
$afterCooldown=$transportAction->indexAction()->data;
multimediaCheck(!$afterCooldown['error'] && !$afterCooldown['batch']['blocked'] && $transportAction->requests,'after cooldown a new preflight makes fresh requests');
$transportAction->rateLimitedPath=$transportPage;
$transportAction->requests=[];
$limitedPreflight=$transportAction->indexAction()->data;
multimediaCheck(str_contains($limitedPreflight['error'],'HTTP 429') && end($transportAction->requests)===$transportPage && !in_array($transportLast,$transportAction->requests,true) && !$transportApi->created,'preflight page 429 stops remaining page requests');
\Laminas\Session\Container::$values=[];

$batchEmptyController=new MultimediaBatchController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$batchEmptyController->pages['/exhibits/show/synthetic']='<h1>Synthetic exhibit</h1><div id="content"><p>Exhibition introduction.</p><a href="/exhibits/show/synthetic/bibliography">Bibliography</a></div>';
$batchEmptyController->pages['/exhibits/show/synthetic/bibliography']=$emptySourceController->html;
$batchEmptyPlan=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($batchEmptyController,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
multimediaCheck(!$batchEmptyPlan['blocked'] && $batchEmptyPlan['requires_empty_page_review'] && $batchEmptyPlan['rows'][1]['plan']['requires_empty_page_review'],'batch preflight preserves a genuinely empty child page but requires separate administrator approval');
$chromeController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$chromeController->html=file_get_contents(__DIR__.'/fixtures/empty-exhibit-blocks-chrome.html');
$chromePreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($chromeController,'example.omeka.net','/exhibits/show/synthetic/bibliography','https://example.omeka.net');
$chromePlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($chromeController,$chromePreview);
multimediaCheck($chromePreview['empty_source'] && $chromePlan['requires_empty_page_review'] && count($chromePlan['blocks'])===1,'empty container surrounded by standard Exhibit Builder chrome is a genuine empty page requiring approval');
$batchChrome=new MultimediaBatchController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$batchChrome->pages['/exhibits/show/synthetic']='<h1>Synthetic exhibit</h1><div id="content"><p>Exhibition introduction.</p><a href="/exhibits/show/synthetic/bibliography">Bibliography</a></div>';
$batchChrome->pages['/exhibits/show/synthetic/bibliography']=$chromeController->html;
$batchChromePlan=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($batchChrome,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
multimediaCheck(!$batchChromePlan['blocked'] && $batchChromePlan['requires_empty_page_review'],'batch preflight accepts chrome-wrapped empty page with separate approval');
foreach (['<p>Unextracted narrative</p>','<iframe src="https://archive.org/embed/x"></iframe>','<script src="https://cdn.knightlab.com/libs/timeline3/embed.js"></script>','<h2>Other heading</h2>'] as $leak) {
    $leaky=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
    $leaky->html=str_replace('<div id="exhibit-page-navigation">',$leak.'<div id="exhibit-page-navigation">',$chromeController->html);
    $leakyPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($leaky,'example.omeka.net','/exhibits/show/synthetic/leaky','https://example.omeka.net');
    multimediaCheck(!$leakyPreview['empty_source'],'chrome allowance does not hide real content: '.$leak);
}
$mapLayout=$videoOnly;
$mapLayout->html='<h1>Map layout</h1><div id="exhibit-blocks"><div class="exhibit-block layout-unknown-map"><iframe title="Interactive map" src="https://archive.org/embed/synthetic-map"></iframe><p>Map narrative remains available for review.</p></div></div>';
$mapPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($mapLayout,'example.omeka.net','/exhibits/show/synthetic/map','https://example.omeka.net');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($mapLayout,$mapPreview);
    throw new RuntimeException('FAIL: unsupported map layout was accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'Block 1 (layout "exhibit-block layout-unknown-map"; attachment types: video embed)') && str_contains($e->getMessage(),'Unsupported source layout') && str_contains($e->getMessage(),'manually'),'unsupported interactive layouts remain blocked with block, layout, attachment type, and review reason');
}
$susieGallery=$videoOnly;
$susieGallery->html='<h1>Gallery extraction</h1><div id="exhibit-blocks"><div class="exhibit-block layout-gallery "><div class="gallery captions-center"><div class="exhibit-item exhibit-gallery-item"><a href="/exhibits/show/susie-van-kirk/item/214" class="exhibit-item-link"><img src="https://d1y502jg6fpugt.cloudfront.net/25395/archive/square_thumbnails/synthetic.jpg?signature=synthetic-secret" alt=""></a></div><div class="exhibit-item exhibit-gallery-item"><a href="/exhibits/show/susie-van-kirk/item/215" class="exhibit-item-link"><img src="https://d1y502jg6fpugt.cloudfront.net/25395/archive/square_thumbnails/second.jpg" alt=""></a></div></div></div></div>';
$susieGalleryPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($susieGallery,'example.omeka.net','/exhibits/show/synthetic/gallery','https://example.omeka.net');
multimediaCheck(count($susieGalleryPreview['blocks'][0]['attachments'])===2 && array_column($susieGalleryPreview['blocks'][0]['attachments'],'id')===[214,215] && $susieGalleryPreview['blocks'][0]['settings']===['gallery captions-center'],'Omeka Classic layout-gallery thumbnail anchors are recognized in source order without retaining signed query values');
$mapDatabase=new MultimediaDatabase();
$mapItem=new MultimediaItem(700);
$mapItem->setMedia([
    new MultimediaMedia(701,'https://example.omeka.net/files/original/map-first.jpg',$mapItem,'image/jpeg'),
    new MultimediaMedia(702,'https://example.omeka.net/files/original/map-second.jpg',$mapItem,'image/jpeg'),
]);
$mapController=new MultimediaController($mapDatabase,new MultimediaApi($mapItem),null,new MapFixtureManager());
$mapController->recordsByItem=[
    118=>[['id'=>1,'item'=>['id'=>118],'mime_type'=>'image/jpeg','file_urls'=>['thumbnail'=>'https://d1y502jg6fpugt.cloudfront.net/25395/archive/square_thumbnails/synthetic.jpg','original'=>'https://example.omeka.net/files/original/map-first.jpg']]],
    119=>[['id'=>2,'item'=>['id'=>119],'mime_type'=>'image/jpeg','file_urls'=>['thumbnail'=>'https://d1y502jg6fpugt.cloudfront.net/25395/archive/square_thumbnails/second.jpg','original'=>'https://example.omeka.net/files/original/map-second.jpg']]],
];
$mapController->html=file_get_contents(__DIR__.'/fixtures/geolocation-map.html');
$mapPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($mapController,'example.omeka.net','/exhibits/show/archivedevelopment/resources-for-research','https://example.omeka.net');
multimediaCheck(!isset($mapPreview['blocks'][0]['map_error']) && array_column($mapPreview['blocks'][0]['map_locations'],'item_id')===[118,119],'literal map JSON is decoded without executing scripts and distinct items at identical coordinates remain ordered');
multimediaCheck(array_column(array_values(array_filter($mapDatabase->queries,fn($query)=>str_contains($query[0],'remote_type = ?'))),1)===[['https://example.omeka.net/api','https://example.omeka.net/api/','item',118],['https://example.omeka.net/api','https://example.omeka.net/api/','item',119]],'map item mappings are queried only against the selected source Classic Importer endpoint');
multimediaCheck(!str_contains(json_encode($mapPreview),'synthetic-secret') && !str_contains($mapPreview['blocks'][0]['html'],'OmekaMap') && !str_contains($mapPreview['blocks'][0]['html'],'leaflet-container'),'map previews never retain signed thumbnail values, source scripts, or generated Leaflet markup');
multimediaCheck($mapController->queries===[],'map marker thumbnails are never fetched through the Classic Files API');
$sevenMarkers=[];
for ($i=0;$i<7;++$i) {
    $itemId=201+$i;
    $coordinate=$i<3?40:38+$i;
    $href='/exhibits/show/synthetic/item/'.$itemId;
    $sevenMarkers[]=[
        'lat'=>$coordinate,
        'lng'=>-120,
        'html'=>'<div class="geolocation_balloon"><div class="geolocation_balloon_title"><a class="exhibit-item-link" href="'.$href.'">Synthetic marker '.($i+1).'</a></div><a class="exhibit-item-link" href="'.$href.'"><img src="https://example.omeka.net/files/square_thumbnails/synthetic-'.$itemId.'.jpg" alt=""></a></div>',
    ];
}
foreach (["\n","\r\n"] as $lineEnding) {
    $sevenMarkerDoc=new DOMDocument();
    $sevenMarkerDoc->loadHTML('<div><script>'.$lineEnding.'var map_locations = '.json_encode($sevenMarkers,JSON_THROW_ON_ERROR|JSON_HEX_TAG).';'.$lineEnding.'</script></div>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $sevenMarkerLocations=(new ReflectionMethod(IndexController::class,'parseMapLocations'))->invoke($mapController,$sevenMarkerDoc->getElementsByTagName('div')->item(0),'example.omeka.net');
    $coordinatePairs=array_map(fn($location)=>$location['lat'].','.$location['lng'],$sevenMarkerLocations);
    multimediaCheck(array_column($sevenMarkerLocations,'item_id')===[201,202,203,204,205,206,207] && count(array_unique($coordinatePairs))===5 && $coordinatePairs[0]===$coordinatePairs[1] && $coordinatePairs[1]===$coordinatePairs[2],'seven synthetic map markers retain source order and all three occurrences at one of five coordinate pairs');
}
$mapPlan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($mapController,$mapPreview);
$mapHtml=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$mapPlan['blocks']));
$mapBlocks=array_values(array_filter($mapPlan['blocks'],fn($block)=>$block['o:layout']==='mappingMap'));
$mapFeatures=json_decode($mapBlocks[0]['o:data']['overlays'][0]['geojson'],true,16,JSON_THROW_ON_ERROR)['features'];
$mapMedia=array_values(array_filter($mapPlan['blocks'],fn($block)=>$block['o:layout']==='media'))[0];
multimediaCheck($mapPlan['requires_embed_review'] && array_column($mapPlan['map_resolutions'],'remote_item_id')===[118,119] && array_column($mapPlan['map_resolutions'],'local_item_id')===[700,700],'map requires administrator approval and verifies each source-specific local item mapping');
multimediaCheck(count($mapBlocks)===1 && array_column(array_column($mapFeatures,'properties'),'title')===['Redwood Park Seminar','Second item at the same location'] && array_column($mapMedia['o:attachment'],'o:media')===[['o:id'=>701],['o:id'=>702]] && str_contains($mapHtml,'Map source narrative remains intact.') && !str_contains(json_encode($mapBlocks),'cloudfront.net'),'native interactive map retains ordered markers and local media without persisting thumbnail URLs');
function syntheticMapGallery($count,$captionCount,$manager=null,$lineEnding="\n") {
    $db=new MultimediaDatabase(); $db->itemMappingsById=[];
    $api=new MapFixtureApi();
    $controller=new MultimediaController($db,$api,null,$manager??new MapFixtureManager()); $controller->recordsByItem=[];
    $locations=[]; $gallery=[];
    for ($i=0;$i<$count;++$i) {
        $remote=1001+$i; $local=5001+$i; $mediaId=8001+$i;
        $item=new MultimediaItem($local);
        $original='https://example.omeka.net/files/original/synthetic-'.$remote.'.jpg';
        $thumb='https://example.omeka.net/files/square_thumbnails/synthetic-'.$remote.'.jpg';
        $item->setMedia([new MultimediaMedia($mediaId,$original,$item,'image/jpeg')]);
        $api->items[$local]=$item;
        $db->itemMappingsById[$remote]=[['item_id'=>$local]];
        $controller->recordsByItem[$remote]=[['id'=>9001+$i,'item'=>['id'=>$remote],'mime_type'=>'image/jpeg','file_urls'=>['thumbnail'=>$thumb,'original'=>$original]]];
        $href='/exhibits/show/synthetic/item/'.$remote;
        $caption=$i<$captionCount?'<div class="slide-meta"><div class="exhibit-item-caption"><p>Marker caption '.($i+1).'</p></div></div>':'';
        $locations[]=['lat'=>$i<3?40:38+$i,'lng'=>-120,'html'=>'<div class="geolocation_balloon"><div class="geolocation_balloon_title"><a class="exhibit-item-link" href="'.$href.'">Marker '.($i+1).'</a></div><a class="exhibit-item-link" href="'.$href.'"><img src="'.$thumb.'?Signature=first" alt="Photo '.($i+1).'"></a>'.$caption.'</div>'];
        $gallery[]='<div class="exhibit-item exhibit-gallery-item"><a href="'.$href.'"><img src="'.$thumb.'?Signature=first" alt="Photo '.($i+1).'"></a><div class="slide-meta"><div class="exhibit-item-caption"><p>Gallery caption '.($i+1).'</p></div></div></div>';
    }
    $controller->html='<h1>Synthetic exhibit</h1>'.$lineEnding.'<div id="exhibit-blocks">'.$lineEnding.'<div class="exhibit-block layout-geolocation-map">'.$lineEnding.'<script>'.$lineEnding.'var map_locations = '.json_encode($locations,JSON_THROW_ON_ERROR|JSON_HEX_TAG).';'.$lineEnding.'</script>'.$lineEnding.'<div class="geolocation-map"></div>'.$lineEnding.'</div>'.$lineEnding.'<div class="exhibit-block layout-gallery"><div class="gallery">'.implode($lineEnding,array_reverse($gallery)).'</div></div></div>';
    return [$controller,$locations,$api];
}
foreach ([[32,29],[7,4]] as [$count,$captionCount]) {
    $lineFingerprint=null;
    foreach (["\n","\r\n"] as $lineEnding) {
    [$fixtureController,$fixtureLocations]=syntheticMapGallery($count,$captionCount,null,$lineEnding);
    $preview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($fixtureController,'example.omeka.net','/exhibits/show/synthetic/page','https://example.omeka.net');
    $plan=(new ReflectionMethod(IndexController::class,'plan'))->invoke($fixtureController,$preview);
    if ($lineFingerprint!==null) multimediaCheck($lineFingerprint===$plan['fingerprint'],'LF and CRLF map fixtures produce the same planned content');
    $lineFingerprint=$plan['fingerprint'];
    $fixtureMap=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='mappingMap'))[0];
    [$fixturePhotos,$fixtureGallery]=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='media'));
    $overlay=$fixtureMap['o:data']['overlays'][0];
    $features=json_decode($overlay['geojson'],true,16,JSON_THROW_ON_ERROR)['features'];
    $expectedMedia=range(8001,8000+$count);
    multimediaCheck(array_column(array_column($fixturePhotos['o:attachment'],'o:media'),'o:id')===$expectedMedia && array_column(array_column($fixtureGallery['o:attachment'],'o:media'),'o:id')===array_reverse($expectedMedia),'map photographs and gallery retain independent media order');
    multimediaCheck(count($features)===$count && count(array_unique(array_map(fn($feature)=>implode(',',$feature['geometry']['coordinates']),$features)))===$count-2,'all GeoJSON marker occurrences and overlapping coordinates are preserved');
    multimediaCheck($overlay['type']==='geojson' && $overlay['open'] && $fixtureMap['o:data']['bounds']==='-120,40,-120,'.(37+$count) && empty($fixtureMap['o:attachment']),'native Mapping receives an open page-local overlay with bounds and no shared feature attachments');
    multimediaCheck(count(array_filter(array_column($fixturePhotos['o:attachment'],'o:caption'),fn($caption)=>str_contains($caption,'Marker caption')))===$captionCount && count(array_filter(array_column($fixtureGallery['o:attachment'],'o:caption')))===$count && $features[$captionCount]['properties']['caption']==='','marker and gallery captions are independently preserved, including markers without captions');
    $list=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='html' && str_contains($block['o:data']['html'],'Locations in source order')))[0]['o:data']['html'];
    multimediaCheck(substr_count($list,'<li>')===$count && str_contains($list,'requires the Mapping module') && $fixturePhotos['o:data']['layout']==='' && $fixturePhotos['o:data']['show_title_option']==='item_title','an accessible ordered fallback and native local item links accompany every map');
    multimediaCheck(count($fixtureController->queries)===$count,'marker and gallery reuse one Classic Files API request per item');
    multimediaCheck(!str_contains(json_encode($plan),'Signature=') && !str_contains(json_encode($plan),'square_thumbnails'),'signed source thumbnail URLs are never stored in the plan');
    $fixtureController->html=str_replace('Signature=first','Signature=rotated',$fixtureController->html);
    $rotated=(new ReflectionMethod(IndexController::class,'preview'))->invoke($fixtureController,'example.omeka.net','/exhibits/show/synthetic/page','https://example.omeka.net');
    multimediaCheck((new ReflectionMethod(IndexController::class,'plan'))->invoke($fixtureController,$rotated)['fingerprint']===$plan['fingerprint'],'rotating signed query values do not change the map fingerprint');
    }
}
$manager=new MapFixtureManager();
[$fallbackController]=syntheticMapGallery(7,4,$manager);
$activePlan=syntheticMapPlan($fallbackController);
$manager->state='not_active';
$fallbackPlan=syntheticMapPlan($fallbackController);
$fallbackHtml=implode('',array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$fallbackPlan['blocks']));
multimediaCheck(!array_filter($fallbackPlan['blocks'],fn($block)=>$block['o:layout']==='mappingMap') && str_contains($fallbackHtml,'Interactive map unavailable during import') && substr_count($fallbackHtml,'<li>')===7 && $activePlan['fingerprint']!==$fallbackPlan['fingerprint'],'inactive Mapping yields a disclosed static fallback and changes the creation fingerprint');
$manager->state='active'; $manager->version='2.4.0';
multimediaCheck(!array_filter(syntheticMapPlan($fallbackController)['blocks'],fn($block)=>$block['o:layout']==='mappingMap'),'unverified Mapping versions use the static fallback');
$manager->version='2.4.1'; $manager->codeVersion='2.4.0';
multimediaCheck(!array_filter(syntheticMapPlan($fallbackController)['blocks'],fn($block)=>$block['o:layout']==='mappingMap'),'mismatched installed and code versions use the static fallback');
$manager->installed=false;
multimediaCheck(!array_filter(syntheticMapPlan($fallbackController)['blocks'],fn($block)=>$block['o:layout']==='mappingMap'),'missing Mapping uses the static fallback');
$actionMapItem=new MultimediaItem(700);
$actionMapItem->setMedia([
    new MultimediaMedia(701,'https://example.omeka.net/files/original/map-first.jpg',$actionMapItem,'image/jpeg'),
    new MultimediaMedia(702,'https://example.omeka.net/files/original/map-second.jpg',$actionMapItem,'image/jpeg'),
]);
$actionMapApi=new BatchActionApi($actionMapItem);
$actionMapManager=new MapFixtureManager();
$actionMap=new BatchActionController(new MultimediaDatabase(),$actionMapApi,null,$actionMapManager);
$actionMap->recordsByItem=$mapController->recordsByItem;
$actionMap->pages['/exhibits/show/synthetic/map']=$mapController->html;
$actionMap->input=new BatchActionParams();
$actionMap->input->query=['source'=>'https://example.omeka.net','page'=>'/exhibits/show/synthetic/map','mode'=>'preview'];
$mapReview=$actionMap->indexAction()->data;
multimediaCheck(!$mapReview['error'] && $mapReview['plan'] && $mapReview['plan']['requires_embed_review'],'native map preflight is available for explicit review');
$actionMap->isPost=true;
$actionMap->input->query['mode']='create';
$actionMap->input->post=['site_id'=>1,'token'=>$mapReview['token'],'confirm'=>'yes','review_embeds'=>'yes','fingerprint'=>$mapReview['plan']['fingerprint']];
$actionMapManager->state='not_active';
$changedMap=$actionMap->indexAction()->data;
multimediaCheck(str_contains($changedMap['error'],'Source or mapping changed') && !$actionMapApi->created,'a Mapping state change blocks creation until a new review');
$actionMapManager->state='active';
$actionMapItem->setMedia([
    new MultimediaMedia(799,'https://example.omeka.net/files/original/map-first.jpg',$actionMapItem,'image/jpeg'),
    new MultimediaMedia(702,'https://example.omeka.net/files/original/map-second.jpg',$actionMapItem,'image/jpeg'),
]);
$changedMapMedia=$actionMap->indexAction()->data;
multimediaCheck(str_contains($changedMapMedia['error'],'Source or mapping changed') && !$actionMapApi->created,'a changed verified map photograph blocks creation until a new review');
$actionMapItem->setMedia([
    new MultimediaMedia(701,'https://example.omeka.net/files/original/map-first.jpg',$actionMapItem,'image/jpeg'),
    new MultimediaMedia(702,'https://example.omeka.net/files/original/map-second.jpg',$actionMapItem,'image/jpeg'),
]);
$actionMap->rateLimited=true;
$rateLimitedMap=$actionMap->indexAction()->data;
multimediaCheck(str_contains($rateLimitedMap['error'],'HTTP 429') && !$actionMapApi->created,'map creation revalidation stops on HTTP 429');
$actionMap->rateLimited=false;
$createdMap=$actionMap->indexAction()->data;
multimediaCheck(!$createdMap['error'] && count($actionMapApi->created)===1 && count(array_filter($actionMapApi->created[0]['o:block'],fn($block)=>$block['o:layout']==='mappingMap'))===1,'reviewed map creation writes native page blocks without changing shared items');
function syntheticMapPlan($controller) {
    $preview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($controller,'example.omeka.net','/exhibits/show/synthetic/page','https://example.omeka.net');
    return (new ReflectionMethod(IndexController::class,'plan'))->invoke($controller,$preview);
}
[$missingFixture]=syntheticMapGallery(7,4);
$missingFixture->recordsByItem[1001]=[];
multimediaFailure(fn()=>syntheticMapPlan($missingFixture),'missing','a map marker with no exact Classic file is blocked');
[$ambiguousFixture]=syntheticMapGallery(7,4);
$duplicate=$ambiguousFixture->recordsByItem[1001][0]; $duplicate['id']=9999;
$ambiguousFixture->recordsByItem[1001][]=$duplicate;
multimediaFailure(fn()=>syntheticMapPlan($ambiguousFixture),'ambiguous','multiple Classic thumbnail matches are blocked');
[$badOwnerFixture]=syntheticMapGallery(7,4);
$badOwnerFixture->recordsByItem[1001][0]['item']['id']=9999;
multimediaFailure(fn()=>syntheticMapPlan($badOwnerFixture),'missing','Classic file ownership must match the source item');
[$badMimeFixture]=syntheticMapGallery(7,4);
$badMimeFixture->recordsByItem[1001][0]['mime_type']='application/pdf';
multimediaFailure(fn()=>syntheticMapPlan($badMimeFixture),'missing','non-image map media is blocked');
[$unavailableFixture]=syntheticMapGallery(7,4); $unavailableFixture->apiFailure=true;
multimediaFailure(fn()=>syntheticMapPlan($unavailableFixture),'missing','unavailable Classic metadata cannot use a map media fallback');
[$filenameFixture,,$filenameApi]=syntheticMapGallery(7,4);
$filenameItem=$filenameApi->items[5001];
$filenameItem->setMedia([new MultimediaMedia(8001,'synthetic-1001.jpg',$filenameItem,'image/jpeg')]);
multimediaFailure(fn()=>syntheticMapPlan($filenameFixture),'missing','a filename alone cannot identify a local map image');
[$duplicateLocalFixture,,$duplicateLocalApi]=syntheticMapGallery(7,4);
$duplicateItem=$duplicateLocalApi->items[5001];
$duplicateItem->setMedia([
    new MultimediaMedia(8001,'https://example.omeka.net/files/original/synthetic-1001.jpg',$duplicateItem,'image/jpeg'),
    new MultimediaMedia(8999,'https://example.omeka.net/files/original/synthetic-1001.jpg',$duplicateItem,'image/jpeg'),
]);
multimediaFailure(fn()=>syntheticMapPlan($duplicateLocalFixture),'ambiguous','duplicate local map image sources are blocked');
[$duplicateOriginalFixture]=syntheticMapGallery(7,4);
$duplicateOriginal=$duplicateOriginalFixture->recordsByItem[1001][0];
$duplicateOriginal['id']=9999;
$duplicateOriginal['file_urls']['thumbnail']='https://example.omeka.net/files/square_thumbnails/other.jpg';
$duplicateOriginalFixture->recordsByItem[1001][]=$duplicateOriginal;
multimediaFailure(fn()=>syntheticMapPlan($duplicateOriginalFixture),'ambiguous','a local original URL shared by multiple Classic files is blocked');
[$missingThumbnailFixture,,$missingThumbnailApi]=syntheticMapGallery(7,4);
$missingThumbnailItem=$missingThumbnailApi->items[5001];
$missingThumbnailItem->setMedia([new MissingThumbMedia(8001,'https://example.omeka.net/files/original/synthetic-1001.jpg',$missingThumbnailItem,'image/jpeg')]);
multimediaFailure(fn()=>syntheticMapPlan($missingThumbnailFixture),'missing','map images without local thumbnails are blocked');
[$wrongLocalOwnerFixture,,$wrongLocalOwnerApi]=syntheticMapGallery(7,4);
$wrongLocalOwnerApi->items[5001]->setMedia([new MultimediaMedia(8001,'https://example.omeka.net/files/original/synthetic-1001.jpg',new MultimediaItem(9999),'image/jpeg')]);
try { syntheticMapPlan($wrongLocalOwnerFixture); throw new RuntimeException('FAIL: wrong local map media owner was accepted'); }
catch (RuntimeException $e) { multimediaCheck(str_contains($e->getMessage(),'ownership'),'map media must belong to its mapped local item'); }
[$limitedMap]=syntheticMapGallery(7,4); $limitedMap->rateLimited=true;
try { syntheticMapPlan($limitedMap); throw new RuntimeException('FAIL: map HTTP 429 was ignored'); }
catch (\ExpressExhibitImporter\Controller\SourceRateLimitException $e) { multimediaCheck(count($limitedMap->queries)===1,'map HTTP 429 stops further API requests'); }
[$budgetMap]=syntheticMapGallery(7,4);
(new ReflectionProperty(IndexController::class,'fileApiRequests'))->setValue($budgetMap,128);
try { syntheticMapPlan($budgetMap); throw new RuntimeException('FAIL: map request budget was ignored'); }
catch (RuntimeException $e) { multimediaCheck(str_contains($e->getMessage(),'request limit') && $budgetMap->queries===[],'map request exhaustion blocks before another source request'); }
[$markerBudgetMap]=syntheticMapGallery(7,4);
(new ReflectionProperty(IndexController::class,'mapMarkersProcessed'))->setValue($markerBudgetMap,99);
try { syntheticMapPlan($markerBudgetMap); throw new RuntimeException('FAIL: map marker budget was ignored'); }
catch (RuntimeException $e) { multimediaCheck(str_contains($e->getMessage(),'marker limit') && $markerBudgetMap->queries===[],'map marker exhaustion blocks before a file request'); }
[$previewBudgetMap]=syntheticMapGallery(7,4);
preg_match('~<div class="exhibit-block layout-geolocation-map">.*?</script>\s*<div class="geolocation-map"></div>\s*</div>~s',$previewBudgetMap->html,$mapFragment);
multimediaCheck(isset($mapFragment[0]),'synthetic map block can be repeated for the preview budget');
$previewBudgetMap->html=str_replace('<div class="exhibit-block layout-gallery">',str_repeat($mapFragment[0],14).'<div class="exhibit-block layout-gallery">',$previewBudgetMap->html);
$budgetPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($previewBudgetMap,'example.omeka.net','/exhibits/show/synthetic/page','https://example.omeka.net');
multimediaCheck(str_contains($budgetPreview['blocks'][14]['map_error'],'marker limit') && $previewBudgetMap->queries===[],'preview blocks more than 100 markers across map blocks before requesting files');
[$deadlineMap]=syntheticMapGallery(7,4);
(new ReflectionProperty(IndexController::class,'mapDeadline'))->setValue($deadlineMap,microtime(true)-1);
try { syntheticMapPlan($deadlineMap); throw new RuntimeException('FAIL: map deadline was ignored'); }
catch (RuntimeException $e) { multimediaCheck(str_contains($e->getMessage(),'time limit') && $deadlineMap->queries===[],'map deadline blocks before a file request'); }
[$markupController,$markupLocations]=syntheticMapGallery(7,4);
$parseMarker=new ReflectionMethod(IndexController::class,'parseMapMarkerHtml');
foreach ([
    str_replace('alt="Photo 1"','alt="Photo 1" onerror="evil()"',$markupLocations[0]['html']),
    str_replace('<p>Marker caption 1</p>','<p><script>evil()</script></p>',$markupLocations[0]['html']),
] as $unsafeMarker) {
    try { $parseMarker->invoke($markupController,$unsafeMarker,'example.omeka.net'); throw new RuntimeException('FAIL: unsafe marker was accepted'); }
    catch (RuntimeException $e) { multimediaCheck(str_contains($e->getMessage(),'unsupported'),'unsafe marker markup or attributes are blocked'); }
}
$badMapController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$badMapController->html=str_replace('"lat":41.2131788','"lat":91',$mapController->html);
$badMapPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($badMapController,'example.omeka.net','/exhibits/show/archivedevelopment/resources-for-research','https://example.omeka.net');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($badMapController,$badMapPreview);
    throw new RuntimeException('FAIL: out-of-range map coordinates were accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'Interactive map data could not be validated') && str_contains($e->getMessage(),'invalid coordinates'),'out-of-range map coordinates block fallback with a specific diagnostic');
}
$duplicateMapKeyController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$duplicateMapKeyController->html=str_replace('"lat":41.2131788','"lat":41.2131788,"lat":41.2131788',$mapController->html);
$duplicateMapKeyPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($duplicateMapKeyController,'example.omeka.net','/exhibits/show/archivedevelopment/resources-for-research','https://example.omeka.net');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($duplicateMapKeyController,$duplicateMapKeyPreview);
    throw new RuntimeException('FAIL: duplicate map JSON keys were accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'duplicate object keys'),'ambiguous duplicate map JSON keys block conversion');
}
$mismatchedMarkerController=new MultimediaController(new MultimediaDatabase(),new MultimediaApi(new MultimediaItem(700)));
$mismatchedMarkerController->html=str_replace('\/item\/119\\" class=\\"exhibit-item-link\\"><img','\/item\/120\\" class=\\"exhibit-item-link\\"><img',$mapController->html);
$mismatchedMarkerPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($mismatchedMarkerController,'example.omeka.net','/exhibits/show/archivedevelopment/resources-for-research','https://example.omeka.net');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($mismatchedMarkerController,$mismatchedMarkerPreview);
    throw new RuntimeException('FAIL: mismatched map marker links were accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'title and thumbnail links refer to different items'),'map markers require title and thumbnail links to resolve to the same original item');
}
$missingMapDatabase=new MultimediaDatabase();
$missingMapDatabase->itemMappings=[];
$missingMapController=new MultimediaController($missingMapDatabase,new MultimediaApi(new MultimediaItem(700)));
$missingMapController->html=$mapController->html;
$missingMapPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($missingMapController,'example.omeka.net','/exhibits/show/archivedevelopment/resources-for-research','https://example.omeka.net');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($missingMapController,$missingMapPreview);
    throw new RuntimeException('FAIL: unmapped map items were accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'Map marker original item 118 has missing source-specific item mapping'),'map fallback requires a unique source-specific item mapping');
}
$ambiguousMapDatabase=new MultimediaDatabase();
$ambiguousMapDatabase->itemMappings=[['item_id'=>700],['item_id'=>702]];
$ambiguousMapController=new MultimediaController($ambiguousMapDatabase,new MultimediaApi(new MultimediaItem(700)));
$ambiguousMapController->html=$mapController->html;
$ambiguousMapPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($ambiguousMapController,'example.omeka.net','/exhibits/show/archivedevelopment/resources-for-research','https://example.omeka.net');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($ambiguousMapController,$ambiguousMapPreview);
    throw new RuntimeException('FAIL: ambiguous map item mapping was accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'Map marker original item 118 has ambiguous source-specific item mapping'),'ambiguous map source mappings block location-list conversion');
}
$misownedMapController=new MultimediaController(new MultimediaDatabase(),new MismatchedMapApi());
$misownedMapController->html=$mapController->html;
$misownedMapPreview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($misownedMapController,'example.omeka.net','/exhibits/show/archivedevelopment/resources-for-research','https://example.omeka.net');
try {
    (new ReflectionMethod(IndexController::class,'plan'))->invoke($misownedMapController,$misownedMapPreview);
    throw new RuntimeException('FAIL: mismatched local map item was accepted');
} catch (RuntimeException $e) {
    multimediaCheck(str_contains($e->getMessage(),'mapping ownership could not be verified'),'map fallback rejects a local API item that differs from its Classic Importer mapping');
}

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
