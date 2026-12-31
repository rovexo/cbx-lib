<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Tasks;

/**
 * An answer with nothing of the host around it and nothing after it: the word a payment provider waits for, a page that
 * is no page of the shop. It goes to PHP directly, because the host would put its own page and its own status over it.
 *
 * The task ends the request afterwards ($this->finishResponse()).
 */
class BareAnswer
{
    /**
     * An answer to a machine: what was written before is dropped, and the body arrives byte for byte with this status.
     *
     * @param array<string, string> $headers More headers, name => value
     */
    public function sendToMachine(string $body, int $status = 200, string $contentType = 'text/plain; charset=utf-8', array $headers = []): void
    {
        while (\ob_get_level() > 0) {
            \ob_end_clean();
        }

        $this->sendHead($status, $contentType, $headers);
        echo $body;
    }

    /**
     * A whole HTML document of its own.
     *
     * @param array<string, string> $headers More headers, name => value
     */
    public function sendPage(string $html, int $status = 200, array $headers = []): void
    {
        $this->sendHead($status, 'text/html; charset=utf-8', $headers);
        echo $html;
    }

    /**
     * @param array<string, string> $headers
     */
    protected function sendHead(int $status, string $contentType, array $headers = []): void
    {
        \http_response_code($status);
        \header('Content-Type: ' . $contentType);

        foreach ($headers as $name => $value) {
            \header($name . ': ' . $value);
        }
    }
}
