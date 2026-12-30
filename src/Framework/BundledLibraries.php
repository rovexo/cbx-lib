<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

use Composer\InstalledVersions;

/**
 * The libraries of others that CBX works with. The component brings them along in external/libraries, for websites that
 * know no Composer. An application whose own Composer has installed all of them keeps its own: a second loader would go in
 * front of the application's and answer for its libraries, too.
 */
class BundledLibraries
{
    /** Package => the version from which on it does, and the one from which on it does not. As in external/libraries/composer.json */
    public const PACKAGES = [
        'intervention/image' => ['3.9', '4'],
        'geoip2/geoip2' => ['2.0', '3'],
        'ezyang/htmlpurifier' => ['4.19', '5'],
    ];

    public function __construct(protected string $componentDir)
    {
    }

    public function load(): void
    {
        $file = $this->componentDir . '/external/libraries/vendor/autoload.php';

        if (!$this->areInstalled() && \is_file($file)) {
            require_once $file;
        }
    }

    /**
     * Whether the application has every one of them already, each in a version that CBX works with.
     */
    public function areInstalled(): bool
    {
        foreach (self::PACKAGES as $package => [$from, $below]) {
            $version = $this->getInstalledVersion($package);

            if ($version === '' || \version_compare($version, $from, '<') || \version_compare($version, $below, '>=')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return string As in 3.11.7.0; '' when the application's Composer does not have it, or cannot tell the version
     */
    protected function getInstalledVersion(string $package): string
    {
        if (!\class_exists(InstalledVersions::class) || !InstalledVersions::isInstalled($package)) {
            return '';
        }

        $version = (string) InstalledVersions::getVersion($package);

        return (\preg_match('/^\d/', $version) === 1) ? $version : '';
    }
}
