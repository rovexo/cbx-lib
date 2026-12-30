<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Closure;
use Rovexo\CbxCore\Framework\Container;

/**
 * The one door through which a host (Joomla, WordPress, Magento, Laravel, ...) starts CBX:
 *
 *     require_once $componentDir . '/src/autoload.php';
 *     Cbx::boot(new MyHost());
 *
 * A host says who it is and hands over what CBX needs from it: one class per contract. CBX asks nothing
 * else of it and finds nothing out by guessing.
 *
 * WHAT TO BRING. Contracts::REQUIRED, always. Of the others, those the host has something for: a contract
 * it leaves out answers "this host has none" - nobody is signed in, there is no menu, no mail goes out.
 * Contracts::OPTIONAL are what only some hosts have; bringing one says that the host has it.
 *
 * WHEN IT IS ASKED. boot() may be called from anywhere and at any time: a scheduled job, a sign-in guard, a
 * console command. Nothing in a host's classes may count on the host's own usual start having run before.
 * Everything here has to work before CBX has started; the services themselves are made when they are first
 * needed, never earlier.
 *
 * THE CONTRACTS ARE VERSIONED, because a host and CBX are packages of their own. A host that was written for
 * another version is refused at the start, with a text that says so.
 */
interface Host
{
    /**
     * @return string One word in lower case (laravel): what `KenedoPlatform::getName()` answers
     */
    public function getName(): string;

    /**
     * @return int The version of the contracts the host was written for. Write the number itself, not
     *             Contracts::VERSION: that one is always the version of the CBX that is installed.
     */
    public function getContractsVersion(): int;

    /**
     * Where the store's customization folder is; it need not exist. Asked before the first service is made,
     * because the folder may hold a class that stands in for it. So do not ask Cbx::get() here, not for Paths either:
     * that goes round in a circle. Paths::getDirCustomization() says the same.
     *
     * @return string A full path without a slash at its end
     */
    public function getCustomizationDir(): string;

    /**
     * What the host brings: a contract, and the class CBX makes for it (its constructor is filled in by
     * CBX's container) or a function that makes the object (for a host with a container of its own).
     *
     * A class of the host's that another one needs can be named here too, under its own name. A store may
     * put a class of its own in the place of a contract (`CbxCustom\Framework\Platform\Mailer`).
     *
     * Services are kept for one request. One that must outlive it says so (ProcessScoped).
     *
     * @return array<class-string, class-string|(Closure(Container): object)>
     */
    public function getServices(): array;

    /**
     * What the host has to do once when CBX starts, after its services are known and before anything uses
     * them. Often nothing. When a later step of the start fails, a second boot() does not call it again.
     */
    public function start(): void;
}
