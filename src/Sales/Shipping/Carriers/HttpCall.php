<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * A call a carrier module wants made.
 */
class HttpCall
{
    /**
     * @param array<string, string> $headers
     * @param int                   $timeout Seconds, 0 for the usual few: more where nobody waits in a checkout and an
     *                                       answer that is missed costs money (a label)
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly int $timeout = 0
    ) {
    }

    public function withTimeout(int $seconds): self
    {
        return new self($this->method, $this->url, $this->headers, $this->body, $seconds);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, string>   $headers
     */
    public static function postJson(string $url, array $data, array $headers = []): self
    {
        return new self('POST', $url, ['Content-Type' => 'application/json', 'Accept' => 'application/json'] + $headers, \json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    public static function postForm(string $url, array $fields, array $headers = []): self
    {
        return new self('POST', $url, ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'] + $headers, \http_build_query($fields));
    }

    /**
     * @param array<string, string> $headers
     */
    public static function get(string $url, array $headers = []): self
    {
        return new self('GET', $url, ['Accept' => 'application/json'] + $headers);
    }
}
