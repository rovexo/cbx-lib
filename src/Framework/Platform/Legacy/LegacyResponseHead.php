<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\ResponseHead;

/**
 * The status and the headers, handed to the platform object from before the interfaces.
 */
class LegacyResponseHead implements ResponseHead
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function setResponseStatus(int $status): void
    {
        $this->platform->run('setResponseStatus', $status);
    }

    public function setResponseHeader(string $name, string $value): void
    {
        $this->platform->run('setResponseHeader', $name, $value);
    }

    public function setDocumentMimeType(string $mimeType): void
    {
        $this->platform->run('setDocumentMimeType', $mimeType);
    }

    public function markResponsePrivate(): void
    {
        $this->platform->run('markResponsePrivate');
    }
}
