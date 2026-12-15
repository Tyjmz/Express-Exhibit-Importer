<?php
namespace Laminas\Mvc\Controller { class AbstractActionController {} }
namespace Laminas\View\Model { class ViewModel {} }
namespace {
require_once __DIR__.'/../src/Controller/IndexController.php';
use ExpressExhibitImporter\Controller\IndexController;

function check($condition,$message) {
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
}
function fails($callback,$message,$expected) {
    try { $callback(); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(),$expected),$message.': '.$e->getMessage()); return; }
    throw new RuntimeException('FAIL: '.$message.' did not fail');
}
function fetchFixture($responses,$start='/exhibits/show/example',$ips=['93.184.216.34']) {
    $requests=[]; $resolutions=0;
    $result=IndexController::fetchSource('example.omeka.net',$start,
        function($host) use (&$resolutions,$ips) { return $ips[min($resolutions++,count($ips)-1)]; },
        function($host,$path,$ip) use (&$requests,$responses) {
            $requests[]=$path;
            if (!isset($responses[$path])) throw new RuntimeException('Unexpected request: '.$path);
            return $responses[$path];
        });
    return [$result,$requests,$resolutions];
}
function redirect($location) { return ['status'=>302,'location'=>$location,'body'=>'']; }
function ok($body='ok') { return ['status'=>200,'body'=>$body]; }

$root='/exhibits/show/example'; $first=$root.'/first';
foreach ([$root.'/first','https://example.omeka.net'.$first,'example/first','//example.omeka.net:443'.$first] as $location) {
    [$response,$requests,$resolutions]=fetchFixture([$root=>redirect($location),$first=>ok()]);
    check($response['path']===$first && $response['body']==='ok','same-host redirect resolves');
    check($requests===[$root,$first] && $resolutions===2,'each redirect hop is resolved and requested');
}
[$response,$requests]=fetchFixture([$root=>ok('landing')]);
check($response['path']===$root && $response['body']==='landing' && count($requests)===1,'non-redirecting exhibition is unchanged');
fails(fn()=>fetchFixture([$root=>redirect($first),$first=>redirect($root)]),'loop','loop');
$chain=[]; for ($i=0;$i<=5;$i++) $chain[$root.'/p'.$i]=redirect($root.'/p'.($i+1));
fails(fn()=>fetchFixture($chain,$root.'/p0'),'six redirects','five hops');
$chain[$root.'/p5']=ok();
check(fetchFixture($chain,$root.'/p0')[0]['path']===$root.'/p5','five redirects permitted');
foreach ([
    ['https://other.omeka.net'.$first,'hostname'],
    ['http://example.omeka.net'.$first,'HTTPS'],
    ['https://127.0.0.1'.$first,'hostname'],
    ['https://example.omeka.net:444'.$first,'port'],
    ['https://user:pass@example.omeka.net'.$first,'credentials'],
    ['/exhibits/show/other/first','outside'],
    [$root.'/%2e%2e/other','unsafe'],
    [$root.'/%2fother','unsafe'],
    [$root.'/bad%zz','malformed'],
    [$root.'/item/42','item URLs'],
    [$first.'?x=1','query'],
] as [$location,$reason]) fails(fn()=>fetchFixture([$root=>redirect($location)]),'rejected '.$location,$reason);
fails(fn()=>fetchFixture([$root=>redirect($first),$first=>ok()],$root,['93.184.216.34','192.168.1.1']),'private address on redirect','public IPv4');
foreach (['127.0.0.1','169.254.169.254','100.64.0.1','198.18.0.1','224.0.0.1'] as $ip) {
    fails(fn()=>fetchFixture([$root=>ok()],$root,[$ip]),'nonpublic address '.$ip,'public IPv4');
}
fails(fn()=>fetchFixture([$root=>['status'=>404,'body'=>'']]),'404 diagnostic','HTTP 404');
fails(fn()=>fetchFixture([$root=>['status'=>302,'body'=>'']]),'missing location','Location');
[$response]=fetchFixture(['/exhibits/browse'=>redirect('?page=2'),'/exhibits/browse?page=2'=>ok()],'/exhibits/browse');
check($response['path']==='/exhibits/browse?page=2','directory query redirect');
fails(fn()=>fetchFixture(['/exhibits/browse'=>redirect($root)],'/exhibits/browse'),'directory cannot redirect to an exhibition','directory');
fails(fn()=>fetchFixture(['/exhibits/browse'=>redirect('?api_key=secret')],'/exhibits/browse'),'credentials in directory query rejected','pagination queries');

class FixtureDatabase {
    public $slugs=[];
    public function fetchOne($sql,$params) { return str_contains($sql,'navigation') ? '[]' : false; }
    public function fetchAssociative($sql,$params) {
        $this->slugs[]=$params[1];
        return ['id'=>count($this->slugs),'title'=>$params[1],'is_public'=>0];
    }
}
class FixtureController extends IndexController {
    public $responses=[];
    protected function document($host,$path,&$resolvedPath=null) {
        [$response]=fetchFixture($this->responses,$path);
        $resolvedPath=$response['path'];
        $doc=new \DOMDocument();
        $doc->loadHTML($response['body'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        return $doc;
    }
}
function invokePrivate($object,$method,...$args) {
    return (new ReflectionMethod(IndexController::class,$method))->invoke($object,...$args);
}
$page=file_get_contents(__DIR__.'/fixtures/redirected-exhibition-page.html');
$landing=file_get_contents(__DIR__.'/fixtures/exhibition-landing.html');
$second=$root.'/second';
$db=new FixtureDatabase(); $controller=new FixtureController($db,null);
$controller->responses=[$root=>redirect($first),$first=>ok($page),$second=>ok($page)];
$doc=new DOMDocument(); $doc->loadHTML($page,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
$pages=invokePrivate($controller,'exhibitionPages',$doc,'example.omeka.net',$root,$first,false);
check(array_keys($pages)===[$first,$second],'redirected first page included once in discovery, even when linked');
$preview=invokePrivate($controller,'preview','example.omeka.net',$root,'https://example.omeka.net');
check($preview['url']==='https://example.omeka.net'.$root && $preview['resolved_url']==='https://example.omeka.net'.$first,'preview retains original identity and final URL');
$batch=invokePrivate($controller,'batchPlan','example.omeka.net',$root,'https://example.omeka.net',1);
check(!$batch['blocked'] && array_column($batch['rows'],'url')===['https://example.omeka.net'.$first,'https://example.omeka.net'.$second],'redirected first page is imported once, not as landing');
check(!in_array('Landing preview extracts paragraphs only; check credits and other content.',$batch['rows'][0]['plan']['warnings'],true),'first page uses full content planner');
$nav=invokePrivate($controller,'navigationPlan','example.omeka.net',$root,'https://example.omeka.net',1);
check(count($nav['rows'])===2 && count($nav['navigation'][0]['links'])===1,'navigation uses first content page as root');
$controller->responses[$root]=ok($landing);
$batch=invokePrivate($controller,'batchPlan','example.omeka.net',$root,'https://example.omeka.net',1);
check(!$batch['blocked'] && count($batch['rows'])===3 && $batch['rows'][0]['url']==='https://example.omeka.net'.$root,'existing landing page remains distinct');
check(!in_array('Landing preview extracts paragraphs only; check credits and other content.',$batch['rows'][0]['plan']['warnings'],true),'existing landing uses the supported narrative extractor without a paragraph-only limitation');
$controller->responses[$second]=redirect($first);
$batch=invokePrivate($controller,'batchPlan','example.omeka.net',$root,'https://example.omeka.net',1);
check($batch['blocked'] && str_contains($batch['rows'][2]['error'],'redirects to another candidate'),'other aliases block duplicate import');
echo "Redirect tests passed\n";
}
