<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\Messages;

/**
 * Messages for the person at the screen, handed to the platform object from before the interfaces.
 */
class LegacyMessages implements Messages
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function sendSystemMessage(string $text, string $type = ''): void
    {
        $this->platform->run('sendSystemMessage', $text, $type);
    }
}
