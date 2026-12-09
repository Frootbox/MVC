# Frootbox MVC

## Dispatcher options

Dispatcher options are passed as the second constructor argument:

```php
$dispatcher = new \Frootbox\MVC\Dispatcher(
    container: $container,
    options: [
        'namespace' => 'App',
        'cachepath' => __DIR__ . '/../var/cache/',
        'baseDir' => '/admin',
        'loginController' => 'Authentication',
        'loginAction' => 'login',
    ],
);
```

| Option | Default | Description |
| --- | --- | --- |
| `namespace` | `null` | Root namespace containing the application's `Controller` namespace. |
| `cachepath` | `null` | Base path for the generated controller cache. The path should include a trailing directory separator. |
| `baseDir` | `null` | Base directory to remove from the incoming request path. |
| `loginController` | `Session` | Controller used for unauthenticated requests to private actions. Nested controllers may be written with `/` or `\` separators. |
| `loginAction` | `login` | Action used for unauthenticated requests to private actions. |

If `loginController` or `loginAction` is omitted or empty, the dispatcher retains its existing `Session/login` behavior. Requests accepting `application/json` are not dispatched to this target and still result in an access-denied exception.

## HTTP methods per action

Declare the allowed request methods in the action docblock, for example
`/** @methods POST */` or `@methods GET, HEAD`. Write standard HTTP methods
in uppercase. Both direct action URLs and custom routes use the declaration.
A disallowed request ends before the action runs with HTTP 405 and an `Allow`
header listing the declared methods. Actions without the annotation continue
to accept all methods. Content negotiation through `Accept` is independent.

## Aggregated menu badges

Controllers may return a `Frootbox\MVC\View\Menu` from `getMenuForAction()`.
Application menu classes can extend this class. Sections can be arrays with an
`items` key or `Frootbox\MVC\View\Menu\Section` instances. Existing menu item
adapters can implement `Menu\ItemInterface`.

`Menu::getBadge()` and `AbstractController::getMenuBadge()` sum badges across
sections and nested items. To include linked module menus, supply a counter with
an application-owned menu resolver:

```php
$counter = new \Frootbox\MVC\View\Menu\BadgeCounter(
    resolveMenu: fn (string $uri): ?\Frootbox\MVC\View\Menu => $menus->resolve($uri),
    baseUrl: 'https://app.example/',
);

$moduleBadge = $counter->countForUri('Calendar');
$itemBadge = $counter->countForItem($item);
$totalBadge = $controller->getMenuBadge($counter);
```

The resolver should only build menus for supported navigation destinations,
with the current user's context; it must never execute controller actions.
External links, modal actions and confirmation actions are not followed.
Internal `Module` and `Module/index` links identify the same counter. Repeated
links and cycles do not multiply counts. An explicit badge, including zero,
is authoritative for its item, so its children are not counted again.

Create a new counter for each rendering/request. Resolved menus are cached for
that counter's lifetime, while each displayed parent gets its own aggregation.
Zero totals should be hidden by the application's menu template.

The regression tests in `tests/MenuBadgeCounterTest.php` can be run with PHPUnit
12 and a Composer autoloader containing this package.


### Controller routing cache

Custom and missing routes reuse `cachepath/system/controller.php`. A cold or expired
snapshot is built under `controller.lock`, with a second freshness check after
locking; concurrent requests reuse the resulting complete metadata. Cache writes
remain atomic. Existing pre-0.14.2 snapshots are rebuilt once.

Dispatcher options:

- `controllerCacheTtl`: lifetime in seconds (default 300, minimum 1). Custom route
  additions/removals are discovered at the next refresh without scanning every request.
- `controllerCacheVersion`: deployment identifier (default empty). Change this on
  deployment for immediate invalidation, including custom route changes. Applications
  sharing one cache directory must use the same identifier within one deployment.

Direct controller access metadata also checks the controller file timestamp. Explicit
`buildControllerCache()` calls from subclasses still force a complete rebuild.
Run `php tests/dispatcher-cache.php /path/to/vendor/autoload.php` for routing,
metadata, expiry, version and concurrent cold-cache regressions (requires pcntl).
