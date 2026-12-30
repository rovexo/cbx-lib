<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Http\CapturedResponse;
use Rovexo\CbxCore\Framework\Http\EmptyResponse;
use Rovexo\CbxCore\Framework\Http\FailureResponse;
use Rovexo\CbxCore\Framework\Http\FileResponse;
use Rovexo\CbxCore\Framework\Http\RedirectResponse;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\Response;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\Languages;

/**
 * Sends the response through PHP, a page inside a small HTML document.
 *
 * The message of a redirect is dropped: this host has no place where it could wait for the next page.
 */
class StandaloneDelivery implements ResponseDelivery
{
    public function __construct(
        protected Request $request,
        protected StandalonePage $page,
        protected Document $document,
        protected Languages $languages
    ) {
    }

    public function deliver(Response $response): void
    {
        if ($response instanceof CapturedResponse && $response->wasStreamed()) {
            return;
        }

        if ($this->goesOutAsItIs($response)) {
            $response->send();

            return;
        }

        $body = $response->getBody();
        KenedoObserver::triggerEvent('onBeforeRender', [&$body]);

        $response->setBody($this->isPage($response) ? $this->getPage($body) : $body)->send();
    }

    protected function goesOutAsItIs(Response $response): bool
    {
        return $response instanceof RedirectResponse
            || $response instanceof FileResponse
            || $response instanceof EmptyResponse
            || $response instanceof FailureResponse
            || ($response instanceof CapturedResponse && $response->isComplete());
    }

    protected function isPage(Response $response): bool
    {
        return $this->request->getOutputMode() !== Request::OUTPUT_ALONE
            && \in_array($response->getMimeType(), ['', 'text/html'], true);
    }

    protected function getPage(string $body): string
    {
        $page = $this->page;
        $languageTag = $this->languages->getLanguageTag();
        $baseUrl = $this->document->getDocumentBase();

        \ob_start();
        require __DIR__ . '/tmpl/page.php';

        return (string) \ob_get_clean();
    }
}
