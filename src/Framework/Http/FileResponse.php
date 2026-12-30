<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use Closure;

/**
 * A file for the browser: one that is on disk (a path), or one that is written while it is sent (a
 * function that echoes it: a CSV made row by row, a PDF).
 *
 * The file is not read until it is sent, so a large one never sits in memory. `getBody()` reads or
 * makes it whole: for a small file, for tests, and for a host that cannot send while something is written.
 */
class FileResponse extends Response
{
    public const ATTACHMENT = 'attachment';

    public const INLINE = 'inline';

    protected ?string $path = null;

    /** @var (Closure(): void)|null */
    protected ?Closure $stream = null;

    protected string $fileName;

    /** Whether the file on disk is removed once it was sent */
    protected bool $temporary = false;

    /**
     * @param string|(Closure(): void) $file The path of a file, or a function that echoes the content
     * @param string $fileName The name the browser saves it under; '' for the name of the file on disk
     * @param string $contentType '' for 'application/octet-stream'
     * @param string $disposition ATTACHMENT (a download) or INLINE (shown in the browser)
     */
    public function __construct(string|Closure $file, string $fileName = '', string $contentType = '', string $disposition = self::ATTACHMENT)
    {
        if ($file instanceof Closure) {
            $this->stream = $file;
        } else {
            $this->path = $file;
        }

        $this->fileName = ($fileName !== '') ? $fileName : (($this->path !== null) ? \basename($this->path) : '');

        parent::__construct('', 200, [
            'Content-Type' => ($contentType !== '') ? $contentType : 'application/octet-stream',
            'Content-Disposition' => $disposition . (($this->fileName !== '') ? '; filename="' . \str_replace(['"', "\r", "\n"], '', $this->fileName) . '"' : ''),
        ]);
    }

    /**
     * @return string|null The file on disk; null when the content is written by a function
     */
    public function getPath(): ?string
    {
        return $this->path;
    }

    /**
     * @return (Closure(): void)|null The function that echoes the content; null when it is a file on disk
     */
    public function getStream(): ?Closure
    {
        return $this->stream;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    /**
     * Whether the file on disk was made for this download only (an export, a ZIP) and is removed once
     * it was sent. A host that sends the file itself from getPath() removes it then.
     */
    public function isTemporary(): bool
    {
        return $this->temporary;
    }

    /**
     * @return $this
     */
    public function setTemporary(bool $temporary): static
    {
        $this->temporary = $temporary;

        return $this;
    }

    /**
     * The whole content as text. A host sends a large file with sendBody() or from getPath() instead.
     */
    public function getBody(): string
    {
        if ($this->stream !== null) {
            \ob_start();

            try {
                ($this->stream)();
            } finally {
                $content = \ob_get_clean();
            }

            return \is_string($content) ? $content : '';
        }

        if ($this->path === null || !\is_file($this->path)) {
            return '';
        }

        $content = \file_get_contents($this->path);

        return \is_string($content) ? $content : '';
    }

    protected function sendHead(): void
    {
        if ($this->path !== null && $this->getHeader('Content-Length') === null && \is_file($this->path)) {
            $this->setHeader('Content-Length', (string) \filesize($this->path));
        }

        parent::sendHead();
    }

    protected function sendBody(): void
    {
        if ($this->stream !== null) {
            ($this->stream)();

            return;
        }

        if ($this->path !== null && \is_file($this->path)) {
            \readfile($this->path);

            if ($this->temporary) {
                @\unlink($this->path);
            }
        }
    }
}
