<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Events;

use KenedoFileHelper;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Connectors\CustomConnectors;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\HostEvents;

/**
 * Tells the observers what happens: those of CBX, those of the store, and the host where it wants to know (HostEvents).
 *
 * An observer is a class whose methods have the names of events.
 */
#[LegacyName('KenedoObserver')]
class Observers
{
    /** @var array<string, object> The observers by their class, in the order they are asked */
    public static $observers = [];

    /** @var bool */
    protected static $registrationDone = false;

    /** @var bool Whether the host's class is being made: what happens meanwhile it cannot hear */
    protected static $makingHost = false;

    /** @var array<string, string> Names that events had before */
    public static $legacyEventNames = [
        'onConfigBoxGrandorderBeforeDiscounts' => 'onConfigBoxCartProcessingBeforeDiscounts',
        'onConfigBoxAfterProcessOrder' => 'onConfigBoxCartProcessingAfterPositions',
    ];

    /**
     * Registers the observer of every file in the folder: Orders.php has the class ObserverOrders.
     *
     * @param string $folder
     */
    public static function registerObservers($folder): void
    {
        foreach (KenedoFileHelper::getFiles($folder, '.php', false, true) as $file) {
            // Remove this when updates actually remove outdated files
            if (\basename($file) === 'Cbcheckout.php') {
                continue;
            }

            static::registerFile($file);
        }
    }

    /**
     * Registers the store's observers (Connectors in the back office).
     *
     * @param bool $afterSystem Those that come after CBX's own, or those before
     */
    public static function registerCustomObservers($afterSystem = true): void
    {
        $folder = KenedoPlatform::p()->getDirCustomization() . '/custom_observers';

        foreach (Cbx::get(CustomConnectors::class)->getPublished() ?? [] as $connector) {
            $row = new Row(\get_object_vars($connector));
            $file = $folder . '/' . $row->string('file');

            if (\is_file($file) && ($row->int('after_system') !== 0) === (bool) $afterSystem) {
                static::registerFile($file);
            }
        }
    }

    protected static function registerFile(string $file): void
    {
        require_once $file;

        static::registerObserver('Observer' . KenedoFileHelper::stripExtension(\basename($file)));
    }

    /**
     * @param string $className
     */
    public static function registerObserver($className): void
    {
        static::$observers[$className] = new $className();
    }

    /**
     * @param string $eventName
     * @param array<array-key, mixed> $parameters What the observers get. One they may change is a reference
     * @param bool $returnLast Whether one answer is wanted, the last
     * @return mixed The answers by the observers' classes; with $returnLast the last one, null when nobody answered
     */
    public static function triggerEvent($eventName, $parameters = [], $returnLast = false)
    {
        static::registerAll();

        if ($eventName && !empty(static::$legacyEventNames[$eventName])) {
            KLog::logLegacyCall('Event was renamed, "' . $eventName . '" is now "' . static::$legacyEventNames[$eventName] . '". Change the first parameter of ::triggerEvent');
            $eventName = static::$legacyEventNames[$eventName];
        }

        $answers = [];

        $asked = [];

        // An observer that is registered while the event happens hears it too: the start event loads the store's folder
        while ($waiting = \array_diff_key(static::$observers, $asked)) {
            foreach ($waiting as $name => $observer) {
                $asked[$name] = true;
                $listener = [$observer, $eventName];

                // Not is_callable() alone: an observer with __call() would hear every event
                if (\method_exists($observer, $eventName) && \is_callable($listener)) {
                    $answers[$observer::class] = StoreCall::callWith($listener, $parameters);
                }
            }
        }

        $host = static::getHost();
        $answer = $host?->handleEvent($eventName, $parameters);

        if ($host !== null && $answer !== null) {
            $answers[$host::class] = $answer;
        }

        return $returnLast ? \array_pop($answers) : $answers;
    }

    /**
     * The observers are registered when the first event happens.
     */
    protected static function registerAll(): void
    {
        if (static::$registrationDone) {
            return;
        }

        static::registerCustomObservers(false);
        static::registerObservers(KenedoPlatform::p()->getComponentDir('com_configbox') . '/observers');
        static::registerCustomObservers(true);
        static::$registrationDone = true;
    }

    protected static function getHost(): ?HostEvents
    {
        if (static::$makingHost) {
            return null;
        }

        static::$makingHost = true;

        try {
            return Cbx::container()->has(HostEvents::class) ? Cbx::get(HostEvents::class) : null;
        } finally {
            static::$makingHost = false;
        }
    }
}
