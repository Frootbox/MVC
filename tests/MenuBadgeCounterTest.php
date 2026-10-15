<?php

declare(strict_types=1);

use Frootbox\MVC\AbstractController;
use Frootbox\MVC\View\Menu;
use Frootbox\MVC\View\Menu\{BadgeCounter, Item, Section};
use PHPUnit\Framework\TestCase;

final class MenuBadgeCounterTest extends TestCase
{
    public function testSumsSectionsAndNestedItemsWithoutCountingAnExplicitParentTwice(): void
    {
        $menu = new Menu([
            ['items' => [new Item('Inbox', 'Inbox', badge: 2)]],
            new Section('More', [
                new Item('Group', subItems: [new Item('Pending', 'Pending', badge: 3)]),
                new Item('Aggregate', 'Aggregate', badge: 4, subItems: [new Item('Child', 'Child', badge: 4)]),
                new Item('Empty', badge: 0, subItems: [new Item('Ignored', badge: 100)]),
                new Item('Action', badge: 100, isModal: true),
            ]),
        ]);

        self::assertSame(9, $menu->getBadge());
        $controller = new class($menu) extends AbstractController {
            public function __construct(private Menu $menu) {}
            public function getMenuForAction(): ?Menu { return $this->menu; }
            public function getPath(): string { return __DIR__; }
        };
        self::assertSame(9, $controller->getMenuBadge());
        self::assertSame(0, (new class extends AbstractController {
            public function getPath(): string { return __DIR__; }
        })->getMenuBadge());
    }

    public function testFollowsLinkedMenusOnceAndStopsCyclesAndDuplicateCounters(): void
    {
        $menus = [
            'Home' => new Menu([['items' => [new Item('Module', 'Module/index'), new Item('Same module', 'https://app.test/Module')]]]),
            'Module' => new Menu([['items' => [
                new Item('Back', 'Home'), new Item('Self', 'Module'),
                new Item('Inbox', 'Module/Inbox', badge: 3),
                new Item('Same inbox', 'https://app.test/Module/Inbox/index', badge: 3),
                new Item('Nested', 'Nested'),
            ]]]),
            'Nested' => new Menu([['items' => [new Item('Back', 'Module'), new Item('Other', 'Nested/Other', badge: 2)]]]),
        ];
        $calls = [];
        $counter = new BadgeCounter(function (string $uri) use ($menus, &$calls): ?Menu {
            $calls[] = $uri;
            return $menus[$uri] ?? null;
        }, 'https://app.test/');

        self::assertSame(5, $counter->countForUri('Home'));
        self::assertSame(5, $counter->countForItem(new Item('Module', 'Module')));
        self::assertSame(['Home', 'Module', 'Nested'], $calls);
    }

    public function testDoesNotResolveExternalLinksActionsOrExplicitZeroBadges(): void
    {
        $counter = new BadgeCounter(static function (string $uri): ?Menu {
            self::fail('Unexpected menu resolution: ' . $uri);
        }, 'https://app.test/');

        foreach (['https://other.test/Module', '//other.test/Module', 'https://app.test.evil/Module', 'javascript:void(0)', '#section'] as $uri) {
            self::assertSame(0, $counter->countForUri($uri));
        }
        self::assertSame(0, $counter->countForItem(new Item('Empty', 'Module', badge: 0)));
        self::assertSame(0, $counter->countForItem(new Item('Create', 'Module/create', isModal: true)));
        self::assertSame(0, $counter->countForItem(new Item('Delete', 'Module/delete', confirm: 'Delete?')));
    }
}
