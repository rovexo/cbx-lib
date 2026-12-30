<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Security;

use ConfigboxFormTokenHelper;
use KenedoController;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * The request guard: whether the request that is being answered may run a task, by how it was asked.
 *
 * A task that changes something must not run because a link, an image tag or a page of another site made a
 * signed-in visitor's browser ask for it (cross-site request forgery). Each task has a guard (the controller
 * says which: `KenedoController::getRequestGuard()`), and this class decides whether the request meets it:
 *
 *   NONE   Any request. For tasks that only show or read something, and for the ones that prove their
 *          caller otherwise (API keys, signed callbacks of a payment provider, a one-time secret in a link).
 *   FORM   A POST that carries the session's form token (FormTokens), in the field or the header. The
 *          default for every task that changes something.
 *   API    A POST that carries the token, or that no browser sent from another site. For the documented
 *          runtime API: its clients keep a cookie jar, have no page to take a token from and are no
 *          browsers, and a browser always says where a request comes from (Sec-Fetch-Site, Origin).
 *   LINK   Any method, but not from another site. For the few low-harm tasks that shop pages reach with a
 *          plain link.
 *
 * A guard this class does not know is held to the strictest rule, FORM.
 *
 * EVERYTHING IS READ FROM THE REQUEST THAT IS BEING ANSWERED (CurrentRequest): its method, its headers as
 * the server values name them (HTTP_ORIGIN ...), its posted values. Never from PHP's superglobals. On Joomla,
 * WordPress and Magento that request is PHP's own (GlobalsRequest reads the superglobals in place), so
 * nothing changes there; a host that hands in a `Request` made from its own values gets the same decision
 * from those values.
 *
 * Nothing overrides the method: neither a `_method` parameter nor an X-HTTP-Method-Override header makes a
 * GET count as a POST.
 *
 * WHEN THE GUARD IS NOT ASKED (isAskedFor()): on the console, where there is no browser and no forged
 * request (Runtime::isConsole()), and for a task that another request runs inside itself
 * (`ConfigboxCliHelper::runTask()`: the MCP tools, the advisor's cart changes) - that request was asked for
 * properly and has been checked already.
 *
 * A store replaces a decision with `CbxCustom\Framework\Security\RequestGuard`. It can only be trusted as far
 * as that class: keep to refusing more, or to naming precisely what else is this site.
 *
 * @see FormTokens
 * @see KenedoController::getRequestGuard()
 */
class RequestGuard
{
    public const NONE = '';

    public const FORM = 'form';

    public const API = 'api';

    public const LINK = 'link';

    public function __construct(
        protected CurrentRequest $currentRequest,
        protected FormTokens $formTokens,
        protected Runtime $runtime,
    ) {
    }

    /**
     * Whether a task with this guard is checked at all in this run: not a task without a guard, not a task
     * run inside another request, not on the console.
     */
    public function isAskedFor(string $guard): bool
    {
        return $guard !== self::NONE && !$this->runsInsideAnotherRequest() && !$this->runtime->isConsole();
    }

    /**
     * Whether the request may run a task with this guard. See the class comment.
     */
    public function allows(string $guard): bool
    {
        if ($guard === self::NONE) {
            return true;
        }

        if ($guard === self::LINK) {
            return !$this->comesFromAnotherSite();
        }

        if (!$this->isPost()) {
            return false;
        }

        if ($this->carriesTheFormToken()) {
            return true;
        }

        return $guard === self::API && !$this->comesFromAnotherSite();
    }

    /**
     * @return bool Whether the request was sent with the POST method (written in any case)
     */
    public function isPost(): bool
    {
        return $this->currentRequest->get()->getMethod() === 'POST';
    }

    /**
     * Whether a browser says this request was started by a page of another site. Browsers send
     * Sec-Fetch-Site with every request (cross-site, same-site, same-origin, or none when the visitor typed
     * the address); one too old for that sends Origin with a POST and normally a Referer. A request with none
     * of the three is not a browser's, or one that shows nothing about itself: an API client with a cookie
     * jar, which nobody can make send anything.
     *
     * A sibling subdomain (same-site) counts as another site: it may be somebody else's. So does an Origin
     * or a Referer that names this host with a port the Host header does not have.
     */
    public function comesFromAnotherSite(): bool
    {
        $request = $this->currentRequest->get();
        $fetchSite = $request->getServer('HTTP_SEC_FETCH_SITE');

        if (!$this->isBlank($fetchSite)) {
            return !\in_array(\strtolower($fetchSite), ['same-origin', 'none'], true);
        }

        $ownHost = \strtolower($request->getServer('HTTP_HOST'));

        foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $header) {
            $value = $request->getServer($header);

            if ($this->isBlank($value)) {
                continue;
            }

            // Origin "null": a sandboxed frame, a data: URL, a redirect across sites - not this site
            if ($value === 'null') {
                return true;
            }

            $host = (string) \parse_url($value, PHP_URL_HOST);
            $port = \parse_url($value, PHP_URL_PORT);

            if (\is_int($port) && $port !== 0) {
                $host .= ':' . $port;
            }

            return $ownHost === '' || \strtolower($host) !== $ownHost;
        }

        return false;
    }

    /**
     * Whether a browser asked for the address as a page (a link, a bookmark, a form sent without a script),
     * not a script asking for data: no X-Requested-With (configbox/server and jQuery set it), and a
     * navigation (Sec-Fetch-Mode: navigate) or, from a browser that does not send that header, an Accept
     * that asks for HTML. An API client sends neither.
     *
     * It decides how a refusal is said: a page gets a message on the page it goes back to, a script gets
     * problem details.
     */
    public function isPageLoad(): bool
    {
        $request = $this->currentRequest->get();

        if (!$this->isBlank($request->getServer('HTTP_X_REQUESTED_WITH'))) {
            return false;
        }

        $fetchMode = $request->getServer('HTTP_SEC_FETCH_MODE');

        if (!$this->isBlank($fetchMode)) {
            return \strtolower($fetchMode) === 'navigate';
        }

        return \stripos($request->getServer('HTTP_ACCEPT'), 'text/html') !== false;
    }

    /**
     * Whether the request is a browser's plain form post: a POST that is a page load (isPageLoad()). The
     * form was sent without a script; its answer is a page, not JSON.
     */
    public function isPlainFormPost(): bool
    {
        return $this->isPost() && $this->isPageLoad();
    }

    /**
     * @return string The address of the page the request says it comes from (the Referer header) as it was
     *                sent; '' without one. It can name any site: check it before sending anybody there.
     */
    public function getReferer(): string
    {
        return $this->currentRequest->get()->getServer('HTTP_REFERER');
    }

    /**
     * @return string How the request was asked, for the log line of a refusal: its method, what the browser
     *                says about the site it comes from, and the Referer
     */
    public function describeRequest(): string
    {
        $request = $this->currentRequest->get();

        return 'method ' . $this->getServerOr($request, 'REQUEST_METHOD', '?')
            . ', site ' . $this->getServerOr($request, 'HTTP_SEC_FETCH_SITE', '-')
            . ', referer ' . $this->getServerOr($request, 'HTTP_REFERER', '-');
    }

    /**
     * Whether the request carries the session's form token (FormTokens::requestHasValidToken()).
     *
     * A store's `system_overrides/` copy of the old class `ConfigboxFormTokenHelper` is asked directly, as the
     * guard asked it before it was a service: the copy stays in charge of every task's guard also where the
     * container cannot make its stand-in for it (a cache folder that cannot be written).
     */
    protected function carriesTheFormToken(): bool
    {
        if (\class_exists(ConfigboxFormTokenHelper::class, false) && !\defined(ConfigboxFormTokenHelper::class . '::CBX_FACADE')) {
            return ConfigboxFormTokenHelper::requestHasValidToken() == true;
        }

        return $this->formTokens->requestHasValidToken();
    }

    /**
     * Whether another request runs this task inside itself: `ConfigboxCliHelper::runTask()` counts in
     * `KenedoController::$internalDispatchDepth` while it does.
     */
    protected function runsInsideAnotherRequest(): bool
    {
        return KenedoController::$internalDispatchDepth !== 0;
    }

    /**
     * What PHP's empty() says of a header: not sent, sent without a value, or sent as "0".
     */
    protected function isBlank(string $value): bool
    {
        return $value === '' || $value === '0';
    }

    /**
     * @return string A server value as it is; $default when the request has none
     */
    protected function getServerOr(Request $request, string $key, string $default): string
    {
        return $request->hasServer($key) ? $request->getServer($key) : $default;
    }
}
