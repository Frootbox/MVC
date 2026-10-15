<?php

declare(strict_types=1);

namespace Frootbox\MVC\View\Menu;

interface ItemInterface
{
    public function getBadge(): ?int;
    public function getUrl(): ?string;
    public function getSubItems(): array;
}
