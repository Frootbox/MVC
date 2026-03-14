<?php
/**
 * @author Jan Habbo Brüning <jan.habbo.bruening@gmail.com>
 *
 * @noinspection PhpUnnecessaryLocalVariableInspection
 * @noinspection SqlNoDataSourceInspection
 * @noinspection PhpFullyQualifiedNameUsageInspection
 */

namespace Frootbox\MVC\Response;

class Redirect extends AbstractResponse
{
    /**
     * @param string $target
     */
    public function __construct(
        protected string|\Frootbox\MVC\View\Uri $target,
    )
    { }

    /**
     * @return string
     */
    public function getTarget(): string
    {
        return (string) $this->target;
    }
}
