<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Where the stand-ins of a test system answer (for the licence server, an AI model, the EU's VAT check, the receiver of
 * webhooks), on a host that does not serve the component's folder. Each is what follows the site's address.
 *
 * Only such a host has this interface: ask the container. Elsewhere the files of the component are addressed directly.
 */
interface TestPaths
{
    #[PlatformMethod('getAiMockPath')]
    public function getAiMockPath(): string;

    #[PlatformMethod('getLicenceMockPath')]
    public function getLicenceMockPath(): string;

    #[PlatformMethod('getViesMockPath')]
    public function getViesMockPath(): string;

    #[PlatformMethod('getTestReceiverPath')]
    public function getTestReceiverPath(): string;
}
