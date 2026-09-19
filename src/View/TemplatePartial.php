<?php
/**
 * @author Jan Habbo Brüning <jan.habbo.bruening@gmail.com>
 */

namespace Frootbox\MVC\View;

class TemplatePartial extends AbstractPartial
{
    public function __construct(
        protected string $path,
        array $payload = [],
    )
    {
        parent::__construct($payload);
    }

    public function getPath(): string
    {
        return $this->path;
    }
}
