<?php
require __DIR__ . '/multimedia_attachment_test.php';
require __DIR__ . '/runtime/RuntimeController.php';

use ExpressExhibitImporter\RuntimeTest\RuntimeApi;
use ExpressExhibitImporter\RuntimeTest\RuntimeController;
use function ExpressExhibitImporter\RuntimeTest\loadLocalConfig;

function runtimeCheck($condition, $message) {
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
}
function runtimeFails($callback, $message) {
    try { $callback(); } catch (Throwable $e) { return; }
    throw new RuntimeException('FAIL: ' . $message);
}
class RuntimeAction extends RuntimeController {
    public $input;
    public $isPost = false;
    public function params() { return $this->input; }
    public function getRequest() {
        return new class($this->isPost) {
            private $post;
            public function __construct($post) { $this->post = $post; }
            public function isPost() { return $this->post; }
        };
    }
    public function fetchFixture($host, $path) { return $this->sourceFetch($host, $path); }
}
function runtimeAction($scenario) {
    \Laminas\Session\Container::$values = [];
    [, $item] = multimediaController([[1908, 'example.jpg', 'image/jpeg']]);
    $realApi = new BatchActionApi($item);
    $api = new RuntimeApi($realApi);
    $config = ['source'=>'https://example.omeka.net', 'item_id'=>42, 'site_ids'=>[1], 'scenario'=>$scenario];
    $controller = new RuntimeAction(new MultimediaDatabase(), $api, null, $config);
    $api->setController($controller);
    $controller->input = new BatchActionParams();
    return [$controller, $realApi];
}
function runtimeReview($action, $batch) {
    $action->isPost = false;
    $action->input->query = $batch
        ? ['source'=>'https://example.omeka.net', 'mode'=>'batch', 'exhibit'=>'/exhibits/show/eei-safety-fixture', 'site_id'=>1]
        : ['source'=>'https://example.omeka.net', 'mode'=>'preview', 'page'=>'/exhibits/show/eei-safety-fixture/image'];
    return $action->indexAction()->data;
}
function runtimeSubmit($action, $review, $batch, $approve) {
    $action->isPost = true;
    $action->input->query['mode'] = $batch ? 'batch-create' : 'create';
    $action->input->post = [
        'site_id'=>1, 'token'=>$review['token'], 'confirm'=>'yes',
        'fingerprint'=>$batch ? $review['batch']['fingerprint'] : $review['plan']['fingerprint'],
    ];
    if ($approve) $action->input->post['review_media_fallback'] = 'yes';
    return $action->indexAction()->data;
}

$configPath = tempnam(sys_get_temp_dir(), 'eei-runtime-');
$config = ['acknowledgement'=>'OFFLINE TEST ONLY', 'source'=>'https://example.omeka.net', 'item_id'=>42, 'site_ids'=>[1], 'scenario'=>'approval'];
$server = ['REMOTE_ADDR'=>'127.0.0.1', 'SERVER_ADDR'=>'127.0.0.1', 'DOCUMENT_ROOT'=>__DIR__];
try {
    file_put_contents($configPath, json_encode($config, JSON_THROW_ON_ERROR));
    runtimeCheck(loadLocalConfig($server, $configPath) === $config, 'loopback and external configuration are accepted');
    runtimeFails(fn()=>loadLocalConfig($server, ''), 'missing opt-in is rejected');
    runtimeFails(fn()=>loadLocalConfig(array_merge($server, ['REMOTE_ADDR'=>'192.168.1.1']), $configPath), 'remote clients are rejected');
    runtimeFails(fn()=>loadLocalConfig(array_merge($server, ['SERVER_ADDR'=>'192.168.1.1']), $configPath), 'non-loopback server address is rejected');
    runtimeFails(fn()=>loadLocalConfig(array_merge($server, ['HTTP_X_FORWARDED_FOR'=>'127.0.0.1']), $configPath), 'proxy requests are rejected');
    runtimeFails(fn()=>loadLocalConfig(array_merge($server, ['DOCUMENT_ROOT'=>sys_get_temp_dir()]), $configPath), 'web-accessible configuration is rejected');
    $invalid = $config; $invalid['scenario'] = 'production';
    file_put_contents($configPath, json_encode($invalid, JSON_THROW_ON_ERROR));
    runtimeFails(fn()=>loadLocalConfig($server, $configPath), 'unknown scenario is rejected');
    $invalid = $config; $invalid['site_ids'] = [];
    file_put_contents($configPath, json_encode($invalid, JSON_THROW_ON_ERROR));
    runtimeFails(fn()=>loadLocalConfig($server, $configPath), 'empty site allowlist is rejected');
} finally {
    unlink($configPath);
}

foreach ([false, true] as $batch) {
    [$action, $api] = runtimeAction('approval');
    $review = runtimeReview($action, $batch);
    $plan = $batch ? $review['batch']['rows'][1]['plan'] : $review['plan'];
    runtimeCheck(!$review['error'] && $plan['requires_media_review']
        && $plan['media_resolutions'][0]['verification'] === 'fallback', 'fixture yields a fallback');
    $denied = runtimeSubmit($action, $review, $batch, false);
    runtimeCheck(str_contains($denied['error'], 'explicitly approve') && !$api->created, 'server rejects missing approval');
    $review = runtimeReview($action, $batch);
    $created = runtimeSubmit($action, $review, $batch, true);
    runtimeCheck(!$created['error'] && count($api->created) === ($batch ? 2 : 1), 'explicit approval permits fixture creation');
}
[$action, $api] = runtimeAction('preflight-budget');
$limited = runtimeReview($action, true);
runtimeCheck(str_contains($limited['error'], 'request limit exhausted') && $limited['sourceRequestCount'] === 1 && !$api->created, 'preflight stops at one fixture request');
[$action, $api] = runtimeAction('creation-budget');
$review = runtimeReview($action, true);
$limited = runtimeSubmit($action, $review, true, true);
runtimeCheck(str_contains($limited['error'], 'request limit exhausted') && $limited['sourceRequestCount'] === 1 && !$api->created, 'creation revalidation stops before writes');
[$action, $api] = runtimeAction('partial-batch');
$review = runtimeReview($action, true);
$partial = runtimeSubmit($action, $review, true, true);
runtimeCheck(str_contains($partial['error'], 'time budget exhausted') && count($partial['batchCreated']) === 1
    && count($api->created) === 1 && str_contains($partial['error'], 'Some pages were created'), 'partial batch reports one committed page');
[$action, $api] = runtimeAction('approval');
runtimeReview($action, true);
try {
    $action->fetchFixture('example.omeka.net', '/unlisted');
    throw new RuntimeException('Unexpected fixture response');
} catch (LogicException $e) {
    runtimeCheck(str_contains($e->getMessage(), 'Unexpected offline fixture request'), 'unlisted fixture path fails closed');
}
try {
    $action->fetchFixture('other.omeka.net', '/exhibits/show/eei-safety-fixture');
    throw new RuntimeException('Unexpected fixture response');
} catch (LogicException $e) {
    runtimeCheck(str_contains($e->getMessage(), 'Unexpected runtime fixture host'), 'unlisted host fails closed');
}
$action->input->query['mode'] = 'navigation-save';
runtimeFails(fn()=>$action->indexAction(), 'navigation writes are unavailable');
$action->input->query['mode'] = 'batch';
$action->input->query['site_id'] = 999;
runtimeFails(fn()=>$action->indexAction(), 'unapproved destination is rejected');
echo "Runtime harness tests passed\n";
