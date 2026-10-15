<?php

declare(strict_types=1);

namespace Frootbox\MVC\View\Menu;

class Section
{
    public function __construct(
        protected ?string $title,
        protected array $items,
    ) {}

    public function getItems(): array
    {
        return $this->items;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function addItem(Item $item): void
    {
        $this->items[] = $item;
    }
}
