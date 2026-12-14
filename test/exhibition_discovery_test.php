<?php
namespace Laminas\Mvc\Controller {
    class AbstractActionController {}
}
namespace Laminas\View\Model {
    class ViewModel {}
}
namespace {
require_once __DIR__.'/../src/Controller/IndexController.php';

use ExpressExhibitImporter\Controller\IndexController;

function assertTrue($value,$message) {
    if (!$value) throw new RuntimeException('FAIL: '.$message);
}
function fixture($name) {
    $doc=new DOMDocument();
    $doc->loadHTML(file_get_contents(__DIR__.'/fixtures/'.$name),LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    return $doc;
}

$single=fixture('exhibitions-single.html');
$links=IndexController::extractExhibitionLinks($single,'example.omeka.net','/exhibits/browse');
assertTrue(count($links)===3,'single-page directory finds 3 valid unique exhibits');
assertTrue($links[0]['path']==='/exhibits/show/first-exhibit','single-page order is preserved');
assertTrue(IndexController::extractSourceReportedCount($single)===3,'single-page source count is parsed');
assertTrue(IndexController::normalizeExhibitPath('https://other.omeka.net/exhibits/show/no','example.omeka.net')===null,'cross-host absolute link is rejected');
assertTrue(IndexController::normalizeExhibitPath('/exhibits/show/item.name','example.omeka.net')!==null,'dots and slugs are accepted');

$paginated=fixture('exhibitions-paginated.html');
$pageLinks=IndexController::extractDirectoryPageLinks($paginated,'example.omeka.net','/exhibits/browse');
assertTrue(count($pageLinks)===1 && $pageLinks[0]==='/exhibits/browse?page=2','pagination with extra query parameters is detected');
assertTrue(IndexController::extractSourceReportedCount($paginated)===19,'paginated source count is parsed');

$second=fixture('exhibitions-second-page.html');
$secondLinks=IndexController::extractExhibitionLinks($second,'example.omeka.net','/exhibits/browse');
assertTrue(count($secondLinks)===3,'second page includes new relative and absolute links');
assertTrue($secondLinks[0]['path']==='/exhibits/show/gamma','relative second-page link is normalized');

$incomplete=fixture('exhibitions-incomplete.html');
assertTrue(IndexController::extractSourceReportedCount($incomplete)===19,'pagination summary source count is parsed');
$incompleteLinks=IndexController::extractExhibitionLinks($incomplete,'example.omeka.net','/exhibits/browse');
assertTrue(count($incompleteLinks)===1,'incomplete fixture discovers only one link');
assertTrue(IndexController::extractSourceReportedCount($incomplete)>count($incompleteLinks),'incomplete discovery produces a mismatch warning condition');

$invalid=fixture('exhibitions-single.html');
assertTrue(count(IndexController::extractDirectoryPageLinks($invalid,'example.omeka.net'))===0,'unrelated links are not treated as pagination');

$controller=new IndexController(null,null);
$network=$controller->discoverExhibitions('example.omeka.net','https://example.omeka.net',function($host,$path) {
    throw new RuntimeException('connection timed out');
});
assertTrue($network['network_error'],'network failure is reported');
assertTrue(count($network['exhibits'])===0,'network failure produces no invented exhibitions');
assertTrue(count($network['notes'])>=2,'network failure and fallback are documented');

$calls=[];
try {
    $controller->discoverExhibitions('example.omeka.net','https://example.omeka.net',function($host,$path) use (&$calls) {
        $calls[]=$path;
        throw new \ExpressExhibitImporter\Controller\SourceRateLimitException('HTTP 429');
    });
    throw new RuntimeException('Expected rate limit');
} catch (\ExpressExhibitImporter\Controller\SourceRateLimitException $e) {
    assertTrue($calls===['/exhibits/browse'],'discovery stops without trying its fallback on HTTP 429');
}
echo "Exhibition discovery tests passed\n";
}
