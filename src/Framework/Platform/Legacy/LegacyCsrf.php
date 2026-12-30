<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\Csrf;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The host's token against forged requests as the platform object from before the interfaces gives it.
 */
class LegacyCsrf implements Csrf
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function getCsrfTokenName(): string
    {
        return $this->platform->string('getCsrfTokenName');
    }

    public function getCsrfTokenValue(): string
    {
        return $this->platform->string('getCsrfTokenValue');
    }
}
