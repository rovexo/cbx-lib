<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

/**
 * What kind of process this is, as its entry point says it: the console or a request, and whether whoever
 * started it is trusted.
 *
 * Two questions that used to be one check of PHP's SAPI:
 *
 * - isConsole(): there is no browser. No address the visitor asked for, no cookie, no page that follows, no
 *   response to send. Code asks it to leave out what only a browser makes sense of.
 * - isTrusted(): whoever started the process is the operator of the machine, who can read and change the
 *   database anyway. The permission gates of the back office let them pass.
 *
 * The entry point says both, before the component starts:
 *
 *     Runtime::declare(console: true, trusted: true);   // a console command of the store
 *     Runtime::declare(console: false, trusted: false);  // a queue worker: no browser's request, and nobody's shell
 *
 * WHEN NOBODY SAID ANYTHING, PHP's SAPI answers, in the one place below: `cli` is the console and is trusted,
 * everything else is neither. So WP-CLI, Magento's console and a store's own cron script behave as they always
 * did. A host that declares is believed, whatever the SAPI: a worker runs under `cli` and is no console.
 *
 * The same goes for the one choice a host has about the start of the component: whether pending updates of
 * the database are applied then (applyUpdatesAtBoot()).
 *
 * What was declared is kept for the process, outside the container, because the entry point speaks before
 * there is one. A service takes the Runtime in its constructor; code from before the namespaces asks
 * `Cbx::get(Runtime::class)`. A store replaces the answers with `CbxCustom\Framework\Runtime`.
 */
class Runtime
{
    protected static ?bool $declaredConsole = null;

    protected static ?bool $declaredTrusted = null;

    protected static ?bool $declaredUpdatesAtBoot = null;

    /**
     * Says what this process is. For the entry point, once, before the component starts (the class needs
     * nothing but its own file).
     *
     * @param bool $console Whether there is no browser: a command, a scheduled run of the shell
     * @param bool $trusted Whether the permission gates of the back office are passed without a user
     */
    public static function declare(bool $console, bool $trusted): void
    {
        self::$declaredConsole = $console;
        self::$declaredTrusted = $trusted;
    }

    /**
     * Says whether pending updates of the database are applied when the component starts. A host that runs
     * them as a step of its deployment says false, before the component starts.
     */
    public static function applyUpdatesAtBoot(bool $apply): void
    {
        self::$declaredUpdatesAtBoot = $apply;
    }

    /**
     * Takes back what was declared: PHP's SAPI answers again, and updates are applied at the start. For
     * tests.
     */
    public static function undeclare(): void
    {
        self::$declaredConsole = null;
        self::$declaredTrusted = null;
        self::$declaredUpdatesAtBoot = null;
    }

    /**
     * @return bool Whether the entry point said what this process is (declare())
     */
    public static function isDeclared(): bool
    {
        return self::$declaredConsole !== null;
    }

    /**
     * Whether this process has no browser on its other end.
     */
    public function isConsole(): bool
    {
        return self::$declaredConsole ?? $this->isConsoleBySapi();
    }

    /**
     * Whether whoever started this process passes the permission gates of the back office without a user.
     */
    public function isTrusted(): bool
    {
        return self::$declaredTrusted ?? $this->isConsoleBySapi();
    }

    /**
     * Whether pending updates of the database are applied when the component starts: yes, unless the host
     * said no (applyUpdatesAtBoot()) or defined the constant CB_SUPPRESS_AUTO_UPDATES, as the console
     * commands of the hosts do for commands that only look.
     */
    public function appliesUpdatesAtBoot(): bool
    {
        return self::$declaredUpdatesAtBoot ?? !\defined('CB_SUPPRESS_AUTO_UPDATES');
    }

    /**
     * The one place that reads the SAPI: `cli` alone is the console. Not PHP's built-in web server
     * (`cli-server`), which serves browsers.
     */
    protected function isConsoleBySapi(): bool
    {
        return $this->getSapi() === 'cli';
    }

    protected function getSapi(): string
    {
        return PHP_SAPI;
    }
}
