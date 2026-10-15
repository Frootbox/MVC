<?php

declare(strict_types=1);

namespace Frootbox\MVC\View\Menu;

use Frootbox\MVC\View\Menu;

/** Aggregates existing counters; resolving a link must only build its menu, never execute its action. */
final class BadgeCounter
{
    private array $menus = [];

    /** @param null|\Closure(string): ?Menu $resolveMenu */
    public function __construct(
        private ?\Closure $resolveMenu = null,
        private string $baseUrl = '',
    ) {}

    public function count(Menu $menu): int
    {
        $badges = $visited = [];
        $this->collectMenu($menu, $badges, $visited);
        return array_sum($badges);
    }

    public function countForUri(string $uri): int
    {
        $badges = $visited = [];
        $this->collectUri($uri, $badges, $visited);
        return array_sum($badges);
    }

    public function countForItem(ItemInterface $item): int
    {
        $badges = $visited = [];
        $this->collectItem($item, $badges, $visited);
        return array_sum($badges);
    }

    private function collectMenu(Menu $menu, array &$badges, array &$visited): void
    {
        $key = 'menu:' . spl_object_id($menu);
        if (isset($visited[$key])) return;
        $visited[$key] = true;

        foreach ($menu->getSections() as $section) {
            $items = $section instanceof Section ? $section->getItems() : ($section['items'] ?? []);
            foreach ($items as $item) {
                $this->collectItem($item, $badges, $visited);
            }
        }
    }

    private function collectItem(mixed $item, array &$badges, array &$visited): void
    {
        if (!$item instanceof ItemInterface) return;
        if ($item instanceof Item && ($item->isModal() || $item->getConfirm())) return;
        $key = 'item:' . spl_object_id($item);
        if (isset($visited[$key])) return;
        $visited[$key] = true;

        $badge = $item->getBadge();
        if ($badge !== null) {
            // An explicit badge is authoritative, including zero. Do not count its children again.
            $source = $this->normalizeUri($item->getUrl() ?? '') ?? $key;
            $badges[$source] = max($badges[$source] ?? 0, $badge);
            return;
        }

        foreach ($item->getSubItems() as $child) {
            $this->collectItem($child, $badges, $visited);
        }
        $this->collectUri($item->getUrl() ?? '', $badges, $visited);
    }

    private function collectUri(string $uri, array &$badges, array &$visited): void
    {
        if ($this->resolveMenu === null) return;
        $uri = $this->normalizeUri($uri);
        if ($uri === null || isset($visited['uri:' . $uri])) return;
        $visited['uri:' . $uri] = true;

        if (!array_key_exists($uri, $this->menus)) {
            $this->menus[$uri] = ($this->resolveMenu)($uri);
        }
        if ($this->menus[$uri] !== null) {
            $this->collectMenu($this->menus[$uri], $badges, $visited);
        }
    }

    private function normalizeUri(string $uri): ?string
    {
        if ($this->baseUrl !== '' && str_starts_with($uri, rtrim($this->baseUrl, '/') . '/')) {
            $uri = substr($uri, strlen(rtrim($this->baseUrl, '/')) + 1);
        }
        $parts = parse_url($uri);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) return null;

        $path = trim($parts['path'] ?? '', '/');
        $path = preg_replace('#/index$#', '', $path);
        if ($path === '') return null;

        return $path . (isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '');
    }
}
