<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

use KLog;
use Throwable;

/**
 * The work that waits for the end of a request: storing the session, sending the mails of orders, telling
 * the host's search what changed, the day's licence check.
 *
 * The kernel holds it; code queues work with `Cbx::get(Kernel::class)->atEndOfRequest($work, $name)` and
 * whoever ends the request calls `Kernel::terminate()`.
 *
 * WHEN IT RUNS is the kernel's business: when the host ends the request (`Kernel::terminate()`), or -
 * on Joomla, WordPress, Magento and the standalone platform, where nobody does - when PHP ends the
 * process. This class is the queue only.
 *
 * THE ORDER is the order in which the pieces were queued. A piece that was queued as `last` runs after
 * all that were not, however late those were queued: the licence check, which closes the response first
 * and then takes its time. A piece that queues more while the queue runs has it run in the same pass.
 *
 * A PIECE THAT FAILS is logged and the rest still run. (A shutdown function of PHP that throws ends the
 * process with a fatal error and the ones after it never run.) An `exit` inside a piece ends the process
 * there, as it always did.
 *
 * It belongs to the process (ProcessScoped): the kernel keeps it, and a host's next request queues into
 * the same one, which the request before left empty.
 *
 * A store replaces this class with `CbxCustom\Framework\EndOfRequest`.
 */
class EndOfRequest implements ProcessScoped
{
    /** @var list<array{work: callable, name: string|null, last: bool}> */
    protected array $waiting = [];

    protected bool $running = false;

    /**
     * Queues a piece of work.
     *
     * @param callable $work Takes no arguments; what it returns is dropped
     * @param string|null $name What the piece is, for the log - and its identity: a piece with a name
     *                          that waits already is not queued a second time. Null for a piece that is
     *                          queued each time it is asked for.
     * @param bool $last Whether it runs after every piece that is not `last`
     */
    public function add(callable $work, ?string $name = null, bool $last = false): void
    {
        if ($name !== null && $this->isWaiting($name)) {
            return;
        }

        $this->waiting[] = ['work' => $work, 'name' => $name, 'last' => $last];
    }

    /**
     * @return bool Whether a piece of that name waits
     */
    public function isWaiting(string $name): bool
    {
        foreach ($this->waiting as $piece) {
            if ($piece['name'] === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> What waits, in the order it will run: the names, or what a piece without one calls
     */
    public function getWaiting(): array
    {
        $names = [[], []];

        foreach ($this->waiting as $piece) {
            $names[(int) $piece['last']][] = $piece['name'] ?? $this->describe($piece['work']);
        }

        return \array_merge($names[0], $names[1]);
    }

    /**
     * Runs what waits, each piece once, and leaves the queue empty. Called again it runs what was queued
     * since. A call from inside a piece does nothing: the pass that is under way runs everything.
     *
     * @param bool $withLast False leaves the pieces that were queued as `last` waiting: the kernel runs
     *                       them after the shutdown functions of everybody else, where PHP ends the request
     */
    public function run(bool $withLast = true): void
    {
        if ($this->running) {
            return;
        }

        $this->running = true;

        try {
            while (($piece = $this->takeNext($withLast)) !== null) {
                try {
                    ($piece['work'])();
                } catch (Throwable $e) {
                    $this->reportFailure($piece, $e);
                }
            }
        } finally {
            $this->running = false;
        }
    }

    /**
     * @return array{work: callable, name: string|null, last: bool}|null The piece whose turn it is, taken off the queue
     */
    protected function takeNext(bool $withLast = true): ?array
    {
        $next = null;

        foreach ($this->waiting as $index => $piece) {
            if (!$piece['last']) {
                $next = $index;
                break;
            }

            if ($withLast) {
                $next ??= $index;
            }
        }

        if ($next === null) {
            return null;
        }

        $piece = $this->waiting[$next];
        \array_splice($this->waiting, $next, 1);

        return $piece;
    }

    /**
     * @param array{work: callable, name: string|null, last: bool} $piece
     */
    protected function reportFailure(array $piece, Throwable $e): void
    {
        try {
            KLog::log('Work at the end of the request failed (' . ($piece['name'] ?? $this->describe($piece['work'])) . '): ' . \get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . '. What was queued after it still ran.', 'error');
        } catch (Throwable) {
            // A log that cannot be written must not keep the rest from running
        }
    }

    /**
     * @return string What a piece without a name calls: `Class::method`, a function's name, or `a closure`
     */
    protected function describe(callable $work): string
    {
        if (\is_string($work)) {
            return $work;
        }

        if (\is_array($work)) {
            // [object or class name, method]
            [$owner, $method] = $work;

            return (\is_object($owner) ? \get_class($owner) : $owner) . '::' . $method;
        }

        return \is_object($work) && !$work instanceof \Closure ? \get_class($work) : 'a closure';
    }
}
