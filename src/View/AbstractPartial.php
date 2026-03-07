<?php
/**
 * @author Jan Habbo Brüning <jan.habbo.bruening@gmail.com>
 */

namespace Frootbox\MVC\View;

use Frootbox\Exceptions;

abstract class AbstractPartial implements PartialInterface
{
    /**
     * @param array $payload
     */
    public function __construct(
        protected array $payload = []
    )
    { }
    
    /**
     * @return string
     */
    public function __toString(): string
    {
        return get_class($this);
    }

    /**
     * @param string $parameterName
     * @param mixed $default
     * @return mixed
     * @throws Exceptions\InputMissing
     */
    public function getParameterWithDefault(string $parameterName, mixed $default): mixed
    {
        return $this->hasParameter($parameterName) ? $this->requireParameter($parameterName) : $default;
    }

    /**
     * @param string $parameterName
     * @return bool
     */
    protected function hasParameter(string $parameterName): bool
    {
        return isset($this->payload[$parameterName]);
    }

    /**
     * @param string $parameterName
     * @return mixed
     * @throws Exceptions\InputMissing
     */
    protected function requireParameter(string $parameterName): mixed
    {
        if (!isset($this->payload[$parameterName])) {
            throw new Exceptions\InputMissing(sprintf('Der Parameter <b>%s</b> fehlt.', $parameterName));
        }

        return $this->payload[$parameterName];
    }
}
