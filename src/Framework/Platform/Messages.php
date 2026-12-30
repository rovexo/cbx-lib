<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Messages for the person at the screen ("Saved."). The host shows them on the page it is building, or on the next
 * one when a redirect follows.
 */
interface Messages
{
    /**
     * @param string $text May hold simple markup (a link to the record it is about)
     * @param string $type message | notice | warning | error; '' for message
     */
    #[PlatformMethod('sendSystemMessage')]
    public function sendSystemMessage(string $text, string $type = ''): void;
}
