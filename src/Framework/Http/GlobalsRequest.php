<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * The request PHP received: $_GET, $_POST, $_REQUEST, $_SERVER, $_COOKIE and $_FILES, read and written
 * in place. It is the request of the page being served unless a host handed in its own.
 *
 * Nothing is copied. The host, its plugins and old code of stores write to the superglobals directly, and
 * `KRequest` has always read them at the moment of the call: a copy taken at some point of the request
 * would miss what was written after it. So what is written there shows here at once, and what is set()
 * here shows there.
 *
 * A host that serves many requests in one process, or that has a request object of its own, makes a
 * Request from arrays for each request and hands it to the container.
 */
class GlobalsRequest extends Request
{
    /**
     * @param bool|null $slashed Whether the superglobals carry backslashes the host added; null for "as the
     *                           platform does it": WordPress adds them (wp_magic_quotes()), no other host does
     */
    public function __construct(?HtmlFilter $htmlFilter = null, ?bool $slashed = null)
    {
        parent::__construct(htmlFilter: $htmlFilter);

        $this->query = &$_GET;
        $this->post = &$_POST;
        $this->input = &$_REQUEST;
        $this->server = &$_SERVER;
        $this->cookies = &$_COOKIE;
        $this->files = &$_FILES;

        $this->slashed = $slashed;
    }

    protected function isSlashed(): bool
    {
        // Asked when a value is first read: the host may not be there yet when the request is made. WordPress puts
        // slashes into the arrays, whoever starts CBX in it
        return $this->slashed ??= isset($GLOBALS['wp_version']);
    }
}
