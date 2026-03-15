<?php
/**
 * @author Jan Habbo Brüning <jan.habbo.bruening@gmail.com>
 *
 * @noinspection PhpUnnecessaryLocalVariableInspection
 * @noinspection SqlNoDataSourceInspection
 * @noinspection PhpFullyQualifiedNameUsageInspection
 */

declare(strict_types=1);

namespace Frootbox\MVC\Http\Resolver;

use ReflectionParameter;

interface ArgumentResolverInterface
{
    /**
     * @param ReflectionParameter $parameter
     * @return bool
     */
    public function supports(ReflectionParameter $parameter): bool;

    /**
     * @param ReflectionParameter $parameter
     * @param \DI\Container $container
     * @return mixed
     */
    public function resolve(
        ReflectionParameter $parameter,
        \DI\Container $container,
    ): mixed;
}
