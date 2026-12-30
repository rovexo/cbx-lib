<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Platform\ResponseHead;

/**
 * PHP keeps the status and the headers itself until the first output.
 */
class StandaloneResponseHead implements ResponseHead
{
    public function setResponseStatus(int $status): void
    {
        \http_response_code($status);
    }

    public function setResponseHeader(string $name, string $value): void
    {
        if (!\headers_sent()) {
            \header($name . ': ' . $value);
        }
    }

    public function setDocumentMimeType(string $mimeType): void
    {
        $this->setResponseHeader('Content-Type', $mimeType);
    }

    public function markResponsePrivate(): void
    {
        $this->setResponseHeader('Cache-Control', 'private, no-store');
    }
}
