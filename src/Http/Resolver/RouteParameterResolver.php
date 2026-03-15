<?php
/**
 * @author Jan Habbo Brüning <jan.habbo.bruening@gmail.com>
 *
 * @noinspection PhpUnnecessaryLocalVariableInspection
 * @noinspection SqlNoDataSourceInspection
 * @noinspection PhpFullyQualifiedNameUsageInspection
 */

namespace Frootbox\MVC\Http\Resolver;

use Frootbox\MVC\Http\Attribute\FromRoute;

class RouteParameterResolver implements ArgumentResolverInterface
{
    /**
     * @param \ReflectionParameter $parameter
     * @return bool
     */
    public function supports(\ReflectionParameter $parameter): bool
    {
        return !empty($parameter->getAttributes(FromRoute::class));
    }

    /**
     * @param \ReflectionParameter $parameter
     * @param \DI\Container $container
     * @return mixed
     */
    public function resolve(
        \ReflectionParameter $parameter,
        \DI\Container $container
    ): mixed {

        $attribute = $parameter
            ->getAttributes(FromRoute::class)[0]
            ->newInstance();

        $name = $attribute->parameter ?? $parameter->getName();

        $get = $container->get(\Frootbox\Http\Get::class);

        return $get->get($name);
    }
}