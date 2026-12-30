<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use Closure;
use Rovexo\CbxCore\Framework\ProcessScoped;

/**
 * Makes the responses a task returns:
 *
 *     return Cbx::get(Responses::class)->json(['data' => $rows]);
 *     return Cbx::get(Responses::class)->redirect($url, 303, $message, 'notice');
 *     return Cbx::get(Responses::class)->html($view->getHtml());
 *
 * A store's class `CbxCustom\Framework\Http\Responses` (in `<customization>/src/Framework/Http/`) that
 * extends this one stands in for it: to add a header to every JSON answer, to make responses of a class
 * of its own.
 *
 * It keeps nothing and belongs to the process (ProcessScoped), as the kernel that holds it does.
 */
class Responses implements ProcessScoped
{
    /**
     * A page or a part of one.
     */
    public function html(string $html, int $status = 200): HtmlResponse
    {
        return new HtmlResponse($html, $status);
    }

    /**
     * @param mixed $data Anything json_encode() takes
     * @param int $flags As for json_encode()
     */
    public function json(mixed $data, int $status = 200, int $flags = 0): JsonResponse
    {
        $json = \json_encode($data, $flags);

        return new JsonResponse(\is_string($json) ? $json : '', $status);
    }

    /**
     * JSON that is encoded already.
     *
     * @param string $contentType JsonResponse::TYPE_JSON, or TYPE_PROBLEM for problem details (RFC 9457)
     */
    public function jsonText(string $json, int $status = 200, string $contentType = JsonResponse::TYPE_JSON): JsonResponse
    {
        return (new JsonResponse($json, $status))->setContentType($contentType);
    }

    /**
     * @param int $status 303 after a form was posted, 301 for an address that moved for good
     * @param string $message What the next page tells the visitor; '' for nothing
     * @param string $messageType 'message', 'notice' or 'error'
     */
    public function redirect(string $url, int $status = 303, string $message = '', string $messageType = RedirectResponse::MESSAGE): RedirectResponse
    {
        return new RedirectResponse($url, $status, $message, $messageType);
    }

    /**
     * A file on disk as a download (or shown in the browser, with FileResponse::INLINE).
     */
    public function file(string $path, string $fileName = '', string $contentType = '', string $disposition = FileResponse::ATTACHMENT): FileResponse
    {
        return new FileResponse($path, $fileName, $contentType, $disposition);
    }

    /**
     * A file that is written while it is sent.
     *
     * @param Closure(): void $write Echoes the content
     */
    public function stream(Closure $write, string $fileName, string $contentType = '', string $disposition = FileResponse::ATTACHMENT): FileResponse
    {
        return new FileResponse($write, $fileName, $contentType, $disposition);
    }

    /**
     * A file whose content is at hand already (a CSV, a JSON document, a PDF that was made in memory),
     * as a download or shown in the browser.
     */
    public function download(string $content, string $fileName, string $contentType = '', string $disposition = FileResponse::ATTACHMENT): FileResponse
    {
        return new FileResponse(static function () use ($content): void {
            echo $content;
        }, $fileName, $contentType, $disposition);
    }

    /**
     * Nothing to show.
     */
    public function none(int $status = 204): EmptyResponse
    {
        return new EmptyResponse($status);
    }

    /**
     * What a task echoed, with what it said about its answer while it ran. The kernel calls this for a
     * task that returned nothing.
     */
    public function captured(string $output, ?PendingResponse $pending = null): CapturedResponse
    {
        $response = new CapturedResponse($output, $pending?->getStatus() ?? 200, $pending?->getHeaders() ?? []);

        if ($pending?->getContentType() !== null) {
            $response->setContentType($pending->getContentType());
        }

        return $response;
    }

    /**
     * The answer to a failed task for a request that asked for data. The kernel calls this.
     *
     * @param string $problemJson Problem details (RFC 9457), encoded
     */
    public function failure(string $problemJson, int $status): FailureResponse
    {
        return new FailureResponse($problemJson, $status);
    }
}
