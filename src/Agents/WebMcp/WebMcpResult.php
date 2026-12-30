<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\WebMcp;

/**
 * What one call of the browser's assistant came to: what the assistant reads, and what the page has to do.
 */
class WebMcpResult
{
    /**
     * @param array<array-key, mixed> $answer  What the assistant reads
     * @param string                  $confirm What the visitor is asked first; '' when nothing. Nothing was done then
     * @param string                  $key     Goes with $confirm (VisitorConfirmations)
     * @param array<string, mixed>    $page    What the page does: refresh (bool), redirectUrl, hostCartFields
     */
    public function __construct(
        public readonly array $answer,
        public readonly string $confirm = '',
        public readonly string $key = '',
        public readonly array $page = []
    ) {
    }

    /**
     * @return array<string, mixed> As the page's script gets it
     */
    public function toArray(): array
    {
        return ($this->confirm !== '')
            ? ['confirm' => ['text' => $this->confirm, 'key' => $this->key]]
            : ['answer' => (object) $this->answer, 'page' => (object) $this->page];
    }
}
