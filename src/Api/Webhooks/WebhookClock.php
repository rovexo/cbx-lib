<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use KenedoTimeHelper;

/**
 * The clock of the webhooks: the moments the tables keep (UTC, Y-m-d H:i:s) and the one a signature carries.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookClock`.
 */
class WebhookClock
{
    /**
     * @return string Now, as the tables keep times
     */
    public function now(): string
    {
        return $this->at('now');
    }

    /**
     * @return string The moment that many seconds from now
     */
    public function inSeconds(int $seconds): string
    {
        return $this->at('+' . $seconds . ' seconds');
    }

    /**
     * @return string The moment that many days ago
     */
    public function daysAgo(int $days): string
    {
        return $this->at('-' . $days . ' days');
    }

    /**
     * @return int Now as a signature carries it: seconds since 1970
     */
    public function getUnixTime(): int
    {
        return time();
    }

    /**
     * @param string $moment now, or a distance from it as PHP reads one ("+60 seconds")
     */
    protected function at(string $moment): string
    {
        $time = KenedoTimeHelper::getNormalizedTime($moment, 'datetime');

        return \is_string($time) ? $time : '';
    }
}
