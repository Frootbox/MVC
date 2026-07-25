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
