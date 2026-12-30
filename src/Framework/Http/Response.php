<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use InvalidArgumentException;

/**
 * What a task answers: a status, headers and a body.
 *
 * A task returns one (`return Cbx::get(Responses::class)->json($data);`), and the kernel hands it to
 * whoever asked: the entry file gives it to the host, a host with responses of its own (Laravel) turns
 * it into one of those, a test reads it. Nothing in here sends anything by itself; `send()` is for a
 * host that wants the response to go out through PHP.
 *
 * The kinds: HtmlResponse (a page or a part of one), JsonResponse, RedirectResponse, FileResponse,
 * EmptyResponse, and CapturedResponse for what a task from before the responses echoed. Make them with
 * the factory (Responses), which a store can replace.
 *
 * It can be changed after it was made (the setters give the response back, to chain them): an observer
 * of `onConfigboxAfterTask` adds a header, a task builds it up step by step.
 *
 * WHAT IT SAYS ABOUT KEEPING IT
 *
 * A cache of the host's (its page cache, Varnish) reads it here:
 *
 * - isPrivate(): one visitor's own. No cache that others read may keep it. The kernel says it of every
 *   answer whose task did not say otherwise.
 * - isPublic(): the same for everybody, or for everybody with the same values of getVariesBy(). Only a task
 *   that knows it says so.
 * - getMaxAge(): for how many seconds. 0, which it is unless a task says otherwise: not at all.
 * - isIndexable(): whether search engines may list it.
 *
 *     return $this->getResponses()->html($html)->setPublic()->setMaxAge(600)->setVariesBy(Response::BY_LANGUAGE);
 *
 * A header has one value; several of them stand in it separated by commas, which addHeader() does. Cookies are not
 * headers of a response: they are set through Cookies.
 */
class Response
{
    /** The interface's language */
    public const BY_LANGUAGE = 'language';

    /** The currency prices are shown in */
    public const BY_CURRENCY = 'currency';

    /** The visitor's customer group: its prices, and what it may see */
    public const BY_CUSTOMER_GROUP = 'customer_group';

    protected int $status;

    protected string $body;

    /** @var array<string, array{0: string, 1: string}> The name in lower case => the name as it was given, the value */
    protected array $headers = [];

    /** Whether the answer is the visitor's own (a cart, prices of a customer group): no shared cache may keep it */
    protected bool $private = false;

    /** Whether the task said that the answer is the same for everybody. False says nothing. */
    protected bool $public = false;

    /** For how many seconds the answer may be kept */
    protected int $maxAge = 0;

    /** @var list<string> What an answer that is public depends on */
    protected array $variesBy = [];

    protected bool $indexable = true;

    /**
     * @param array<string, string> $headers Name => value
     */
    public function __construct(string $body = '', int $status = 200, array $headers = [])
    {
        $this->body = $body;
        $this->status = $status;

        foreach ($headers as $name => $value) {
            $this->setHeader($name, $value);
        }
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * @return $this
     */
    public function setStatus(int $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * The headers the task gave. A host that sends the response takes getHeadersToSend().
     *
     * @return array<string, string> Name (as it was given) => value
     */
    public function getHeaders(): array
    {
        $headers = [];

        foreach ($this->headers as [$name, $value]) {
            $headers[$name] = $value;
        }

        return $headers;
    }

    /**
     * @param string $name In any case: 'Retry-After' and 'retry-after' are one header
     * @return string|null Null when the response has no such header
     */
    public function getHeader(string $name): ?string
    {
        return $this->headers[\strtolower($name)][1] ?? null;
    }

    /**
     * @return $this
     */
    public function setHeader(string $name, string $value): static
    {
        $this->headers[\strtolower($name)] = [$name, $value];

        return $this;
    }

    /**
     * Adds a value to those the header has: `Vary: Accept, Origin` is the same as two headers Vary.
     *
     * @return $this
     */
    public function addHeader(string $name, string $value): static
    {
        if (\strtolower($name) === 'set-cookie') {
            throw new InvalidArgumentException('Cookies cannot be put into one header. Set them with ' . Cookies::class . '.');
        }

        $before = $this->getHeader($name);

        return $this->setHeader($name, $before === null || $before === '' ? $value : $before . ', ' . $value);
    }

    /**
     * @return $this
     */
    public function removeHeader(string $name): static
    {
        unset($this->headers[\strtolower($name)]);

        return $this;
    }

    /**
     * @return string The Content-Type header, or the kind's own type when none was set; '' when the response names none
     */
    public function getContentType(): string
    {
        return $this->getHeader('Content-Type') ?? $this->getDefaultContentType();
    }

    /**
     * @return $this
     */
    public function setContentType(string $contentType): static
    {
        return $this->setHeader('Content-Type', $contentType);
    }

    /**
     * @return string The type without its parameters, in lower case: 'application/json' for 'application/json; charset=utf-8'
     */
    public function getMimeType(): string
    {
        return \strtolower(\trim(\explode(';', $this->getContentType())[0]));
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * @return $this
     */
    public function setBody(string $body): static
    {
        $this->body = $body;

        return $this;
    }

    public function isPrivate(): bool
    {
        return $this->private;
    }

    /**
     * @return $this
     */
    public function setPrivate(bool $private): static
    {
        $this->private = $private;
        $this->public = $this->public && !$private;

        return $this;
    }

    public function isPublic(): bool
    {
        return $this->public;
    }

    /**
     * Says that everybody gets the same answer: no cart, no name, no form token, no assistant's panel in it. What
     * depends on the language, the currency or the customer group is named with setVariesBy(). It is kept only when
     * setMaxAge() says for how long.
     *
     * @return $this
     */
    public function setPublic(bool $public = true): static
    {
        $this->public = $public;
        $this->private = $this->private && !$public;

        return $this;
    }

    public function getMaxAge(): int
    {
        return $this->maxAge;
    }

    /**
     * @param int $seconds 0 for not at all. A private answer is kept by the visitor's own browser only.
     * @return $this
     */
    public function setMaxAge(int $seconds): static
    {
        $this->maxAge = \max(0, $seconds);

        return $this;
    }

    /**
     * @return list<string> BY_* constants. A cache keeps one copy for each combination of their values, or none at all.
     */
    public function getVariesBy(): array
    {
        return $this->variesBy;
    }

    /**
     * @param string ...$what BY_* constants, in the place of those named before
     * @return $this
     */
    public function setVariesBy(string ...$what): static
    {
        $this->variesBy = \array_values(\array_unique($what));

        return $this;
    }

    public function isIndexable(): bool
    {
        return $this->indexable;
    }

    /**
     * @param bool $indexable False: search engines list neither the page nor what it links to
     * @return $this
     */
    public function setIndexable(bool $indexable): static
    {
        $this->indexable = $indexable;

        return $this;
    }

    /**
     * What a response that says more than "private" about itself tells in headers, for a host that sends it. Empty for
     * every other one, so that nothing is added to it. A header the task set itself wins.
     *
     * The caches between the server and the visitor know the address only. An answer that varies by something is not
     * for them; that is said to the host's own cache alone (getVariesBy()).
     *
     * @return array<string, string> Name => value
     */
    public function getKeepingHeaders(): array
    {
        $headers = [];

        if ($this->getHeader('Cache-Control') === null) {
            if ($this->private && $this->maxAge > 0) {
                $headers['Cache-Control'] = 'private, max-age=' . $this->maxAge;
            } elseif ($this->public) {
                $headers['Cache-Control'] = ($this->maxAge > 0 && $this->variesBy === []) ? 'public, max-age=' . $this->maxAge : 'private, no-store';
            }
        }

        if (!$this->indexable && $this->getHeader('X-Robots-Tag') === null) {
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }

        return $headers;
    }

    /**
     * Every header of the response as it leaves: what the task gave, the content type of its kind, and what it says about
     * keeping and listing it. For a host with responses of its own; send() sends the same.
     *
     * @return array<string, string> Name => value
     */
    public function getHeadersToSend(): array
    {
        $headers = $this->getHeaders() + $this->getKeepingHeaders();

        if ($this->getHeader('Content-Type') === null && $this->getContentType() !== '') {
            $headers['Content-Type'] = $this->getContentType();
        }

        if ($this->private && $this->getHeader('Cache-Control') === null && !isset($headers['Cache-Control'])) {
            $headers['Cache-Control'] = 'private, no-store';
        }

        return $headers;
    }

    /**
     * Sends the response through PHP: the status, the headers, then the body. For a host that has no
     * response of its own to turn this one into. The component's entry file does not call it: there the
     * host platform renders the body into its page (Legacy\PlatformDelivery).
     */
    public function send(): void
    {
        if (!\headers_sent()) {
            $this->sendHead();
        }

        $this->sendBody();
    }

    /**
     * The status and the headers, through PHP's header().
     */
    protected function sendHead(): void
    {
        foreach ($this->getHeadersToSend() as $name => $value) {
            \header($name . ': ' . $value);
        }

        // The status comes behind the headers: PHP answers 401 by itself for a header WWW-Authenticate, and 302 for a Location
        \http_response_code($this->status);
    }

    protected function sendBody(): void
    {
        echo $this->body;
    }

    /**
     * @return string The content type of the kind, for a response that was given none; '' for none
     */
    protected function getDefaultContentType(): string
    {
        return '';
    }
}
