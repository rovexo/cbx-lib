<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * What a task from before the responses made: it echoed, and returned nothing. The body is what it
 * echoed, byte for byte.
 *
 * The status, the headers and the content type are what the task said through the component while it
 * ran (PendingResponse). On a host that the platform class tells directly (Joomla, WordPress, Magento)
 * the host has the status and the headers already: the response is handed over with its body only.
 *
 * A task that ended the request itself (`finishResponse()`, the platform's `endRequest()`) gives one that
 * is complete (isComplete()), when the switch "tasks end by exception" is on. That one also carries what
 * the task told PHP directly with header() and http_response_code(): a host that sends the response
 * itself needs all of it.
 */
class CapturedResponse extends Response
{
    /** Whether the task closed the kernel's output buffer and sent its output itself (a download that streams) */
    protected bool $streamed = false;

    /** Whether the task ended the request itself: the answer is this output alone, with nothing of the host around it */
    protected bool $complete = false;

    public function wasStreamed(): bool
    {
        return $this->streamed;
    }

    /**
     * @return $this
     */
    public function setStreamed(bool $streamed): static
    {
        $this->streamed = $streamed;

        return $this;
    }

    /**
     * Whether the task ended the request after its output (the platform's endRequest(), a controller's
     * finishResponse()): a download it wrote itself, a page of its own, the acknowledgement of a
     * payment notification. The answer is then this output alone: the host puts no page around it and
     * adds nothing to it. When it was streamed as well (wasStreamed()), it is out already and the host
     * has only to stop.
     *
     * Such a response also carries what the task told PHP directly (header(), http_response_code()).
     */
    public function isComplete(): bool
    {
        return $this->complete;
    }

    /**
     * @return $this
     */
    public function setComplete(bool $complete): static
    {
        $this->complete = $complete;

        return $this;
    }
}
