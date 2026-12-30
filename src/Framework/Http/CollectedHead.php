<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use Rovexo\CbxCore\Framework\Platform\ResponseHead;

/**
 * Keeps the status and the headers that CBX names outside of a task, for a host with responses of its own (Laravel,
 * Symfony). The host names it in getServices():
 *
 *     ResponseHead::class => CollectedHead::class,
 *
 * and gives it the answer before making its own response from that:
 *
 *     Cbx::get(ResponseHead::class)->applyTo($response);
 *
 * Each request has its own: Kernel::forgetRequest() lets go of it.
 */
class CollectedHead implements ResponseHead
{
    protected ?int $status = null;

    /** @var array<string, array{string, string}> Name in small letters => name, value */
    protected array $headers = [];

    public function setResponseStatus(int $status): void
    {
        $this->status = $status;
    }

    public function setResponseHeader(string $name, string $value): void
    {
        $this->headers[\strtolower($name)] = [$name, $value];
    }

    public function setDocumentMimeType(string $mimeType): void
    {
        $this->setResponseHeader('Content-Type', $mimeType);
    }

    public function markResponsePrivate(): void
    {
        $this->setResponseHeader('Cache-Control', 'private, no-store');
    }

    /**
     * Adds what was collected to the answer. What the answer says itself wins, and PHP does not send it a second time:
     * a task of a store may have called header().
     */
    public function applyTo(Response $response): void
    {
        $own = \array_change_key_case($response->getHeadersToSend());

        foreach ($this->headers as $key => [$name, $value]) {
            if (!isset($own[$key])) {
                $response->setHeader($name, $value);
            }
        }

        if ($this->status !== null && $response->getStatus() === 200) {
            $response->setStatus($this->status);
        }

        if (!\headers_sent()) {
            foreach (\array_keys($response->getHeadersToSend()) as $name) {
                \header_remove($name);
            }
        }

        $this->headers = [];
        $this->status = null;
    }
}
