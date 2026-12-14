<?php
namespace Laminas\Mvc\Controller { class AbstractActionController {} }
namespace Laminas\View\Model { class ViewModel {} }
namespace {
require_once __DIR__.'/../src/Controller/IndexController.php';

use ExpressExhibitImporter\Controller\IndexController;
use ExpressExhibitImporter\Controller\MediaResolutionException;

function mediaCheck($condition,$message) {
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
}
function mediaFails($callback,$status,$message) {
    try { $callback(); }
    catch (MediaResolutionException $e) {
        mediaCheck($e->status===$status,$message.' (got '.$e->status.')');
        return $e;
    }
    throw new RuntimeException('FAIL: '.$message.' did not fail');
}
class MediaFixtureDatabase {
    public function fetchAllAssociative($sql,$params) {
        return [['item_id'=>700]];
    }
    public function fetchOne($sql,$params) { return false; }
}
class MediaFixtureRepresentation {
    private $content;
    public function __construct($content) { $this->content=$content; }
    public function getContent() { return $this->content; }
}
class MediaFixtureItem {
    private $id;
    private $media;
    public function __construct($id,$media) { $this->id=$id; $this->media=$media; }
    public function id() { return $this->id; }
    public function media() { return $this->media; }
}
class MediaFixtureFile {
    private $id;
    private $source;
    private $owner;
    public function __construct($id,$source,$owner) { $this->id=$id; $this->source=$source; $this->owner=$owner; }
    public function id() { return $this->id; }
    public function source() { return $this->source; }
    public function item() { return $this->owner; }
    public function setOwner($owner) { $this->owner=$owner; }
}
class MediaFixtureApi {
    private $item;
    public function __construct($item) { $this->item=$item; }
    public function read($type,$id) {
        if ($type!=='items' || (int)$id!==$this->item->id()) throw new RuntimeException('Unexpected local API read.');
        return new MediaFixtureRepresentation($this->item);
    }
}
class MediaFixtureController extends IndexController {
    public $pages=[];
    public $requests=[];
    public $apiFailure=false;
    public $rateLimited=false;
    public $budgetLimited=false;
    protected function document($host,$path,&$resolvedPath=null) {
        $resolvedPath=$path;
        $doc=new \DOMDocument();
        $doc->loadHTML(file_get_contents(__DIR__.'/fixtures/media-gallery.html'),LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        return $doc;
    }
    protected function fileApiPage($host,$path) {
        $this->requests[]=$path;
        if ($this->rateLimited) throw new \ExpressExhibitImporter\Controller\SourceRateLimitException('HTTP 429');
        if ($this->budgetLimited) throw new \ExpressExhibitImporter\Service\OperationBudgetException('Operation time budget exhausted.');
        if ($this->apiFailure) throw new RuntimeException('Synthetic API failure.');
        if (!array_key_exists($path,$this->pages)) throw new RuntimeException('Unexpected API page '.$path);
        return $this->pages[$path];
    }
}
function mediaFile($id,$source,$owner) { return new MediaFixtureFile($id,$source,$owner); }
function mediaRecord($id,$image,$originalUrl,$filename,$parent=42) {
    return ['id'=>$id,'item'=>['id'=>$parent],'original_filename'=>$filename,'file_urls'=>['thumbnail'=>$image,'original'=>$originalUrl]];
}
function mediaController($sources) {
    $files=[];
    $item=new MediaFixtureItem(700,[]);
    foreach ($sources as $pair) $files[]=mediaFile($pair[0],$pair[1],$item);
    $item=new MediaFixtureItem(700,$files);
    foreach ($files as $file) $file->setOwner($item);
    return [new MediaFixtureController(new MediaFixtureDatabase(),new MediaFixtureApi($item)),$item];
}
function planMedia($controller) {
    $preview=(new ReflectionMethod(IndexController::class,'preview'))->invoke($controller,'example.omeka.net','/exhibits/show/synthetic/page','https://example.omeka.net');
    mediaCheck(!str_contains(json_encode($preview),'signature='),'signed media query parameters are not retained in preview data');
    return (new ReflectionMethod(IndexController::class,'plan'))->invoke($controller,$preview);
}
$page='/api/files?item=42&page=1&per_page=50';
$page2='/api/files?item=42&page=2&per_page=50';

[$limitedController]=mediaController([[601,'https://local.example/only.jpg']]);
$limitedController->rateLimited=true;
try { planMedia($limitedController); throw new RuntimeException('Expected rate limit'); }
catch (\ExpressExhibitImporter\Controller\SourceRateLimitException $e) {
    mediaCheck($limitedController->requests===[$page],'429 blocks single-media fallback and further API requests');
}

[$controller]=mediaController([
    [501,'https://archive.example.org/historical/alpha-original.tif'],
    [502,'https://local.example/archive/beta-local.jpg'],
    [503,'https://example.omeka.net/files/original/gamma-current-name.tif'],
]);
$filler=[];
for ($i=0;$i<50;$i++) $filler[]=mediaRecord(1000+$i,'https://example.omeka.net/files/thumbs/decoy-'.$i.'.jpg','https://example.omeka.net/files/original/decoy-'.$i.'.jpg','decoy-'.$i.'.jpg');
$controller->pages[$page]=$filler;
$controller->pages[$page2]=[
    mediaRecord(2001,'https://example.omeka.net/files/thumbnails/alpha-derived.jpg?signature=api-one','https://example.omeka.net/files/original/alpha-current-name.tif','https://archive.example.org/historical/alpha-original.tif'),
    mediaRecord(2002,'https://example.omeka.net/files/thumbnails/beta-derived.jpg?signature=api-two','https://example.omeka.net/files/original/beta-current-name.tif','beta-local.jpg'),
    mediaRecord(2003,'https://example.omeka.net/files/thumbnails/gamma-derived.jpg?signature=api-three&width=200','https://example.omeka.net/files/original/gamma-current-name.tif','unrelated-historical-name.jpg'),
];
$plan=planMedia($controller);
$mediaBlocks=array_values(array_filter($plan['blocks'],fn($b)=>$b['o:layout']==='media'));
mediaCheck(count($mediaBlocks)===1,'gallery yields one ordered media block');
mediaCheck(array_column($mediaBlocks[0]['o:attachment'],'o:media')===[['o:id'=>501],['o:id'=>502],['o:id'=>503]],'unique source matches select each intended local media in exhibition order');
mediaCheck(array_column($mediaBlocks[0]['o:attachment'],'o:caption')===['First caption','Second caption','Third caption'],'attachment captions remain ordered and unchanged');
mediaCheck($mediaBlocks[0]['o:data']['layout']==='horizontal' && $mediaBlocks[0]['o:layout_data']['grid_column_span']==='12','gallery layout settings remain intact');
mediaCheck(count($plan['media_resolutions'])===3 && $plan['media_resolutions'][0]['method']==='Exact Classic file source match','preflight records exact matching method and media IDs');
mediaCheck(!$plan['requires_media_review'] && $plan['media_resolutions'][0]['verification']==='exact','exact source matches do not require fallback approval');
$textBlocks=array_values(array_filter($plan['blocks'],fn($b)=>$b['o:layout']==='html'));
mediaCheck(str_contains($textBlocks[0]['o:data']['html'],'Gallery narrative preserved.'),'gallery narrative remains intact');
mediaCheck($controller->requests===[$page,$page2],'pagination is bounded and repeated attachment lookups use per-operation metadata cache');

[$controller]=mediaController([[601,'https://local.example/only.jpg']]);
$controller->pages[$page]=[];
$plan=planMedia($controller);
mediaCheck($plan['media_resolutions'][0]['media_id']===601 && str_contains($plan['media_resolutions'][0]['method'],'Single-media fallback'),'single-media fallback remains available without a file metadata match');
mediaCheck($plan['requires_media_review'] && $plan['media_resolutions'][0]['verification']==='fallback','unverified single-media selection is explicitly marked for review');

[$budgetController]=mediaController([[601,'https://local.example/only.jpg']]);
$budgetController->budgetLimited=true;
try { planMedia($budgetController); throw new RuntimeException('Expected budget exhaustion'); }
catch (\ExpressExhibitImporter\Service\OperationBudgetException $e) {
    mediaCheck($budgetController->requests===[$page],'budget exhaustion stops media resolution instead of selecting a single-media fallback');
}

[$controller]=mediaController([[602,'https://local.example/only.jpg']]);
$controller->pages[$page]=[['id'=>3002,'item'=>['id'=>42],'file_urls'=>['thumbnail'=>'https://example.omeka.net/files/thumbnails/alpha-derived.jpg']]];
$plan=planMedia($controller);
mediaCheck(str_contains($plan['media_resolutions'][0]['method'],'source metadata unavailable'),'single-media fallback remains available when matched records omit original source fields');

[$controller]=mediaController([[603,'https://local.example/a.jpg'],[604,'https://local.example/b.jpg']]);
$controller->pages[$page]=[mediaRecord(3100,'https://example.omeka.net/files/thumbnails/alpha-derived.jpg?signature=api','https://example.omeka.net/files/original/unmatched.jpg','unmatched.jpg')];
$batch=(new ReflectionMethod(IndexController::class,'batchPlan'))->invoke($controller,'example.omeka.net','/exhibits/show/synthetic','https://example.omeka.net',1);
mediaCheck($batch['blocked'] && $batch['rows'][1]['media_resolution_status']==='missing','batch preflight blocks unresolved media');
mediaCheck($batch['rows'][1]['media_candidates']===[603,604] && count($batch['rows'][1]['media_resolutions'])===0,'batch preflight exposes candidate media IDs and failed resolution');

[$controller]=mediaController([[701,'https://local.example/shared.jpg'],[702,'https://local.example/shared.jpg']]);
$controller->pages[$page]=[mediaRecord(3001,'https://example.omeka.net/files/thumbnails/alpha-derived.jpg?token=x','https://example.omeka.net/files/original/a.jpg','shared.jpg')];
$ambiguous=mediaFails(fn()=>planMedia($controller),'ambiguous','duplicate local source matches are identified as ambiguous');
mediaCheck($ambiguous->candidateMediaIds===[701,702],'ambiguous local candidate media IDs are retained for preflight');

[$controller]=mediaController([[801,'https://local.example/a.jpg'],[802,'https://local.example/b.jpg']]);
$controller->pages[$page]=[mediaRecord(4001,'https://example.omeka.net/files/thumbnails/unrelated.jpg','https://example.omeka.net/files/original/unrelated.jpg','unrelated.jpg')];
$missing=mediaFails(fn()=>planMedia($controller),'missing','nonmatching multi-media item is distinguished as missing');
mediaCheck($missing->candidateMediaIds===[801,802],'unresolved local media candidates are retained');

[$controller]=mediaController([[811,'https://local.example/a.jpg'],[812,'https://local.example/b.jpg']]);
$controller->pages[$page]=[mediaRecord(4101,'https://example.omeka.net/files/thumbnails/alpha-derived.jpg?width=200','https://example.omeka.net/files/original/a.jpg','a.jpg')];
mediaFails(fn()=>planMedia($controller),'missing','non-signature transformation parameters remain part of exact image matching');

[$controller]=mediaController([[901,'https://local.example/a.jpg']]);
$controller->pages[$page]=[mediaRecord(5001,'https://example.omeka.net/files/thumbnails/alpha-derived.jpg','https://example.omeka.net/files/original/a.jpg','a.jpg',99)];
mediaFails(fn()=>planMedia($controller),'missing','incorrect remote parent ownership blocks even a single-media fallback');

[$controller]=mediaController([[1001,'https://local.example/only.jpg']]);
$controller->apiFailure=true;
$plan=planMedia($controller);
mediaCheck(str_contains($plan['media_resolutions'][0]['method'],'API unavailable'),'single-media fallback is retained when the public API fails');

[$controller]=mediaController([[1101,'https://local.example/a.jpg'],[1102,'https://local.example/b.jpg']]);
$controller->apiFailure=true;
mediaFails(fn()=>planMedia($controller),'missing','API failure blocks unresolved multi-media items');

[$controller]=mediaController([[1201,'https://local.example/only.jpg']]);
$controller->pages[$page]=[
    mediaRecord(6001,'https://example.omeka.net/files/thumbnails/alpha-derived.jpg','https://example.omeka.net/files/original/different.jpg','different.jpg'),
];
mediaFails(fn()=>planMedia($controller),'missing','available metadata that contradicts a single-media fallback blocks selection');

[$controller]=mediaController([[1301,'https://local.example/only.jpg']]);
$controller->pages[$page]=[
    mediaRecord(7001,'https://example.omeka.net/files/thumbnails/alpha-derived.jpg','https://example.omeka.net/files/original/a.jpg','a.jpg'),
    mediaRecord(7002,'https://example.omeka.net/files/thumbnails/alpha-derived.jpg?signature=other','https://example.omeka.net/files/original/b.jpg','b.jpg'),
];
mediaFails(fn()=>planMedia($controller),'ambiguous','multiple Classic file records matching one image are ambiguous');

[$controller,$item]=mediaController([[1401,'https://local.example/only.jpg']]);
$item->media()[0]->setOwner(new MediaFixtureItem(999,[]));
$controller->pages[$page]=[];
$ownershipFailed=false;
try { planMedia($controller); }
catch (RuntimeException $e) { $ownershipFailed=str_contains($e->getMessage(),'ownership'); }
mediaCheck($ownershipFailed,'incorrect local media ownership blocks resolution');

echo "Media resolution tests passed\n";
}
