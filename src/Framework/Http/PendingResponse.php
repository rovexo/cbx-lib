<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * What the task that runs now has said about its answer so far: a status, headers, a content type, or
 * the whole response.
 *
 * It is how a task that echoes gets a response with more than a body: `ConfigboxApiResponse::send()`
 * and `KenedoController::sendJsonResponse()` tell it what they told the platform, and the platform
 * classes tell it what they are told (`setResponseStatus()`, `setResponseHeader()`,
 * `setDocumentMimeType()`). The kernel makes the CapturedResponse from it.
 *
 * It also keeps the response a task was ended with (`getEnd()`), so that a block in the task that catches
 * everything cannot take the answer away with the TaskEnded.
 *
 * There is one per task that the kernel runs and per view it shows in a page of the host's;
 * `Cbx::get(Kernel::class)->getPendingResponse()` gives the innermost one, or null when neither runs.
 */
class PendingResponse
{
    protected ?int $status = null;

    /** @var array<string, string> */
    protected array $headers = [];

    protected ?string $contentType = null;

    protected ?Response $response = null;

    protected bool $started = false;

    protected bool $inPage = false;

    protected ?int $bufferLevel = null;

    protected ?Response $end = null;

    protected ?int $endLevel = null;

    /**
     * Says that a task starts. The first one is the task the kernel runs; any later one is a task that
     * this task runs itself (`$other->execute()`), whose answer is part of what this task echoes.
     *
     * @return bool Whether it is the task the kernel runs
     */
    public function startTask(): bool
    {
        $first = !$this->started;
        $this->started = true;

        return $first;
    }

    /**
     * Whether it belongs to a view in a page of the host's (Kernel::renderInPage()) and not to a task: CBX must
     * not end the process there.
     */
    public function isInPage(): bool
    {
        return $this->inPage;
    }

    public function setInPage(bool $inPage): void
    {
        $this->inPage = $inPage;
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function setStatus(int $status): void
    {
        $this->status = $status;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function setHeader(string $name, string $value): void
    {
        $this->headers[$name] = $value;
    }

    public function getContentType(): ?string
    {
        return $this->contentType;
    }

    public function setContentType(string $contentType): void
    {
        $this->contentType = $contentType;
    }

    /**
     * @return Response|null The response a task returned (KenedoController::execute() hands it in); null while there is none
     */
    public function getResponse(): ?Response
    {
        return $this->response;
    }

    /**
     * The whole answer. It wins over what the task echoes.
     */
    public function setResponse(Response $response): void
    {
        $this->response = $response;
    }

    /**
     * @return int|null The depth of the output buffers before the kernel opened its own for the task; null when no kernel said it
     */
    public function getBufferLevel(): ?int
    {
        return $this->bufferLevel;
    }

    public function setBufferLevel(int $level): void
    {
        $this->bufferLevel = $level;
    }

    /**
     * @return Response|null The response the task was ended with (a TaskEnded was thrown for it); null while it was not ended
     */
    public function getEnd(): ?Response
    {
        return $this->end;
    }

    /**
     * @return int|null The depth of output buffers that belongs to the host since the task was ended: what is open above it is dropped
     */
    public function getEndLevel(): ?int
    {
        return $this->endLevel;
    }

    /**
     * For code that takes a TaskEnded on purpose and lets the task go on (it ran something that may
     * redirect and wants to carry on whatever it did): the task is no longer ended. What the ended part
     * had echoed is gone.
     */
    public function forgetEnd(): void
    {
        $this->end = null;
        $this->endLevel = null;
    }

    /**
     * Notes that the task is ended with a response, before the TaskEnded is thrown: a block that catches
     * everything may take the TaskEnded, the kernel still knows the answer.
     *
     * @param int|null $level See getEndLevel(); null for the level the kernel started the task at
     */
    public function setEnd(Response $response, ?int $level = null): void
    {
        $this->end = $response;
        $this->endLevel = $level ?? $this->bufferLevel;
    }
}
