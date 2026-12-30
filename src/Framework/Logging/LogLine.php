<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Logging;

use DateTimeImmutable;

/**
 * One line of the log, as a host gets it (Platform\HostLog).
 *
 * It can hold personal data: names, e-mail and IP addresses.
 */
class LogLine
{
    public function __construct(
        /** The channel, in lower case: error, warning, payment, custom_... */
        public readonly string $level,
        public readonly string $message,
        /** The name of the file CBX has for the channel: configbox_errors.log */
        public readonly string $file,
        /** What a visitor is told, to find the line again */
        public readonly string $identifier,
        /** Class->method (Line 12) */
        public readonly string $origin,
        /** How the code came there; only for the channels error and db_error */
        public readonly string $trace = '',
        public readonly DateTimeImmutable $time = new DateTimeImmutable('now', new \DateTimeZone('UTC')),
    ) {
    }

    /**
     * @return string The level's name in PSR-3, for a host that logs through it
     */
    public function getPsrLevel(): string
    {
        return match ($this->level) {
            'error', 'exception', 'db_error', 'upgrade_errors', 'calculation_code_error' => 'error',
            'warning', 'php_error', 'php_platform_errors', 'inconsistencies' => 'warning',
            'debug' => 'debug',
            'deprecated' => 'notice',
            default => 'info',
        };
    }
}
