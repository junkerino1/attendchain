<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Base handler implementing sequential chain traversal and short-circuiting on blocking errors.
 */

namespace App\Patterns\Chain;

use App\Patterns\Chain\Contracts\ValidationHandlerInterface;

abstract class AbstractValidationHandler implements ValidationHandlerInterface
{
    private ?ValidationHandlerInterface $nextHandler = null;

    public function setNext(ValidationHandlerInterface $handler): ValidationHandlerInterface
    {
        $this->nextHandler = $handler;

        return $handler;
    }

    public function handle(object $context): void
    {
        $shouldContinue = $this->process($context);

        if ($shouldContinue && $this->nextHandler !== null) {
            $this->nextHandler->handle($context);
        }
    }

    /**
     * Process the current step. Return true to pass to the next handler, or false to halt the chain.
     */
    abstract protected function process(object $context): bool;
}
