<?php
namespace Laminas\Mvc\Controller { class AbstractActionController {} }
namespace Laminas\View\Model { class ViewModel {} }
namespace Laminas\Session { class Container {
    public static $values=[];
    public function __get($key) { return self::$values[$key]??null; }
    public function __set($key,$value) { self::$values[$key]=$value; }
} }
namespace Omeka\File\Store { class Local {
    private $path;
    public function __construct($path) { $this->path=$path; }
    public function getLocalPath($path) { return $this->path.'/'.$path; }
} }
namespace {
require_once __DIR__.'/../src/Controller/IndexController.php';

use ExpressExhibitImporter\Controller\IndexController;

function nwCheck($condition,$message) {
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
}
class NwDb {
    public function fetchAllAssociative($sql,$params) { return []; }
    public function fetchOne($sql,$params) { return false; }
}
class NwApi {
    public function read($type,$id) { throw new RuntimeException('Unexpected API read'); }
}
class NwController extends IndexController {
    public $html;
    protected function document($host,$path,&$resolvedPath=null) {
        $resolvedPath=$path;
        $doc=new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">'.$this->html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        return $doc;
    }
    protected function fileApiPage($host,$path) { return []; }
}
function nwPreview($fixture) {
    $controller=new NwController(new NwDb(),new NwApi());
    $controller->html=file_get_contents(__DIR__.'/fixtures/'.$fixture);
    $preview=(new ReflectionMethod(IndexController::class,'preview'))->invoke(
        $controller,'example.omeka.net','/exhibits/show/synthetic/page','https://example.omeka.net'
    );
    return [$controller,$preview];
}

[$nestedController,$nestedPreview]=nwPreview('nw-nested-captions.html');
$attachments=$nestedPreview['blocks'][0]['attachments'];
nwCheck(count($attachments)===2,'nested sibling fixture retains two image attachments');
nwCheck(str_contains($attachments[0]['caption'],'Original item 69 historical context.'),'nested item 69 caption uses the leaf caption container');
nwCheck(str_contains($attachments[1]['caption'],'Original item 58 survivor context.'),'nested item 58 caption uses the leaf nested container');

[$madleyController,$madleyPreview]=nwPreview('nw-madley-audio.html');
nwCheck(count($madleyPreview['blocks'][0]['attachments'])===1,'Madley MP3 is extracted as a native audio attachment');
nwCheck($madleyPreview['blocks'][0]['attachments'][0]['type']==='audio','Madley MP3 attachment type is audio');
nwCheck($madleyPreview['blocks'][0]['attachments'][0]['fallback_filename']==='Madley_Tolowa.mp3','Madley MP3 fallback filename is retained');
nwCheck(str_contains($madleyPreview['blocks'][0]['attachments'][0]['caption'],'Benjamin Madley'),'Madley MP3 sibling caption is associated');

[$emptyController,$emptyPreview]=nwPreview('nw-empty-definition.html');
nwCheck($emptyPreview['empty_source'],'sanitized definition fixture is detected as structurally empty');

$describePdfViewer=new ReflectionMethod(IndexController::class,'describePdfViewer');
$viewerUrl='https://example.omeka.net/plugins/PdfEmbed/views/shared/pdf-embed-js/web/viewer.html?file=https%3A%2F%2Fexample.invalid%2Farchive%2Ffiles%2Ftarget.pdf';
$viewer=$describePdfViewer->invoke(null,$viewerUrl,'example.omeka.net','https://example.omeka.net/exhibits/show/synthetic/page');
nwCheck($viewer['valid'],'encoded PDF iframe file parameter resolves to an exact HTTPS PDF identity');
nwCheck($viewer['source_identity']==='https://example.invalid/archive/files/target.pdf','encoded PDF identity uses the decoded stored file URL');

$renamed=$describePdfViewer->invoke(null,$viewerUrl,'example.omeka.net','https://example.omeka.net/exhibits/show/synthetic/page');
nwCheck($renamed['valid'],'PDF viewer regression remains independent of filename-only matching');

echo "NW Genocide compatibility fixtures passed\n";
}
