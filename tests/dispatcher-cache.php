<?php
/** Run: php tests/dispatcher-cache.php [path/to/vendor/autoload.php] */
declare(strict_types=1);
$autoload = $argv[1] ?? dirname(__DIR__) . '/vendor/autoload.php';
if (!isset($argv[2])) {
    foreach (['metadata', 'route', 'action', 'warm-route', 'warm-action', 'blocked-direct', 'blocked-route', 'missing', 'expiry', 'version', 'concurrent'] as $mode) {
        $process = proc_open([PHP_BINARY, __FILE__, $autoload, $mode], [STDIN, STDOUT, STDERR], $pipes);
        if (!is_resource($process) || proc_close($process) !== 0) { exit(1); }
    }
    exit(0);
}
require $autoload;
// Test this checkout even when dependencies come from a consuming application.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Frootbox\\MVC\\')) {
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, 13)) . '.php';
        if (is_file($file)) { require $file; }
    }
}, true, true);
$mode = $argv[2] ?? 'metadata';
function check(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$root = sys_get_temp_dir() . '/mvc-cache-test-' . bin2hex(random_bytes(6));
mkdir($root . '/src/Controller/Link', 0700, true);
$root = realpath($root) . '/';
define('CORE_DIR', $root);
$fixture = <<<'FIXTURE'
<?php
namespace CacheTest\Controller\Link;
/**
 * @access Public
 */
class Controller extends \Frootbox\MVC\AbstractController {
    public function getPath(): string { return __DIR__ . '/'; }
    /**
     * @access Public
     * @route link/{ObjectType}/{ObjectId}
     * @methods POST, PUT
     * @original original-link
     */
    public function dispatchAction(): void {}
    /**
     * @access Public
     * @route Link/alias
     */
    public function aliasTargetAction(): void {}
    public function privateAction(): void {}
}
FIXTURE;
file_put_contents($root . 'src/Controller/Link/Controller.php', $fixture);
require $root . 'src/Controller/Link/Controller.php';
$_SERVER = array_merge($_SERVER, [
    'SCRIPT_NAME'=>'/index.php', 'REQUEST_URI'=>in_array($mode, ['action', 'warm-action'], true) ? '/Link/alias' : '/link/request/9710?report404=1',
    'REQUEST_METHOD'=>'POST', 'SERVER_NAME'=>'localhost', 'SERVER_PORT'=>80, 'REQUEST_TIME'=>time(),
]);
$_GET = [];
class CacheTestDispatcher extends Frootbox\MVC\Dispatcher {
    public bool $replaceAfterWrite = false;
    public bool $failWrite = false;
    public int $writes = 0;
    public function version(string $version): void { $this->options['controllerCacheVersion'] = $version; }
    public function rebuild(): void { $this->buildControllerCache(); }
    protected function writeCacheFile(string $path, string $source): void {
        if ($this->failWrite) { throw new RuntimeException('Simulated write failure'); }
        parent::writeCacheFile($path, $source);
        ++$this->writes;
        file_put_contents(CORE_DIR . 'builds.log', "built\n", FILE_APPEND | LOCK_EX);
        if ($this->replaceAfterWrite) {
            // Deterministically simulate another writer replacing the cache
            // between publication and the routing fallback's next read.
            parent::writeCacheFile($path, '<?php return [];');
        }
    }
}
$cleanup = static function () use ($root): void {
    if (!is_dir($root)) return;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($root);
};
try {
    $container = new DI\Container();
    $container->set(Frootbox\Config\Config::class, new Frootbox\Config\Config());
    $dispatcher = new CacheTestDispatcher($container, ['namespace'=>'CacheTest', 'cachepath'=>$root.'cache/']);
    $controller = new CacheTest\Controller\Link\Controller();
    if (str_starts_with($mode, 'blocked-')) {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        if ($mode === 'blocked-direct') $_SERVER['REQUEST_URI'] = '/Link/DISPATCH';
        register_shutdown_function($cleanup);
        register_shutdown_function(static function (): void {
            check(http_response_code() === 405, 'Disallowed request must end with 405');
        });
        $dispatcher->getControllerFromRequest();
        throw new LogicException('Disallowed request reached the action');
    }
    if ($mode === 'metadata') {
        $entry = $dispatcher->getControllerCache($controller);
        check($entry['methods']['dispatchAction']['httpMethods'] === ['POST', 'PUT'], 'Cache allowed HTTP methods');
        check(isset($entry['methods']['dispatchAction']['routes']), 'Cold cache must include routes');
        check($entry['access'] === 'Public', 'Preserve controller access');
        check($entry['methods']['dispatchAction']['access'] === 'Public', 'Preserve action access');
        check(!isset($entry['methods']['privateAction']['access']), 'Private actions must remain private');
        check($entry['methods']['aliasTargetAction']['routes'][0]['original'] === null, 'Original annotations must not leak');
        touch($controller->getPath().'Controller.php', time()+10);
        clearstatcache();
        $entry = $dispatcher->getControllerCache($controller);
        check(isset($entry['methods']['dispatchAction']['routes']), 'Stale cache refresh must preserve routes');
        $dispatcher->rebuild();
        $dispatcher->rebuild();
        $disk = require $root.'cache/system/controller.php';
        check(isset($disk[get_class($controller)]['methods']['dispatchAction']['routes']), 'Disk cache must contain routes');
        $dispatcher->failWrite = true;
        try { $dispatcher->rebuild(); throw new LogicException('Expected write failure'); }
        catch (RuntimeException $e) { check($e->getMessage() === 'Simulated write failure', 'Expected simulated failure'); }
        $lock = fopen($root.'cache/system/controller.lock', 'c');
        check(flock($lock, LOCK_EX | LOCK_NB), 'Failed rebuild must release the lock');
        flock($lock, LOCK_UN); fclose($lock);
    } elseif ($mode === 'concurrent') {
        check(function_exists('pcntl_fork'), 'pcntl required for concurrency test');
        $children = [];
        for ($i = 0; $i < 8; ++$i) {
            $pid = pcntl_fork();
            check($pid !== -1, 'Fork succeeded');
            if ($pid === 0) {
                $entry = $dispatcher->getControllerCache($controller);
                exit(isset($entry['methods']['dispatchAction']['routes']) ? 0 : 1);
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            check(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0, 'Concurrent reader succeeded');
        }
        check(count(file($root.'builds.log')) === 1, 'Eight cold readers must perform exactly one build');
    } elseif (in_array($mode, ['expiry', 'version'], true)) {
        $next = clone $dispatcher;
        $dispatcher->getControllerCache($controller);
        if ($mode === 'expiry') {
            $config = require $root.'cache/system/controller.php';
            $config['__mvc_cache']['builtAt'] = time() - 301;
            file_put_contents($root.'cache/system/controller.php', '<?php return ' . var_export($config, true) . ';');
            if (function_exists('opcache_invalidate')) opcache_invalidate($root.'cache/system/controller.php', true);
        } else {
            $next->version('next-release');
        }
        $next->getControllerCache($controller);
        check($next->writes === 1, 'Expired or new-version cache must rebuild once');
        $next->getControllerCache($controller);
        check($next->writes === 1, 'Fresh metadata must not rebuild again');
    } elseif (str_starts_with($mode, 'warm-') || $mode === 'missing') {
        $next = clone $dispatcher;
        $dispatcher->getControllerCache($controller);
        if ($mode === 'missing') $_SERVER['REQUEST_URI'] = '/not-a-route/anything';
        try {
            $resolved = $next->getControllerFromRequest();
            check($mode !== 'missing', 'Missing route must not resolve');
            check($resolved->getAction() === ($mode === 'warm-action' ? 'aliasTarget' : 'dispatch'), 'Warm route resolves');
            $next->getControllerCache($resolved);
        } catch (Frootbox\MVC\Exception\ControllerNotFound $error) {
            check($mode === 'missing', 'Only unknown routes should fail');
        }
        check($next->writes === 0, 'Warm custom and missing routes must not rebuild');
        check(count(file($root.'builds.log')) === 1, 'Only the initial cold request may scan');
    } else {
        $dispatcher->replaceAfterWrite = true;
        $resolved = $dispatcher->getControllerFromRequest();
        check($resolved instanceof CacheTest\Controller\Link\Controller, 'Resolve intended controller despite cache replacement');
        check($resolved->getAction() === (in_array($mode, ['action', 'warm-action'], true) ? 'aliasTarget' : 'dispatch'), 'Resolve intended action');
        if ($mode !== 'action') {
            $get = $container->get(Frootbox\Http\Get::class);
            check($get->get('ObjectType') === 'request' && $get->get('ObjectId') === '9710', 'Preserve route variables');
            check(ORIGINAL_ROUTE === 'original-link', 'Preserve original route');
        }
    }
    echo "Dispatcher cache: $mode passed.\n";
} finally {
    $cleanup();
}
