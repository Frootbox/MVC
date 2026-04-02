<?php
/**
 * @author Jan Habbo Brüning <jan.habbo.bruening@gmail.com>
 *
 * @noinspection PhpUnnecessaryLocalVariableInspection
 * @noinspection SqlNoDataSourceInspection
 * @noinspection PhpFullyQualifiedNameUsageInspection
 */

declare(strict_types=1);

namespace Frootbox\MVC\Http\Attribute;

#[\Attribute(\Attribute::TARGET_PARAMETER)]
class FromPost
{
    /**
     * @param string|null $parameter
     * @param bool $required
     */
    public function __construct(
        public ?string $parameter = null,
        public bool $required = true,
    )
    { }
}
