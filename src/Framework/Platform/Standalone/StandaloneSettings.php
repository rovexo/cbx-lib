<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Platform\DatabaseCredentials;

/**
 * What an installation without a host has to be told, since there is nobody to ask.
 */
class StandaloneSettings
{
    /** The file in the root folder that returns the settings as an array: the parameters below by their names */
    public const FILE = 'cbx-settings.php';

    /**
     * @param string $rootDir Where cache, logs and temporary files go
     * @param string $componentDir The component's folder
     * @param string $baseUrl The site's address without a slash at its end; '' for the address of the request
     * @param string $entryPath What comes behind it for every page
     * @param array<string, string> $languages The languages by their tag, with their names; the first is the main one
     * @param string $customizationDir '' for the folder in the component's data folder
     * @param string $secret A secret of the installation, for signing
     * @param string $version The version of CBX: its package knows it, the component's folder does not
     */
    public function __construct(
        public readonly string $rootDir,
        public readonly string $componentDir,
        public readonly string $baseUrl = '',
        public readonly string $entryPath = '/components/com_configbox/configbox.php',
        public readonly ?DatabaseCredentials $database = null,
        public readonly array $languages = ['en-GB' => 'English', 'de-DE' => 'German'],
        public readonly string $siteName = '',
        public readonly string $customizationDir = '',
        #[\SensitiveParameter]
        public readonly string $secret = '',
        public readonly bool $debug = false,
        public readonly string $version = '1.0.0',
    ) {
    }

    /**
     * The settings of the folder the component is in, two folders above it. Without the file everything is as the
     * constructor has it, and there is no database.
     */
    public static function find(string $componentDir): self
    {
        $settings = ['rootDir' => \dirname($componentDir, 2), 'componentDir' => $componentDir];
        $file = $settings['rootDir'] . '/' . self::FILE;

        return new self(...$settings + (\is_file($file) ? (array) require $file : []));
    }

    public function getCustomizationDir(): string
    {
        return ($this->customizationDir !== '') ? $this->customizationDir : $this->componentDir . '/data/customization';
    }
}
