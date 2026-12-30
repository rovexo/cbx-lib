<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use InterfaceKenedoPlatform;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyPaths;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneHost;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneSettings;
use RuntimeException;

/**
 * The host behind `initKenedo()`: the platform class that was handed in (`KenedoPlatform::setPlatform()`) or that
 * KenedoPlatform finds by what is loaded. It brings no services of its own; the platform class answers for all of
 * them.
 *
 * It goes when every platform starts CBX with a host of its own.
 */
class LegacyHost implements BringsOldPlatform
{
    /**
     * @return Host The host that is there when nobody said which: the one its folder names (external/kenedo/platforms/
     *         <name>/host.php), standalone, or this one for a platform class alone
     */
    public static function find(): Host
    {
        if (KenedoPlatform::getName() === 'standalone') {
            return new StandaloneHost(StandaloneSettings::find(\dirname(__DIR__, 3)));
        }

        $file = \dirname(__DIR__, 3) . '/external/kenedo/platforms/' . KenedoPlatform::getName() . '/host.php';

        // A platform class that was handed in answers itself
        if (!KenedoPlatform::isHandedIn() && \is_file($file)) {
            $host = require $file;

            return ($host instanceof Host) ? $host : throw new RuntimeException($file . ' gives no host.');
        }

        return new self();
    }

    public function getName(): string
    {
        return KenedoPlatform::getName();
    }

    public function getContractsVersion(): int
    {
        // Part of the component itself: it always fits
        return Contracts::VERSION;
    }

    public function getCustomizationDir(): string
    {
        return (new LegacyPaths(new LegacyPlatform()))->getDirCustomization();
    }

    public function getServices(): array
    {
        return [];
    }

    public function getOldPlatform(): InterfaceKenedoPlatform
    {
        return KenedoPlatform::p();
    }

    public function start(): void
    {
        KenedoPlatform::p()->initialize();
    }
}
