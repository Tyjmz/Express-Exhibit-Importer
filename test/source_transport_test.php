<?php
namespace Laminas\Mvc\Controller { class AbstractActionController {} }
namespace Laminas\View\Model { class ViewModel {} }
namespace ExpressExhibitImporter\Controller {
    $responses=[]; $options=[]; $calls=[];
    function curl_init($url) { return (object)['url'=>$url,'options'=>[],'status'=>0,'error'=>'']; }
    function curl_setopt_array($ch,$options) { $ch->options=$options; return true; }
    function curl_exec($ch) {
        global $responses,$options,$calls;
        $options[]=$ch->options; $calls[]=$ch->url;
        $response=array_shift($responses);
        $ch->status=$response['status'];
        foreach (array_merge(['HTTP/1.1 '.$ch->status." Status\r\n"],$response['headers']??[],["\r\n"]) as $header) {
            if (($ch->options[CURLOPT_HEADERFUNCTION])($ch,$header)!==strlen($header)) { $ch->error='header write error'; return false; }
        }
        $body=$response['body']??'';
        if (($ch->options[CURLOPT_WRITEFUNCTION])($ch,$body)!==strlen($body)) { $ch->error='body write error'; return false; }
        return true;
    }
    function curl_getinfo($ch,$option) { return $ch->status; }
    function curl_error($ch) { return $ch->error; }
    function curl_close($ch) {}
}
namespace {
require_once __DIR__.'/../src/Controller/IndexController.php';
use ExpressExhibitImporter\Controller\IndexController;
function checkTransport($condition,$message) { if (!$condition) throw new RuntimeException('FAIL: '.$message); }
function expectTransportFailure($responsesToUse,$expected) {
    global $responses;
    $responses=$responsesToUse;
    try { IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34'); }
    catch (RuntimeException $e) { checkTransport(str_contains($e->getMessage(),$expected),$e->getMessage()); return; }
    throw new RuntimeException('FAIL: expected '.$expected);
}
$responses=[
    ['status'=>302,'headers'=>["Location: /exhibits/show/example/first\r\n","Set-Cookie: session=secret\r\n"]],
    ['status'=>200,'body'=>'content'],
];
$options=[]; $calls=[];
$result=IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34');
checkTransport($result['body']==='content' && count($calls)===2,'transport follows validated redirects');
foreach ($options as $option) {
    checkTransport($option[CURLOPT_FOLLOWLOCATION]===false && $option[CURLOPT_CONNECTTIMEOUT]===8 && $option[CURLOPT_TIMEOUT]===15,'automatic redirects disabled and timeouts preserved');
    checkTransport($option[CURLOPT_RESOLVE]===['example.omeka.net:443:93.184.216.34'] && $option[CURLOPT_PROXY]==='','request pinned to validated IP without proxy');
    checkTransport(!isset($option[CURLOPT_COOKIE]) && !isset($option[CURLOPT_COOKIEFILE]) && !isset($option[CURLOPT_USERPWD]) && !isset($option[CURLOPT_HTTPAUTH]),'no session cookies or credentials configured');
}
expectTransportFailure([['status'=>302,'headers'=>["Location: /exhibits/show/example/first\r\n","Location: /exhibits/show/example/second\r\n"]]],'ambiguous Location');
expectTransportFailure([['status'=>200,'body'=>str_repeat('x',2000001)]],'body write error');
expectTransportFailure([['status'=>200,'headers'=>[str_repeat('x',65537)]]],'headers exceed size limit');
echo "Source transport tests passed\n";
}
