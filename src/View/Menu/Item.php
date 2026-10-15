<?php
/**
 * @author Jan Habbo Brüning <jan.habbo.bruening@gmail.com>
 */

namespace Frootbox\MVC\View\Menu;

class Item implements ItemInterface
{
    /**
     * @param string $title
     * @param string|null $url
     * @param string|null $icon
     * @param string|null $class
     * @param string|null $confirm
     * @param array|null $paths
     * @param int|null $badge
     * @param bool $isModal
     * @param array|null $subItems
     * @param Item|null $subAction
     * @param array|null $excludedPaths
     */
    public function __construct(
        protected string $title,
        protected ?string $url = null,
        protected ?string $icon = null,
        protected ?string $class = null,
        protected ?string $confirm = null,
        protected ?array $paths = null,
        protected ?int $badge = null,
        protected bool $isModal = false,
        protected ?array $subItems = null,
        protected ?Item $subAction = null,
        protected ?array $excludedPaths = null,
    )
    { }

    /**
     * @return int|null
     */
    public function getBadge(): ?int
    {
        return $this->badge;
    }

    /**
     * @return string|null
     */
    public function getClass(): ?string
    {
        return $this->class;
    }

    /**
     * @return string|null
     */
    public function getConfirm(): ?string
    {
        return $this->confirm;
    }

    /**
     * @return string
     */
    public function getIcon(): string
    {
        if (empty($this->icon)) {
            return 'minus';
        }

        return $this->icon;
    }

    /**
     * @return Item|null
     */
    public function getSubAction(): ?Item
    {
        return $this->subAction;
    }

    /**
     * @return bool
     */
    public function isModal(): bool
    {
        return $this->isModal;
    }

    /**
     * @return array
     */
    public function getSubItems(): array
    {
        return $this->subItems ?? [];
    }

    /**
     * @return string
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * @return string|null
     */
    public function getUrl(): ?string
    {
        return $this->url;
    }

    /**
     * Checks if menu items is active
     *
     * Return true if items url or any url in items optional paths matches current url. The host and query components
     * are ignored while comparing.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        $staticRequest = explode('?', ORIGINAL_REQUEST)[0];

        foreach ($this->excludedPaths ?? [] as $path) {
            if ($this->pathMatchesCurrentRequest($path, $staticRequest)) {
                return false;
            }
        }

        if (ORIGINAL_REQUEST == $this->getUrl()) {
            return true;
        }

        if ($staticRequest == $this->getUrl()) {
            return true;
        }

        if (str_starts_with($this->getUrl(), SERVER_PATH)) {

            $url = str_replace(SERVER_PATH, '', $this->getUrl());
            $url = explode('?', $url)[0];

            if ($staticRequest == $url) {
                return true;
            }
        }

        if (empty($this->paths)) {
            return false;
        }

        foreach ($this->paths as $path) {
            if ($this->pathMatchesCurrentRequest($path, $staticRequest)) {
                return true;
            }
        }

        return false;
    }

    private function pathMatchesCurrentRequest(string $path, string $staticRequest): bool
    {
        if (ORIGINAL_ROUTE == $path || ORIGINAL_REQUEST == $path || $staticRequest == $path) {
            return true;
        }

        $regex = null;

        if (preg_match('#[\?\!\$]+#', $path)) {
            $regex = $path;
        }
        elseif (str_contains($path, '*')) {
            $regex = str_replace('*', '(.*?)', $path);
        }

        return $regex !== null && preg_match('#' . $regex . '#', $staticRequest) === 1;
    }
}
