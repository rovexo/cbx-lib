<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http\Legacy;

use KenedoObserver;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Http\CapturedResponse;
use Rovexo\CbxCore\Framework\Http\EmptyResponse;
use Rovexo\CbxCore\Framework\Http\FailureResponse;
use Rovexo\CbxCore\Framework\Http\FileResponse;
use Rovexo\CbxCore\Framework\Http\RedirectResponse;
use Rovexo\CbxCore\Framework\Http\Response;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Platform\OldPlatform;

/**
 * Hands a response to the host through the platform class (`KenedoPlatform::p()`), the way the entry
 * file always handed over what a task echoed: a redirect through the platform's redirect(), anything
 * else through the `onBeforeRender` observers into the platform's renderOutput(), which puts it into the
 * host's page or sends it alone.
 *
 * This is the hand-over for the hosts that have a platform class (Joomla, WordPress, Magento), and what is
 * made for ResponseDelivery when a host brings none of its own.
 *
 * A store replaces it with `CbxCustom\Framework\Http\Legacy\PlatformDelivery`.
 */
class PlatformDelivery implements ResponseDelivery
{
    /**
     * Hands over the response of a request. Call it once, after `Kernel::handle()`.
     */
    public function deliver(Response $response): void
    {
        $platform = KenedoPlatform::p();

        if ($response instanceof RedirectResponse) {
            $this->redirect($response);

            return;
        }

        if ($response instanceof FileResponse) {
            $this->sendFile($response);

            return;
        }

        if ($response instanceof CapturedResponse && $response->isComplete()) {
            $this->sendAlone($response);

            return;
        }

        // What a task echoed has told the platform its status and headers itself; a response that was
        // returned carries them, and the platform learns them here. (OldPlatform leaves them on the response.)
        if (!$response instanceof CapturedResponse || $platform instanceof OldPlatform) {
            $this->applyHead($response);
        } else {
            $this->applyKeeping($response);
        }

        // Nothing to render: the host shows its page without a part of ConfigBox, or nothing at all
        if ($response instanceof EmptyResponse) {
            return;
        }

        // The task sent its output itself (it closed the output buffers to stream): nothing may follow it
        if ($response instanceof CapturedResponse && $response->wasStreamed()) {
            return;
        }

        $output = $response->getBody();

        // The answer to a failed task goes out as it is: the observers never saw it
        if (!$response instanceof FailureResponse) {
            KenedoObserver::triggerEvent('onBeforeRender', [&$output]);
        }

        $platform->renderOutput($output);

        // Give the platform a normal environment for the rest of its page
        $platform->restoreErrorHandler();
    }

    /**
     * Gives a response to the platform as the output of a task, for a dispatch that knows no responses:
     * the copies of the entry file that WordPress's plugin and Magento's module run, a store's own, a
     * view shown without a controller. The status and the headers go to the platform, the body is
     * echoed (the dispatch collects it as it collects every task's output), a redirect is made at once.
     */
    public function deliverAsOutput(Response $response): void
    {
        if ($response instanceof RedirectResponse) {
            $this->redirect($response);

            return;
        }

        if ($response instanceof FileResponse) {
            $this->sendFile($response);

            return;
        }

        if ($response instanceof CapturedResponse && $response->isComplete()) {
            $this->sendAlone($response);

            return;
        }

        if (!$response instanceof CapturedResponse) {
            $this->applyHead($response);
        }

        echo $response->getBody();
    }

    /**
     * The status, the headers and the content type, said to the platform.
     */
    public function applyHead(Response $response): void
    {
        $platform = KenedoPlatform::p();

        foreach ($response->getHeaders() as $name => $value) {
            if (\strtolower($name) !== 'content-type') {
                $platform->setResponseHeader($name, $value);
            }
        }

        $this->applyKeeping($response);

        // 200 is what the host answers anyway, and a page inside the host's page has no status of its own.
        // The status comes behind the headers: PHP answers 401 by itself for a header WWW-Authenticate, and 302 for a Location
        if ($response->getStatus() !== 200) {
            $platform->setResponseStatus($response->getStatus());
        }

        // HTML is what the host's document is already
        if ($response->getMimeType() !== '' && $response->getMimeType() !== 'text/html') {
            $platform->setDocumentMimeType($response->getMimeType());
        }
    }

    /**
     * How long the response may be kept and whether it may be listed, where a task or an observer says so.
     */
    protected function applyKeeping(Response $response): void
    {
        foreach ($response->getKeepingHeaders() as $name => $value) {
            KenedoPlatform::p()->setResponseHeader($name, $value);
        }
    }

    /**
     * The message for the next page, then the redirect. On every platform the redirect ends the process.
     */
    protected function redirect(RedirectResponse $response): void
    {
        $platform = KenedoPlatform::p();

        if ($response->getMessage() !== '') {
            $platform->sendSystemMessage($response->getMessage(), $response->getMessageType());
        }

        $platform->redirect($response->getUrl(), $response->getStatus());
    }

    /**
     * The answer of a task that ended the request after its output (the platform's endRequest()): the
     * output goes out as it is and the process ends, which is what the platform class did at that point
     * before the kernel caught the end of the task. The status and the headers are where the task put
     * them (PHP's own, or the platform's); nothing is added here.
     */
    protected function sendAlone(CapturedResponse $response): void
    {
        // Output the task sent itself is out already. What was still in the kernel's buffer goes where the end
        // of the process flushed it to: through the buffers the host has open.
        if (!$response->wasStreamed()) {
            echo $response->getBody();
        }

        KenedoPlatform::p()->endRequest();
    }

    /**
     * A file is the whole answer and the host cannot render it: it goes out through PHP, and the request
     * ends, as the tasks that send a download have always done it.
     */
    protected function sendFile(FileResponse $response): void
    {
        // What the host or the component buffered until now is no part of the file
        while (\ob_get_level() > 0) {
            \ob_end_clean();
        }

        $response->send();

        KenedoPlatform::p()->endRequest();
    }
}
