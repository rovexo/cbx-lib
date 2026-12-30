<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Whether CBX may put handlers of its own in the place of PHP's while it works, to write errors to its log. A host
 * that has its own error handling and wants it left alone does nothing here.
 */
interface ErrorHandling
{
    /**
     * @return callable|null The handler that was there before; CBX passes errors that are not its own on to it. null
     *                       when there was none, or nothing was set
     */
    #[PlatformMethod('setErrorHandler')]
    public function setErrorHandler(callable $handler): ?callable;

    #[PlatformMethod('restoreErrorHandler')]
    public function restoreErrorHandler(): void;

    #[PlatformMethod('setExceptionHandler')]
    public function setExceptionHandler(callable $handler): void;

    #[PlatformMethod('restoreExceptionHandler')]
    public function restoreExceptionHandler(): void;
}
