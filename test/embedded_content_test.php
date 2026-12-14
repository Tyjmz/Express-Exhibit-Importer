<?php
namespace Laminas\Mvc\Controller { class AbstractActionController {} }
namespace Laminas\View\Model { class ViewModel {} }
namespace {
require_once __DIR__.'/../src/Controller/IndexController.php';

use ExpressExhibitImporter\Controller\IndexController;

function checkEmbed($condition,$message) {
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
}
function callPrivateEmbed($object,$method,...$args) {
    return (new ReflectionMethod(IndexController::class,$method))->invoke($object,...$args);
}
function failEmbed($callback,$message,$expected) {
    try { $callback(); }
    catch (RuntimeException $e) {
        checkEmbed(str_contains($e->getMessage(),$expected),$message.': '.$e->getMessage());
        return;
    }
    throw new RuntimeException('FAIL: '.$message.' did not fail');
}
class EmbedFixtureDatabase {
    public function fetchAllAssociative($sql,$params) { return [['item_id'=>5]]; }
    public function fetchOne($sql,$params) { return false; }
}
class EmbedFixtureItem {
    public function id() { return 5; }
    public function media() { return [new EmbedFixtureMedia()]; }
}
class EmbedFixtureMedia {
    public function id() { return 9; }
    public function item() { return new EmbedFixtureItem(); }
    public function source() { return 'https://example.omeka.net/files/synthetic-image.jpg'; }
}
class EmbedFixtureApiResponse {
    public function getContent() { return new EmbedFixtureItem(); }
}
class EmbedFixtureApi {
    public function read($type,$id) { return new EmbedFixtureApiResponse(); }
}
class EmbedFixtureController extends IndexController {
    public $body;
    protected function document($host,$path,&$resolvedPath=null) {
        $resolvedPath=$path;
        $doc=new DOMDocument();
        $doc->loadHTML($this->body,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        return $doc;
    }
    protected function fileApiPage($host,$path) {
        return [['id'=>11,'item'=>42,'original_filename'=>'synthetic-image.jpg','file_urls'=>['original'=>'https://example.omeka.net/files/synthetic-image.jpg']]];
    }
}
class EmbedBatchFixtureController extends IndexController {
    public $documents=[];
    protected function document($host,$path,&$resolvedPath=null) {
        $resolvedPath=$path;
        $doc=new DOMDocument();
        $doc->loadHTML($this->documents[$path],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        return $doc;
    }
}
function previewEmbed($fixture) {
    $controller=new EmbedFixtureController(new EmbedFixtureDatabase(),null);
    $controller->body=file_get_contents(__DIR__.'/fixtures/'.$fixture);
    return [$controller,callPrivateEmbed($controller,'preview','example.omeka.net','/exhibits/show/example/timeline','https://example.omeka.net')];
}

$valid='https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID&font=Default&lang=en&initial_zoom=2&height=650';
$checked=IndexController::validateEmbedUrl($valid);
checkEmbed($checked['valid'] && $checked['supported'],'approved TimelineJS URL validates');
checkEmbed($checked['url']===$valid,'TimelineJS configuration parameters are preserved exactly');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com.evil.invalid/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID')['valid']===false,'hostname suffix spoof is rejected');
checkEmbed(IndexController::validateEmbedUrl('http://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID')['valid']===false,'HTTP embed URL is rejected');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com:443/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID')['valid']===false,'explicit port is rejected');
checkEmbed(IndexController::validateEmbedUrl('https://user@cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID')['valid']===false,'userinfo is rejected');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com/libs/other/embed/index.html?source=1SyntheticTimelineSourceID')['valid']===false,'unapproved provider path is rejected');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID&signature=synthetic-secret')['reason']==='Temporary signing credentials are not accepted.','temporary signing credentials are distinguished and rejected');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID&token=synthetic-secret')['url']===null,'credential-bearing URL is not preserved');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID&debug=1')['valid']===false,'unapproved query configuration is rejected');
checkEmbed(IndexController::validateEmbedUrl('javascript:alert(1)')['valid']===false,'executable URL scheme is rejected');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID&height=99999')['valid']===false,'out-of-range configuration is rejected');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=1SyntheticTimelineSourceID&source=1DifferentTimelineSourceID')['valid']===false,'duplicate parameters are rejected');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=https%3A%2F%2Fdocs.google.com%2Fspreadsheets%2Fd%2F1SyntheticSheetID%2Fpubhtml%3Fgid%3D0')['valid'],'published Google Sheets source URL is validated without fetching it');
checkEmbed(IndexController::validateEmbedUrl('https://cdn.knightlab.com/libs/timeline3/latest/embed/index.html?source=https%3A%2F%2Fevil.invalid%2Fdata')['valid']===false,'arbitrary source URL is rejected');

[$controller,$preview]=previewEmbed('timelinejs-embed.html');
checkEmbed(count($preview['embeds'])===1 && $preview['embeds'][0]['valid'],'TimelineJS embed is detected during extraction');
$plan=callPrivateEmbed($controller,'plan',$preview);
checkEmbed($plan['requires_embed_review'],'TimelineJS plan requires administrator approval');
$html=implode("\n",array_column(array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']:['html'=>''],$plan['blocks']),'html'));
checkEmbed(str_contains($html,'TimelineJS interactive content is not embedded'),'fallback explains the native-rendering limitation');
checkEmbed(str_contains($html,'source=1SyntheticTimelineSourceID') && str_contains($html,'font=Default') && str_contains($html,'lang=en') && str_contains($html,'initial_zoom=2') && str_contains($html,'height=650'),'fallback retains every validated configuration parameter');
$escapedValid=htmlspecialchars($valid,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
checkEmbed(str_contains($html,'href="'.$escapedValid.'"'),'fallback is an accessible link to the validated embed');
checkEmbed(!preg_match('~<iframe\b|<script\b|\bonload=|srcdoc=|allowfullscreen|sandbox=~i',$html),'unsafe iframe attributes and executable markup are never migrated');
checkEmbed(str_contains($html,'Timeline narrative is preserved.'),'existing text remains in the planned page');

[$controller,$preview]=previewEmbed('unsupported-embed.html');
checkEmbed(count($preview['embeds'])===1 && !$preview['embeds'][0]['valid'],'unsupported provider is detected');
$plan=callPrivateEmbed($controller,'plan',$preview);
checkEmbed($plan['requires_embed_review']===true,'unsupported external embed requires review');
checkEmbed(str_contains(implode(' ',$plan['warnings']),'Unsupported external embed detected'),'unsupported content loss is reported');
$html=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$plan['blocks']));
checkEmbed(str_contains($html,'Existing narrative remains available.'),'text accompanying unsupported embeds is preserved');
checkEmbed(!str_contains($html,'maps.example.invalid'),'unapproved embed URLs are not emitted as links');

[$controller,$preview]=previewEmbed('timelinejs-inside-gallery.html');
$plan=callPrivateEmbed($controller,'plan',$preview);
$html=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$plan['blocks']));
checkEmbed(str_contains($html,'Open A synthetic nested timeline'),'fallback survives removal of unsupported source layout containers');

$controller=new EmbedFixtureController(new EmbedFixtureDatabase(),new EmbedFixtureApi());
$controller->body=file_get_contents(__DIR__.'/fixtures/timelinejs-with-media.html');
$preview=callPrivateEmbed($controller,'preview','example.omeka.net','/exhibits/show/example/timeline','https://example.omeka.net');
$plan=callPrivateEmbed($controller,'plan',$preview);
$mediaBlocks=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='media'));
checkEmbed(count($mediaBlocks)===1,'existing native media attachment remains planned');
checkEmbed($mediaBlocks[0]['o:attachment'][0]['o:item']['o:id']===5 && $mediaBlocks[0]['o:attachment'][0]['o:media']['o:id']===9,'existing item/media mapping remains intact');
checkEmbed($mediaBlocks[0]['o:attachment'][0]['o:caption']==='Synthetic archival caption','existing media caption remains intact');
$textHtml=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$plan['blocks']));
checkEmbed(str_contains($textHtml,'Existing image narrative.') && str_contains($textHtml,'href='),'media narrative and embed fallback coexist');

[$controller,$preview]=previewEmbed('unsupported-embed-only.html');
failEmbed(fn()=>callPrivateEmbed($controller,'plan',$preview),'unsupported iframe alone cannot create a title-only page','No importable substantive content remains');

[$controller,$preview]=previewEmbed('standalone-embed.html');
checkEmbed(count($preview['standalone_embeds'])===1,'embed outside a source block is detected');
$plan=callPrivateEmbed($controller,'plan',$preview);
$html=implode("\n",array_map(fn($block)=>$block['o:layout']==='html'?$block['o:data']['html']:'',$plan['blocks']));
checkEmbed(str_contains($html,'Open Synthetic timeline outside a content block'),'standalone embed receives an accessible fallback');

$batchController=new EmbedBatchFixtureController(new EmbedFixtureDatabase(),null);
$root='/exhibits/show/example';
$batchController->documents=[
    $root=>file_get_contents(__DIR__.'/fixtures/exhibition-landing-with-timeline.html'),
    $root.'/first'=>file_get_contents(__DIR__.'/fixtures/unsupported-embed-only.html'),
    $root.'/second'=>file_get_contents(__DIR__.'/fixtures/timelinejs-embed.html'),
];
$batch=callPrivateEmbed($batchController,'batchPlan','example.omeka.net',$root,'https://example.omeka.net',1);
checkEmbed($batch['blocked'] && str_contains($batch['rows'][1]['error'],'No importable substantive content remains'),'preflight blocks the candidate that would become an empty page');
checkEmbed(count($batch['rows'][1]['embeds'])===1 && !$batch['rows'][1]['embeds'][0]['valid'],'preflight still reports the unsupported embed on the blocked row');
checkEmbed($batch['requires_embed_review'],'preflight requires administrator review for other supported embeds in the batch');
checkEmbed($batch['rows'][0]['plan']['requires_embed_review'],'landing-page embeds are included in batch administrator review');
$landingHtml=$batch['rows'][0]['plan']['blocks'][1]['o:data']['html'];
checkEmbed(str_contains($landingHtml,'Open Synthetic landing timeline'),'landing-page timeline retains a fallback link');

echo "Embedded content tests passed\n";
}
