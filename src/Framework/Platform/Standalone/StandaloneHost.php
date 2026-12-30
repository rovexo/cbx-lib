<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Platform\DatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\ErrorHandling;
use Rovexo\CbxCore\Framework\Platform\Host;
use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Platform\PhpErrorHandling;
use Rovexo\CbxCore\Framework\Platform\ResponseHead;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * CBX without a host: PHP, a folder and a database. It has no accounts, no back office, no menu and sends no mail.
 *
 * It is the reference for whoever writes a host: made of the contracts only, and of no more of them than a page needs.
 * The unit tests start CBX with it and hold it against the checks every host has to pass (Platform\Check).
 *
 * `initKenedo()` starts it where none of the known hosts is loaded.
 */
class StandaloneHost implements Host
{
    public function __construct(protected StandaloneSettings $settings)
    {
    }

    public function getName(): string
    {
        return 'standalone';
    }

    public function getContractsVersion(): int
    {
        return 1;
    }

    public function getCustomizationDir(): string
    {
        return $this->settings->getCustomizationDir();
    }

    public function getServices(): array
    {
        return [
            // Its own, for the services below
            StandaloneSettings::class => fn (): StandaloneSettings => $this->settings,

            Paths::class => StandalonePaths::class,
            Urls::class => StandaloneUrls::class,
            Languages::class => StandaloneLanguages::class,
            HostSettings::class => StandaloneHostSettings::class,
            DatabaseAccess::class => StandaloneDatabaseAccess::class,
            Document::class => StandaloneDocument::class,
            ResponseHead::class => StandaloneResponseHead::class,
            ResponseDelivery::class => StandaloneDelivery::class,
            ErrorHandling::class => PhpErrorHandling::class,
        ];
    }

    public function start(): void
    {
    }
}
