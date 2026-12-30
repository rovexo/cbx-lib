<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The platform object from before the interfaces with everything it answers, whether it knows the answer itself or
 * asks an interface: for code that has not been moved to the interfaces. The implementations under `Legacy\` stand
 * behind the interfaces and take LegacyPlatform.
 */
class WholePlatform extends LegacyPlatform
{
    public function has(string $method): bool
    {
        return \method_exists($this->get(), $method);
    }
}
