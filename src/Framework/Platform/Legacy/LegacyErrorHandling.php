<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\ErrorHandling;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * PHP's handlers as the platform object from before the interfaces sets them, or does not (Magento).
 */
class LegacyErrorHandling implements ErrorHandling
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function setErrorHandler(callable $handler): ?callable
    {
        $before = $this->platform->call('setErrorHandler', $handler);

        return \is_callable($before) ? $before : null;
    }

    public function restoreErrorHandler(): void
    {
        $this->platform->run('restoreErrorHandler');
    }

    public function setExceptionHandler(callable $handler): void
    {
        $this->platform->run('setExceptionHandler', $handler);
    }

    public function restoreExceptionHandler(): void
    {
        $this->platform->run('restoreExceptionHandler');
    }
}
