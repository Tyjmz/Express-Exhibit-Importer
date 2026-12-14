<?php
namespace Laminas\Mvc\Controller { class AbstractActionController {} }
namespace Laminas\View\Model { class ViewModel {} }
namespace ExpressExhibitImporter\Service {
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
use ExpressExhibitImporter\Controller\SourceRateLimitException;
use ExpressExhibitImporter\Service\OperationBudget;
use ExpressExhibitImporter\Service\OperationBudgetException;
function checkTransport($condition,$message) { if (!$condition) throw new RuntimeException('FAIL: '.$message); }
function expectTransportFailure($responsesToUse,$expected) {
    global $responses;
    $responses=$responsesToUse;
    try { IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34'); }
    catch (RuntimeException $e) { checkTransport(str_contains($e->getMessage(),$expected),$e->getMessage()); return; }
    throw new RuntimeException('FAIL: expected '.$expected);
}
function expectApiTransportFailure($path,$responsesToUse,$expected) {
    global $responses;
    $responses=$responsesToUse;
    try { IndexController::fetchSource('example.omeka.net',$path,fn($host)=>'93.184.216.34'); }
    catch (RuntimeException $e) { checkTransport(str_contains($e->getMessage(),$expected),$e->getMessage()); return; }
    throw new RuntimeException('FAIL: expected API request failure '.$expected);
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
$responses=[['status'=>200,'body'=>'[]']]; $options=[]; $calls=[];
$apiResponse=IndexController::fetchSource('example.omeka.net','/api/files?item=42&page=2&per_page=50',fn($host)=>'93.184.216.34');
checkTransport($apiResponse['body']==='[]' && $calls===['https://example.omeka.net/api/files?item=42&page=2&per_page=50'],'public files endpoint is available through pinned transport');
checkTransport($options[0][CURLOPT_RESOLVE]===['example.omeka.net:443:93.184.216.34'] && $options[0][CURLOPT_FOLLOWLOCATION]===false,'API requests retain DNS pinning and manual redirect validation');
expectApiTransportFailure('/api/items?item=42',[['status'=>200,'body'=>'[]']],'Invalid source request path');
expectApiTransportFailure('/api/files?item=42&api_key=secret',[['status'=>200,'body'=>'[]']],'Invalid Classic Files API request');
expectApiTransportFailure('/api/files?item=42&item=43',[['status'=>200,'body'=>'[]']],'Invalid Classic Files API request');
expectApiTransportFailure('/api/files?item=42&page=21&per_page=50',[['status'=>200,'body'=>'[]']],'Invalid Classic Files API request');
expectApiTransportFailure('/api/files?item=42&page=1&per_page=50',[['status'=>302,'headers'=>["Location: /api/items?item=42\r\n"]]],'expected Classic Files API endpoint');
expectTransportFailure([['status'=>302,'headers'=>["Location: /exhibits/show/example/first\r\n","Location: /exhibits/show/example/second\r\n"]]],'ambiguous Location');
expectTransportFailure([['status'=>200,'body'=>str_repeat('x',2000001)]],'body write error');
expectTransportFailure([['status'=>200,'headers'=>[str_repeat('x',65537)]]],'headers exceed size limit');
$before=time();
$responses=[['status'=>429,'headers'=>["Retry-After: 120\r\n"],'body'=>str_repeat('x',2000001)]]; $calls=[];
try { IndexController::fetchSource('example.omeka.net','/api/files?item=42&page=1&per_page=50',fn($host)=>'93.184.216.34'); throw new RuntimeException('Expected rate limit'); }
catch (SourceRateLimitException $e) {
    checkTransport($e->retryAt >= $before+120 && $e->retryAt <= time()+120,'numeric Retry-After yields a retry deadline');
    checkTransport(str_contains($e->getMessage(),'HTTP 429') && str_contains($e->getMessage(),'120 seconds') && str_contains($e->getMessage(),'/api/files') && !str_contains($e->getMessage(),'item=42'),'rate limit diagnostic includes safe path and guidance');
}
checkTransport(count($calls)===1,'429 is not automatically retried, even with a large response body');
$deadline=time()+3600; $date=gmdate('D, d M Y H:i:s',$deadline).' GMT';
$responses=[['status'=>429,'headers'=>["Retry-After: $date\r\n"]]];
try { IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34'); throw new RuntimeException('Expected rate limit'); }
catch (SourceRateLimitException $e) { checkTransport($e->retryAt===$deadline && str_contains($e->getMessage(),$date),'HTTP-date Retry-After is reported and enforced'); }
foreach ([gmdate('l, d-M-y H:i:s',$deadline).' GMT',gmdate('D M ', $deadline).sprintf('%2d',gmdate('j',$deadline)).gmdate(' H:i:s Y',$deadline)] as $date) {
    $responses=[['status'=>429,'headers'=>["Retry-After: $date\r\n"]]];
    try { IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34'); throw new RuntimeException('Expected rate limit'); }
    catch (SourceRateLimitException $e) { checkTransport($e->retryAt===$deadline,'obsolete HTTP-date format is accepted'); }
}
foreach ([
    ["Retry-After: nonsense\r\n"],
    ["Retry-After: Mon, 31 Feb 2025 12:00:00 GMT\r\n"],
    ["Retry-After: 10\r\n","Retry-After: 20\r\n"],
    [],
] as $headers) {
    $responses=[['status'=>429,'headers'=>$headers]];
    try { IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34'); throw new RuntimeException('Expected rate limit'); }
    catch (SourceRateLimitException $e) { checkTransport($e->retryAt===null && str_contains($e->getMessage(),'contact the source administrator'),'missing, invalid, or ambiguous Retry-After gives conservative guidance'); }
}
$responses=[['status'=>302,'headers'=>["Location: /exhibits/show/example/first\r\n","Retry-After: 100\r\n"]],['status'=>429]]; $calls=[];
try { IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34'); throw new RuntimeException('Expected rate limit'); }
catch (SourceRateLimitException $e) { checkTransport($e->retryAt===null && count($calls)===2,'redirect headers do not leak into a later 429'); }
$responses=[['status'=>429,'headers'=>["Retry-After: 10\r\n",str_repeat('x',65537)]]]; $calls=[];
try { IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34'); throw new RuntimeException('Expected rate limit'); }
catch (SourceRateLimitException $e) { checkTransport($e->retryAt===null && count($calls)===1,'429 remains fatal when response headers exceed the limit'); }

$budget=new OperationBudget(25,1);
$responses=[['status'=>200,'body'=>'ok']]; $options=[]; $calls=[];
IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34',null,$budget);
checkTransport($budget->requests()===1 && $options[0][CURLOPT_TIMEOUT_MS]<=15000 && $options[0][CURLOPT_CONNECTTIMEOUT_MS]<=8000,'live transport caps timeouts to the operation deadline');
$budget=new OperationBudget(25,1);
$budgetCalls=[];
try {
    IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34',function($host,$path) use (&$budgetCalls) {
        $budgetCalls[]=$path;
        return ['status'=>302,'location'=>'/exhibits/show/example/first'];
    },$budget);
    throw new RuntimeException('Expected request budget exhaustion');
} catch (OperationBudgetException $e) {
    checkTransport(str_contains($e->getMessage(),'request limit') && count($budgetCalls)===1 && $budget->requests()===1,'redirects consume the shared request budget and stop before another request');
}
foreach ([
    [new OperationBudget(0),'time budget'],
    [new OperationBudget(25,80,0,0),'memory budget'],
] as [$exhausted,$expected]) {
    $budgetCalls=[];
    try {
        IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34',function() use (&$budgetCalls) { $budgetCalls[]=true; },$exhausted);
        throw new RuntimeException('Expected budget exhaustion');
    } catch (OperationBudgetException $e) {
        checkTransport(str_contains($e->getMessage(),$expected) && !$budgetCalls,'exhausted time or memory budget prevents source requests');
    }
}
$oldMemoryLimit=ini_get('memory_limit');
ini_set('memory_limit','64M');
try {
    (new OperationBudget(25,80,67108864,PHP_INT_MAX))->check();
    throw new RuntimeException('Expected reserved memory headroom exhaustion');
} catch (OperationBudgetException $e) {
    checkTransport(str_contains($e->getMessage(),'headroom'),'configured PHP memory limit preserves reserved headroom');
} finally {
    ini_set('memory_limit',$oldMemoryLimit);
}
try {
    (new OperationBudget(25,80,0,1024))->checkAdditionalMemory(1024);
    throw new RuntimeException('Expected parsing memory budget exhaustion');
} catch (OperationBudgetException $e) {
    checkTransport(str_contains($e->getMessage(),'memory budget'),'estimated parsing allocations are checked before parsing');
}
$budget=new OperationBudget(0.01,1);
try {
    IndexController::fetchSource('example.omeka.net','/exhibits/show/example',fn($host)=>'93.184.216.34',function() {
        usleep(30000);
        return ['status'=>429,'retry_after'=>'120'];
    },$budget);
    throw new RuntimeException('Expected rate limit');
} catch (SourceRateLimitException $e) {
    checkTransport($e->retryAt!==null && $budget->requests()===1,'429 takes precedence over a budget deadline and preserves cooldown');
}
echo "Source transport tests passed\n";
}
