<?php
/**
 * @author Jan Habbo Brüning <jan.habbo.bruening@gmail.com>
 */

namespace Frootbox\MVC;

class Dispatcher
{
    private ?array $controllerCache = null;

    /**
     * Atomically replace a cache file so readers never observe a partially
     * written PHP file.
     */
    protected function writeCacheFile(string $path, string $source): void
    {
        $directory = dirname($path);
        $temporaryPath = tempnam($directory, basename($path) . '.');

        if ($temporaryPath === false) {
            throw new \RuntimeException('Unable to create temporary cache file in ' . $directory);
        }

        try {
            $bytesWritten = file_put_contents($temporaryPath, $source, LOCK_EX);

            if ($bytesWritten !== strlen($source)) {
                throw new \RuntimeException('Unable to write cache file ' . $path);
            }

            chmod($temporaryPath, 0666 & ~umask());

            if (!rename($temporaryPath, $path)) {
                throw new \RuntimeException('Unable to replace cache file ' . $path);
            }

            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($path, true);
            }
        }
        finally {
            if (file_exists($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    /**
     * @param \DI\Container $container
     * @param array|null $options
     * @param array|null $routes
     * @param string|null $namespace
     * @param string|null $cachepath
     * @param string|null $baseDir
     * @param Controller\Interface\PermissioNValidatorInterface|null $permissioNValidator
     */
    public function __construct(
        protected \DI\Container $container,
        protected ?array $options = null,
        protected ?array $routes = null,
        protected ?string $namespace = null,
        protected ?string $cachepath = null,
        protected ?string $baseDir = null,
        protected ?\Frootbox\MVC\Controller\Interface\PermissionValidatorInterface $permissionValidator = null,
        protected ?array $argumentResolvers = null,
    )
    {
        if (!empty($options['namespace'])) {
            $this->namespace = $options['namespace'];
        }

        if (!empty($options['cachepath'])) {
            $this->cachepath = $options['cachepath'];
        }

        if (!empty($options['baseDir'])) {
            $this->baseDir = $options['baseDir'];
        }

        $path = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $_SERVER['SERVER_PORT'] == 443) ? 'https' : 'http';
        $path .= '://' . $_SERVER['SERVER_NAME'];

        $path .= ($_SERVER['SERVER_PORT'] == 80) ? '/' : ':' . $_SERVER['SERVER_PORT'];

        $path .= str_replace('/index.php', '/', $_SERVER['SCRIPT_NAME']);

        define('SERVER_PATH', $path);
    }

    /**
     * @return void
     * @throws \ReflectionException
     */
    protected function buildControllerCache(): void
    {
        $this->loadControllerCache(force: true);
    }

    /** Read a complete shared snapshot; only one request rebuilds a cold/stale cache. */
    private function loadControllerCache(?AbstractController $controller = null, bool $force = false): void
    {
        $directory = $this->cachepath . 'system/';
        $path = $directory . 'controller.php';
        $key = hash('sha256', 'mvc-controller-cache-v3|' . CORE_DIR . '|' . $this->namespace
            . '|' . (string) ($this->options['controllerCacheVersion'] ?? ''));
        $ttl = max(1, (int) ($this->options['controllerCacheTtl'] ?? 300));
        $isFresh = static function (?array $config) use ($key, $ttl, $controller): bool {
            $metadata = $config['__mvc_cache'] ?? [];
            if (($metadata['key'] ?? null) !== $key || ($metadata['builtAt'] ?? 0) <= time() - $ttl) {
                return false;
            }
            if ($controller !== null) {
                $entry = $config[get_class($controller)] ?? null;
                $file = $controller->getPath() . 'Controller.php';
                clearstatcache(true, $file);
                if ($entry === null || !is_file($file) || filemtime($file) !== ($entry['timestamp'] ?? null)) {
                    return false;
                }
            }
            return true;
        };
        if (!$force && $isFresh($this->controllerCache)) {
            return;
        }
        $read = static function () use ($path): ?array {
            clearstatcache(true, $path);
            if (!is_file($path)) return null;
            // A worker may still hold bytecode from a replaced cache file.
            if (function_exists('opcache_invalidate')) opcache_invalidate($path, true);
            $config = require $path;
            return is_array($config) ? $config : null;
        };
        if (!$force && $isFresh($config = $read())) {
            $this->controllerCache = $config;
            return;
        }
        if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create cache directory ' . $directory);
        }
        $lock = fopen($directory . 'controller.lock', 'c');
        if ($lock === false) throw new \RuntimeException('Unable to open controller cache lock.');
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException('Unable to lock controller cache.');
            // Another request may have finished the expensive scan while we waited.
            if (!$force && $isFresh($config = $read())) {
                $this->controllerCache = $config;
                return;
            }
            $config = $this->collectControllerCache();
            $config['__mvc_cache'] = ['key' => $key, 'builtAt' => time()];
            $source = "<?php\n/**\n * @generated\n */\n\nreturn " . var_export($config, true) . ";\n";
            $this->writeCacheFile($path, $source);
            $this->controllerCache = $config;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Build the same complete metadata for routing and access checks. */
    private function collectControllerCache(): array
    {
        $controllerRoot = realpath(CORE_DIR . 'src/Controller');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $controllerRoot,
            \FilesystemIterator::SKIP_DOTS,
        ));
        $controllerFiles = [];
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getFilename() === 'Controller.php') {
                $controllerFiles[] = $file->getPathname();
            }
        }
        sort($controllerFiles);
        $config = [];

        foreach ($controllerFiles as $file) {

            $path = str_replace('/', '\\', substr(substr($file, strlen($controllerRoot) + 1), 0, -15));

            $class = '\\' . $this->namespace . '\\Controller\\' . $path . '\\Controller';

            $controllerConfig = [
                'timestamp' => filemtime($file),
                'access' => 'Private',
            ];

            $reflectionClass = new \ReflectionClass($class);
            $comment = $reflectionClass->getDocComment() ?: '';

            if (preg_match('#@access (.*?)\n#is', $comment, $match)) {

                if ($match[1] == 'Public') {
                    $controllerConfig['access'] = 'Public';
                }
            }

            if (preg_match('#@userlevel (.*?)\n#is', $comment, $match)) {
                $controllerConfig['userlevel'] = $match[1];
            }

            foreach ($reflectionClass->getMethods() as $method) {

                if (substr($method->getName(), -6) != 'Action') {
                    continue;
                }

                $comment = $method->getDocComment() ?: '';

                if (preg_match('#@access (.*?)\n#is', $comment, $match)) {

                    if ($match[1] == 'Public') {
                        $controllerConfig['methods'][$method->getName()]['access'] = 'Public';
                    }
                }

                if (preg_match('~(?:^|/\*\*|\n\h*\*)\h*@methods\b([^\r\n*]*)~', $comment, $match)) {
                    $methods = preg_split('/[\s,]+/', trim($match[1]), flags: PREG_SPLIT_NO_EMPTY);
                    if (!$methods) {
                        throw new \LogicException('Empty @methods on ' . $class . '::' . $method->getName());
                    }
                    $controllerConfig['methods'][$method->getName()]['httpMethods'] = array_values(array_unique($methods));
                }

                if (preg_match_all('#@route (.*?)\n#is', $comment, $matches)) {

                    if (!isset($controllerConfig['methods'][$method->getName()]['routes'])) {
                        $controllerConfig['methods'][$method->getName()]['routes'] = [];
                    }

                    // Keep the original route local to this action.
                    $originalRoute = preg_match('#@original (.*?)\n#is', $comment, $originalRouteMatch)
                        ? $originalRouteMatch[1]
                        : null;

                    foreach ($matches[1] as $route) {

                        $xroute = [];

                        // Parse route
                        $regex = preg_replace('#\{([a-z]+Id)\}#i', '(?<\\1>[0-9]+)', $route);
                        $regex = preg_replace('#\{([a-z]+)\}#i', '(?<\\1>.*?)', $regex);

                        $xroute['regex'] = '#^' . $regex . '$#';

                        // Parse variables
                        preg_match_all('#\{([a-z]+)\}#i', $route, $match);
                        $xroute['variables'] = $match[1];
                        $xroute['original'] = $originalRoute;

                        $controllerConfig['methods'][$method->getName()]['routes'][] = $xroute;
                    }
                }
            }

            $key = $reflectionClass->getName();

            $config[$key] = $controllerConfig;
        }

        return $config;
    }

    /**
     * @param AbstractController $controller
     * @return array
     */
    public function getControllerCache(\Frootbox\MVC\AbstractController $controller): array
    {
        $this->loadControllerCache($controller);
        return $this->controllerCache[get_class($controller)];
    }

    private function enforceHttpMethods(array $controllerCache, string $methodName): void
    {
        $allowed = $controllerCache['methods'][$methodName]['httpMethods'] ?? null;
        if ($allowed !== null && !in_array($_SERVER['REQUEST_METHOD'] ?? '', $allowed, true)) {
            http_response_code(405);
            header('Allow: ' . implode(', ', $allowed));
            exit;
        }
    }

    /**
     * @return AbstractController
     * @throws \DI\DependencyException
     * @throws \DI\NotFoundException
     * @throws \Frootbox\Exceptions\AccessDenied
     * @throws \Frootbox\Exceptions\RuntimeError
     */
    public function getControllerFromRequest(): AbstractController
    {
        // Obtain configuration
        $configuration = $this->container->get(\Frootbox\Config\Config::class);

        // Extract request
        if ($_SERVER['SCRIPT_NAME'] != '/index.php') {
            $request = str_replace(substr($_SERVER['SCRIPT_NAME'], 0, -9), '', $_SERVER['REQUEST_URI']);

            if (!empty($this->baseDir)) {
                $request = str_replace('/' . trim($this->baseDir, '/') . '/', '', $request);
            }
        }
        else {
            $request = trim($_SERVER['REQUEST_URI'], '/');
        }

        define('ORIGINAL_REQUEST', $request);

        $request = explode('?', $request)[0];

        if (!empty($this->routes[$request])) {
            $request = $this->routes[$request];
        }

        // Set request to default
        if (empty($request)) {

            if (!empty($configuration->get('Platform.DefaultController.Controller'))) {
                $request = $configuration->get('Platform.DefaultController.Controller') . '/' . ($configuration->get('Platform.DefaultController.Action') ?? 'index');
            }
            else {
                $request = 'Session/login';
            }
        }

        $segments = explode('/', $request);

        if (count($segments) == 1) {
            $segments[] = 'index';
        }

        // Obtain action from request
        $action = array_pop($segments);

        // Convert potential kebab-case to camel-case
        $action = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $action))));

        // Capitalize controller namespace
        $segments = array_map('ucfirst', $segments);

        // Build controller class
        $controllerClass = '\\' . $this->namespace . '\\Controller\\' . implode('\\', $segments) . '\\Controller';

        // Obtain get
        $get = $this->container->get(\Frootbox\Http\Get::class);

        // Controller class miss
        if (!class_exists($controllerClass)) {

            $this->loadControllerCache();

            // Check for custom routes
            $config = $this->controllerCache;

            $orgControllerClass = $controllerClass;
            $controllerClass = null;

            foreach ($config as $class => $controllerCfg) {

                if (empty($controllerCfg['methods'])) {
                    continue;
                }

                foreach ($controllerCfg['methods'] as $method => $params) {

                    if (empty($params['routes'])) {
                        continue;
                    }

                    foreach ($params['routes'] as $route) {

                        if (preg_match($route['regex'], $request, $match)) {

                            foreach ($route['variables'] as $var) {
                                $get->set($var, $match[$var] ?? null);
                            }

                            $action = substr($method, 0, -6);
                            $controllerClass = $class;

                            if (!empty($route['original'])) {
                                define('ORIGINAL_ROUTE', $route['original']);
                            }

                            break 3;
                        }
                    }
                }
            }

            if (empty($controllerClass)) {
                throw new \Frootbox\MVC\Exception\ControllerNotFound('Missing controller ' . $orgControllerClass);
            }
        }

        if (!defined('ORIGINAL_ROUTE')) {
            define('ORIGINAL_ROUTE', explode('?', ORIGINAL_REQUEST)[0]);
        }

        // Build controller
        $controller = new $controllerClass;
        $controller->setContainer($this->container);

        // Check action
        if (!method_exists($controller, $action . 'Action')) {

            $this->loadControllerCache();

            // Check for custom routes
            $config = $this->controllerCache;

            $orgControllerClass = $controllerClass;
            $controllerClass = null;

            foreach ($config as $class => $controllerCfg) {
                if (empty($controllerCfg['methods'])) {
                    continue;
                }

                foreach ($controllerCfg['methods'] as $method => $params) {
                    if (empty($params['routes'])) {
                        continue;
                    }

                    foreach ($params['routes'] as $route) {
                        if (preg_match($route['regex'], $request, $match)) {
                            foreach ($route['variables'] as $var) {
                                $get->set($var, $match[$var] ?? null);
                            }

                            $action = substr($method, 0, -6);
                            $controllerClass = $class;

                            break 3;
                        }
                    }
                }
            }

            if (empty($controllerClass)) {
                throw new \Frootbox\Exceptions\RuntimeError('Missing action ' . $action);
            }

            // Build controller
            $controller = new $controllerClass;
            $controller->setContainer($this->container);
        }

        $controller->setAction($action);

        // Auth via class attributes
        $reflectionClass = new \ReflectionClass(get_class($controller));

        $attributes = $reflectionClass->getAttributes(\Frootbox\MVC\Controller\Attribute\PermissionRequest::class);

        foreach ($attributes as $attribute) {

            $permissionRequest = $attribute->newInstance();

            if ($this->permissioNValidator !== null) {

                if ($permissionRequest->hasAccessKey()) {
                    if (!$this->permissionValidator->validateAccessKey($permissionRequest->getAccessKey())) {
                        throw new \Frootbox\Exceptions\AccessDenied();
                    }
                }
            }
        }

        // Check access on method
        $reflectionMethod = $reflectionClass->getMethod($action . 'Action');

        // Parse attributes
        $attributes = $reflectionMethod->getAttributes(\Frootbox\MVC\Controller\Attribute\PermissionRequest::class);

        foreach ($attributes as $attribute) {

            $permissionRequest = $attribute->newInstance();

            if ($this->permissioNValidator !== null) {

                if ($permissionRequest->hasAccessKey()) {
                    if (!$this->permissionValidator->validateAccessKey($permissionRequest->getAccessKey())) {
                        throw new \Frootbox\Exceptions\AccessDenied();
                    }
                }
            }
        }

        // Check controller requirements
        $controllerCache = $this->getControllerCache($controller);

        $this->enforceHttpMethods($controllerCache, $reflectionMethod->getName());

        if ($controllerCache['access'] == 'Private' or empty($controllerCache['methods'][$action . 'Action']['access']) or $controllerCache['methods'][$action . 'Action']['access'] != 'Public') {

            $session = $this->container->get(\Frootbox\MVC\Session::class);

            if (!$session->isLoggedIn()) {

                // If request is ajax return error
                if (!empty($_SERVER['HTTP_ACCEPT']) and strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
                    throw new \Frootbox\Exceptions\AccessDenied();
                }

                $loginController = !empty($this->options['loginController']) ? $this->options['loginController'] : 'Session';
                $loginController = str_replace('/', '\\', trim($loginController, '\\/'));
                $loginAction = !empty($this->options['loginAction']) ? $this->options['loginAction'] : 'login';

                $controllerClass = '\\' . $this->namespace . '\\Controller\\' . $loginController . '\\Controller';

                $get->set('originalRequest', ORIGINAL_REQUEST);

                // Build controller
                $controller = new $controllerClass;
                $controller->setContainer($this->container);
                $controller->setAction($loginAction);
                $loginMethod = new \ReflectionMethod($controller, $loginAction . 'Action');
                $this->enforceHttpMethods($this->getControllerCache($controller), $loginMethod->getName());

                // Hand over argument resolvers
                $controller->setArgumentResolvers($this->argumentResolvers);
                
                return $controller;
            }
        }

        if (!empty($controllerCache['userlevel'])) {

            $user = $this->container->get(\Frootbox\MVC\Persistence\Entities\Interfaces\UserInterface::class);

            if (!preg_match('#' . $controllerCache['userlevel'] . '#', $user->getAccess())) {
                throw new \Frootbox\Exceptions\AccessDenied();
            }
        }

        // Hand over argument resolvers
        $controller->setArgumentResolvers($this->argumentResolvers);
        
        return $controller;
    }
}
