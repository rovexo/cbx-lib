<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use Throwable;

/**
 * Takes what a piece of code prints.
 */
class OutputBuffer
{
    /**
     * Nothing of a print that failed is left behind: PHP would send a buffer that stays open at the end of the request,
     * behind the JSON of a task for instance, when the mails of an order are made at shutdown.
     *
     * @param callable(): mixed $print
     */
    public function capture(callable $print): string
    {
        $level = \ob_get_level();
        \ob_start();

        try {
            $print();
        } catch (Throwable $e) {
            $this->discardAbove($level);

            throw $e;
        }

        return (string) \ob_get_clean();
    }

    /**
     * @param int $level What `ob_get_level()` said before the buffers were opened
     */
    public function discardAbove(int $level): void
    {
        while (\ob_get_level() > $level) {
            \ob_end_clean();
        }
    }
}
