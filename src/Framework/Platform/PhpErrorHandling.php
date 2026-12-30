<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * PHP's own handlers, for a host that lets CBX set them.
 */
class PhpErrorHandling implements ErrorHandling
{
    public function setErrorHandler(callable $handler): ?callable
    {
        return \set_error_handler($handler);
    }

    public function restoreErrorHandler(): void
    {
        \restore_error_handler();
    }

    public function setExceptionHandler(callable $handler): void
    {
        \set_exception_handler($handler);
    }

    public function restoreExceptionHandler(): void
    {
        \restore_exception_handler();
    }
}
