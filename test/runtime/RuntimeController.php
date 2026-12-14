<?php
namespace ExpressExhibitImporter\RuntimeTest;

use ExpressExhibitImporter\Controller\IndexController;
use ExpressExhibitImporter\Service\OperationBudget;

/**
 * This branch is a deliberately non-production runtime harness.
 * The controller factory refuses to run without the local-only configuration.
 */
function loadLocalConfig(array $server, $configPath): array
{
    foreach (['REMOTE_ADDR', 'SERVER_ADDR'] as $key) {
        if (!in_array($server[$key] ?? null, ['127.0.0.1', '::1'], true)) {
            throw new \RuntimeException('Runtime test requires a direct loopback connection.');
        }
    }
    foreach (['HTTP_FORWARDED', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_REAL_IP'] as $key) {
        if (isset($server[$key])) throw new \RuntimeException('Runtime test does not allow proxy headers.');
    }
    $path = is_string($configPath) && $configPath !== '' ? realpath($configPath) : false;
    $documentRoot = isset($server['DOCUMENT_ROOT']) ? realpath($server['DOCUMENT_ROOT']) : false;
    $moduleRoot = realpath(dirname(__DIR__, 2));
    if (!$path || !is_file($path) || !$documentRoot || !$moduleRoot) {
        throw new \RuntimeException('Runtime test configuration and document root must exist.');
    }
    $normalize = static fn($value) => rtrim(strtolower(str_replace('\\', '/', $value)), '/');
    $path = $normalize($path);
    foreach ([$documentRoot, $moduleRoot] as $root) {
        $root = $normalize($root);
        if ($path === $root || str_starts_with($path, $root . '/')) {
            throw new \RuntimeException('Runtime test configuration must be outside the web and module roots.');
        }
    }
    $config = json_decode((string) file_get_contents($configPath), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($config)
        || ($config['acknowledgement'] ?? null) !== 'OFFLINE TEST ONLY'
        || !is_string($config['source'] ?? null)
        || !preg_match('~^https://[a-z0-9][a-z0-9-]*\.omeka\.net$~D', $config['source'])
        || !is_int($config['item_id'] ?? null) || $config['item_id'] < 1 || $config['item_id'] > 2147483647
        || !is_array($config['site_ids'] ?? null) || !$config['site_ids']
        || count(array_filter($config['site_ids'], static fn($id) => !is_int($id) || $id < 1)) !== 0
        || !in_array($config['scenario'] ?? null, ['approval', 'preflight-budget', 'creation-budget', 'partial-batch'], true)) {
        throw new \RuntimeException('Invalid runtime test configuration.');
    }
    return $config;
}

class RuntimeApi
{
    private $api;
    private $controller;
    public function __construct($api) { $this->api = $api; }
    public function setController(RuntimeController $controller) { $this->controller = $controller; }
    public function search(...$args) { return $this->api->search(...$args); }
    public function read(...$args) { return $this->api->read(...$args); }
    public function create(...$args)
    {
        if (($args[0] ?? null) !== 'site_pages' || !$this->controller) {
            throw new \LogicException('Unexpected runtime test API create.');
        }
        $result = $this->api->create(...$args);
        $this->controller->afterFixturePageCreated();
        return $result;
    }
}

class RuntimeController extends IndexController
{
    private $fixtureConfig;
    private $firstFixtureRequest = true;
    private $createdCount = 0;
    public function __construct($db, $api, $purifier, array $config)
    {
        parent::__construct($db, $api, $purifier);
        $this->fixtureConfig = $config;
    }
    private function budgetProperty(): \ReflectionProperty
    {
        return new \ReflectionProperty(IndexController::class, 'operationBudget');
    }
    public function indexAction()
    {
        $this->firstFixtureRequest = true;
        $this->createdCount = 0;
        $mode = $this->params()->fromQuery('mode', '');
        $source = $this->params()->fromQuery('source', '');
        if (!in_array($mode, ['', 'match', 'preview', 'create', 'batch', 'batch-create'], true)
            || ($mode !== '' && $source !== $this->fixtureConfig['source'])
            || ($source !== '' && $source !== $this->fixtureConfig['source'])) {
            throw new \RuntimeException('Runtime test permits only the configured fixture source and test operations.');
        }
        $siteId = in_array($mode, ['create', 'batch-create'], true)
            ? $this->params()->fromPost('site_id')
            : ($mode === 'batch' ? $this->params()->fromQuery('site_id', 0) : 0);
        if ($siteId !== 0 && $siteId !== '0' && $siteId !== ''
            && (!ctype_digit((string) $siteId) || !in_array((int) $siteId, $this->fixtureConfig['site_ids'], true))) {
            throw new \RuntimeException('Runtime test destination is not in the local site allowlist.');
        }
        if (in_array($mode, ['create', 'batch-create'], true) && !$siteId) {
            throw new \RuntimeException('Runtime test destination is required.');
        }
        $view = parent::indexAction();
        $view->setVariable('runtimeScenario', $this->fixtureConfig['scenario']);
        return $view;
    }
    protected function sourceFetch($host, $path)
    {
        if ('https://' . $host !== $this->fixtureConfig['source']) {
            throw new \LogicException('Unexpected runtime fixture host.');
        }
        $mode = $this->params()->fromQuery('mode', '');
        $scenario = $this->fixtureConfig['scenario'];
        if ($this->firstFixtureRequest) {
            $this->firstFixtureRequest = false;
            if (($scenario === 'preflight-budget' && $mode === 'batch')
                || ($scenario === 'creation-budget' && $mode === 'batch-create')) {
                $this->budgetProperty()->setValue($this, new OperationBudget(25, 1));
            }
        }
        $budget = $this->budgetProperty()->getValue($this);
        $budget->beforeRequest();
        $root = '/exhibits/show/eei-safety-fixture';
        $page = $root . '/image';
        $itemId = $this->fixtureConfig['item_id'];
        if ($path === $root) {
            $body = '<h1>Safety fixture</h1><div id="content"><p>Synthetic landing narrative.</p>'
                . '<a href="' . $page . '">Image page</a></div>';
        } elseif ($path === $page) {
            $body = '<h1>Image page</h1><div id="exhibit-blocks"><div class="exhibit-block layout-file-text">'
                . '<div class="exhibit-items"><div class="exhibit-item"><a href="/items/show/' . $itemId . '">'
                . '<img src="/files/eei-synthetic.jpg" alt="Synthetic image"></a></div></div>'
                . '<p>Synthetic narrative.</p></div></div>';
        } elseif ($path === '/api/files?item=' . $itemId . '&page=1&per_page=50') {
            $body = '[]';
        } else {
            throw new \LogicException('Unexpected offline fixture request: ' . $path);
        }
        return ['body' => $body, 'path' => $path];
    }
    public function afterFixturePageCreated(): void
    {
        ++$this->createdCount;
        if ($this->fixtureConfig['scenario'] === 'partial-batch'
            && $this->params()->fromQuery('mode', '') === 'batch-create'
            && $this->createdCount === 1) {
            $this->budgetProperty()->setValue($this, new OperationBudget(0));
        }
    }
}
