# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.15.0] - 2026-12-09

### Added

- Restrict individual controller actions with `@methods`. The dispatcher responds with HTTP 405 and the allowed methods when a request uses a different method.

## [0.14.2] - 2026-12-03

### Fixed

- Reuse the complete controller cache for custom and unknown routes instead of scanning all controllers on every request.
- Recheck the cache after acquiring the rebuild lock, so concurrent cold requests share one build.
- Expire routing snapshots after five minutes by default and support an explicit deployment cache version.
- Refresh direct controller access metadata when its source timestamp changes; reject legacy snapshots once.

## [0.14.1] - 2026-12-03

### Fixed

- Keep freshly built routes in memory so concurrent cache replacement cannot break routing.
- Rebuild complete controller metadata under a shared lock instead of overwriting routes with partial access metadata.
- Invalidate OPcache after cache replacement and allow repeated cache rebuilds in one process.
- Keep original-route annotations scoped to their action.

## [0.14]

### Added

- Added menu badge aggregation via `Menu::getBadge()`, `AbstractController::getMenuBadge()` and `Menu\BadgeCounter`, including nested menus, duplicate counters and cycle protection.
- Added shared `Menu\Section` and `Menu\ItemInterface` types for application menu adapters.

- Added `excludedPaths` to menu items to exclude routes from active-state matching.
- Added support for rendering convention-based Twig partials without a PHP partial class.

## [0.6.5] - 2023-12-26

### Fixed

- Recognize also action from cache when controller was found by route.

## [0.6.4] - 2023-12-24

### Changed

- Changed exception when controller is missong to ```Frootbox\Exceptions\NotFound```

## [0.6.3] - 2023-12-21

### Added

- Added jsonSerializable interface to Uri.

## [0.6] - 2023-12-12

### Added

- Added custom routes to dispatcher.

## [0.5.2] - 2023-11-25

### Added

- Added method ```AbstractController::getControllerName()```.

## [0.5.1] - 2023-10-02

### Changed

- Added support for regular expressions on ```View\Menu\Item::$paths```

## [0.5] - 2023-09-30

### Added

- Added cache support.

### Fixed

- Improved recognition of active state of menu items.
- Added resources recursively to support adding multiple resources.

## [0.4] - 2023-09-24

### Added

- Added simple intrusion detection system.

### Fixed

- Fixed handling of json requests.
- Fixed source code comments

## [0.3.1] - 2023-08-21

### Added

- Added wildcard option to menu items active state.
- Added configuration ```Platform.DefaultController.*``` to change default controller and action.

## [0.3] - 2023-07-15

### Added

- Added support for sub items.

### Fixed

- Improved PHP8.2 compatibility.

## [0.1.2] - 2023-07-11

### Added

- Added AbstractController::render()

## [0.1.1] - 2023-07-07

### Fixed

- Improved handling of cache directories.

## [0.1] - 2023-06-27

### Added

- Added front messaging.
- Added generic menu items.
