<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

use Closure;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Framework\Compat\OldStyleUse;
use Rovexo\CbxCore\Framework\Console\ConsoleDefaults;
use Rovexo\CbxCore\Framework\Database\DatabaseDefaults;
use Rovexo\CbxCore\Framework\Http\HttpDefaults;
use Rovexo\CbxCore\Framework\Platform\BringsOldPlatform;
use Rovexo\CbxCore\Framework\Platform\Contracts;
use Rovexo\CbxCore\Framework\Platform\Host;
use Rovexo\CbxCore\Framework\Platform\HostRefused;
use Rovexo\CbxCore\Framework\Platform\OldPlatform;
use Rovexo\CbxCore\Framework\Platform\PlatformDefaults;
use Rovexo\CbxCore\Framework\Session\SessionDefaults;
use Throwable;

/**
 * The start of CBX with a host, behind `Cbx::boot()`.
 *
 * It runs once per process, whoever calls and however often. A call that comes while it runs (the start fires events
 * and may run updates, and whoever listens may start CBX as a precaution) returns at once. A start that failed can be
 * tried again: the steps that went through are not repeated.
 */
class Startup implements ProcessScoped
{
    /** The name of the host that starts or has started CBX; '' while none has */
    protected string $hostName = '';

    /** The host whose services are registered: a start that is tried again goes on with it */
    protected ?Host $host = null;

    protected bool $isRunning = false;

    protected bool $isDone = false;

    /** @var array<string, true> The steps that went through */
    protected array $finished = [];

    /**
     * @param string $componentDir The component's folder; '' for the one this file is in
     */
    public function __construct(protected string $componentDir = '')
    {
        $this->componentDir = ($componentDir !== '') ? $componentDir : \dirname(__DIR__, 2);
    }

    /**
     * @throws HostRefused When the host does not fit; nothing was started then
     */
    public function run(Host $host, Container $container): void
    {
        if ($this->isRunning) {
            return;
        }

        if ($this->isDone) {
            $this->checkIsSameHost($host);

            return;
        }

        $this->isRunning = true;

        try {
            $this->check($host);
            $this->hostName = $host->getName();
            // initKenedo() cannot find the host a second time: what it brought is in the platform's place by now
            $host = $this->host ?? $host;

            $this->once('services', fn () => $this->registerServices($host, $container));
            $this->host = $host;
            $this->once('host', $host->start(...));
            $this->once('errors', $this->watchForErrors(...));
            (new BundledLibraries($this->componentDir))->load();
            $this->loadComponent();

            $this->isDone = true;

            // What initKenedo() asks, and code from before Cbx::boot()
            if (!\defined('KENEDO_INIT_DONE')) {
                \define('KENEDO_INIT_DONE', true);
            }
        } finally {
            $this->isRunning = false;
        }
    }

    public function isDone(): bool
    {
        return $this->isDone;
    }

    /**
     * @param Closure(): void $step
     */
    protected function once(string $name, Closure $step): void
    {
        if (!isset($this->finished[$name])) {
            $step();
            $this->finished[$name] = true;
        }
    }

    protected function check(Host $host): void
    {
        $version = $host->getContractsVersion();

        // First of all: with another version nothing else of the host can be relied on
        if ($version !== Contracts::VERSION) {
            throw new HostRefused(\sprintf(
                'CBX was not started: the %s package was made for version %d of the contracts between CBX and its host, and this CBX has version %d. Install %s.',
                $host->getName(),
                $version,
                Contracts::VERSION,
                ($version < Contracts::VERSION) ? 'the version of the package that belongs to this CBX' : 'the version of CBX that belongs to the package'
            ));
        }

        if (\preg_match('/^[a-z][a-z0-9]*$/', $host->getName()) !== 1) {
            throw new HostRefused('CBX was not started: a host needs a name of small letters and digits, and this one is called "' . $host->getName() . '".');
        }

        $this->checkIsSameHost($host);
        $this->checkServices($host);
    }

    protected function checkIsSameHost(Host $host): void
    {
        if ($this->hostName !== '' && $host->getName() !== $this->hostName) {
            throw new HostRefused('CBX was started by ' . $this->hostName . ' already and cannot be started by ' . $host->getName() . ' in the same process.');
        }
    }

    protected function checkServices(Host $host): void
    {
        $services = $host->getServices();
        $known = [...Contracts::getAll(), ...Contracts::REPLACEABLE];

        foreach (\array_keys($services) as $id) {
            // The names of the contracts are known without loading them: this runs on every request
            if (\str_starts_with($id, Autoloader::CORE_PREFIX) && !\in_array($id, $known, true) && !\interface_exists($id) && !\class_exists($id)) {
                throw new HostRefused('CBX was not started: the ' . $host->getName() . ' package brings ' . $id . ', which this CBX does not have.');
            }
        }

        if ($host instanceof BringsOldPlatform) {
            return;
        }

        $missing = \array_diff(Contracts::REQUIRED, \array_keys($services));

        if ($missing !== []) {
            throw new HostRefused('CBX was not started: the ' . $host->getName() . ' package does not bring ' . \implode(', ', $missing) . '.');
        }
    }

    /**
     * Names what is made for each contract. Nothing is made here and nothing is asked of the host's services.
     */
    protected function registerServices(Host $host, Container $container): void
    {
        // The store's own classes (CbxCustom) can be found from here on
        Autoloader::register($this->componentDir . '/src', $this->componentDir . '/compat/map.php', $host->getCustomizationDir(...));

        // The component's own first: what the host does not bring is answered by its old platform class, or by "none"
        PlatformDefaults::register($container);
        DatabaseDefaults::register($container);
        HttpDefaults::register($container);
        SessionDefaults::register($container);
        ConsoleDefaults::register($container, $host);
        $container->factoryDefault(Host::class, static fn (): Host => $host);

        foreach ($host->getServices() as $id => $service) {
            if ($service instanceof Closure) {
                $container->factoryDefault($id, $service);
            } else {
                $container->bindDefault($id, $service);
            }
        }

        KenedoPlatform::setPlatform(
            ($host instanceof BringsOldPlatform) ? $host->getOldPlatform() : new OldPlatform(),
            $host->getName()
        );
    }

    protected function watchForErrors(): void
    {
        // A file of the store that is the first to ask for a class by its name from before the namespaces gets a line
        // in configbox_deprecated.log, once a day. From here on: no file of the store runs earlier.
        Autoloader::tellOldNames(static function (string $oldName, string $class): void {
            try {
                \Rovexo\CbxCore\Cbx::get(OldStyleUse::class)->noteClassName($oldName, $class);
            } catch (Throwable) {
                // Never in the way of loading a class
            }
        });

        // Errors are written to the log. The handler that was there is kept: errors from outside CBX go on to it.
        $platform = KenedoPlatform::p();
        KLog::setPreviousErrorHandler($platform->setErrorHandler(['KLog', 'handleError']));
        $platform->registerShutdownFunction(['KLog', 'handleShutdown']);
    }

    /**
     * The engine, the classes that have no namespace yet, the event onConfigboxInitialized - and with it the updates
     * of the database that wait.
     */
    protected function loadComponent(): void
    {
        // initKenedo() is there for whoever still calls it as a precaution, whichever way CBX was started
        require_once $this->componentDir . '/external/kenedo/helpers/init.php';

        // Not require_once: when it failed (the engine's files are not there), the next start runs it again
        require $this->componentDir . '/helpers/init.php';
    }
}
