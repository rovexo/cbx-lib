<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\WebMcp;

use Rovexo\CbxCore\Framework\Session\Session;

/**
 * The visitor's OK for one call of the browser's assistant.
 *
 * The server says what it needs an OK for and gives a key with it. The page shows the text to the visitor and sends
 * the call again with the key when they agree. A key holds once, for a few minutes, in this session, and for exactly
 * the call and the text the visitor saw: when the price or the consequences changed meanwhile, they are asked again.
 * The assistant is never given a key and has no input for one.
 */
class VisitorConfirmations
{
    protected const SESSION_KEY = 'webmcp_confirmations';

    protected const CONTEXT = 'com_configbox';

    protected const VALID_SECONDS = 600;

    protected const KEPT = 5;

    public function __construct(protected Session $session)
    {
    }

    /**
     * @param string $call What identifies the call (tool, input, configuration)
     * @param string $text What the visitor is asked
     * @return string The key
     */
    public function ask(string $call, string $text): string
    {
        $key = \bin2hex(\random_bytes(16));
        $open = $this->getOpen();
        $open[$key] = ['call' => $this->hash($call, $text), 'until' => $this->now() + self::VALID_SECONDS];
        $this->session->set(self::SESSION_KEY, \array_slice($open, -self::KEPT, null, true), self::CONTEXT);

        return $key;
    }

    /**
     * Whether the visitor agreed to this call, asked with this text. Uses the key up, whatever the answer.
     */
    public function take(string $key, string $call, string $text): bool
    {
        $open = $this->getOpen();

        if ($key === '' || !isset($open[$key])) {
            return false;
        }

        $asked = $open[$key];
        unset($open[$key]);
        $this->session->set(self::SESSION_KEY, $open, self::CONTEXT);

        return \hash_equals($asked['call'], $this->hash($call, $text));
    }

    /**
     * @return array<string, array{call: string, until: int}>
     */
    protected function getOpen(): array
    {
        $open = [];
        $stored = $this->session->get(self::SESSION_KEY, [], self::CONTEXT);

        foreach (\is_array($stored) ? $stored : [] as $key => $asked) {
            if (\is_array($asked) && \is_string($asked['call'] ?? null) && \is_int($asked['until'] ?? null) && $asked['until'] >= $this->now()) {
                $open[(string) $key] = ['call' => $asked['call'], 'until' => $asked['until']];
            }
        }

        return $open;
    }

    protected function hash(string $call, string $text): string
    {
        return \hash('sha256', $call . "\n" . $text);
    }

    protected function now(): int
    {
        return \time();
    }
}
