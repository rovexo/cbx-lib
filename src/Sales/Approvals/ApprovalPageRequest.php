<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KLink;
use KRequest;
use KSession;

/**
 * What "Back to approvals" asks the request and the session, and the routing of a link.
 *
 * It asks the classes from before the interfaces (KRequest, KSession, KLink). A store replaces this class with
 * `CbxCustom\Sales\Approvals\ApprovalPageRequest`.
 */
class ApprovalPageRequest
{
    /**
     * @return string What the request carries in a parameter, without the blanks around it; '' for nothing
     */
    public function getParameter(string $name): string
    {
        $value = KRequest::getString($name, '');

        return \trim(\is_scalar($value) ? (string) $value : '');
    }

    /**
     * @return bool Whether the page brings itself up to date: a form sent (POST) or a request without a page load
     */
    public function isUpdate(): bool
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $with = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? null;

        return (\is_scalar($method) && \strtoupper((string) $method) === 'POST')
            || (\is_scalar($with) && \strtolower((string) $with) === 'xmlhttprequest');
    }

    public function remember(string $key, string $value): void
    {
        KSession::set($key, $value);
    }

    /**
     * @return string What was remembered; '' for nothing
     */
    public function recall(string $key): string
    {
        $value = KSession::get($key, '');

        return \is_scalar($value) ? (string) $value : '';
    }

    public function forget(string $key): void
    {
        KSession::delete($key);
    }

    /**
     * @return string The link as an address of the site
     */
    public function route(string $link): string
    {
        $url = KLink::getRoute($link, false);

        return \is_scalar($url) ? (string) $url : '';
    }
}
