<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

/**
 * What was asked for a language that is translated by machine, and how it stands.
 */
class TranslationPlan
{
    /** CBX asks the AI model of the store, which costs the store's tokens */
    public const BY_CBX = 'cbx';
    /** An agent of the store does it over MCP, on its own subscription. CBX asks no model */
    public const BY_AGENT = 'agent';

    public const READY = 'ready';
    public const RUNNING = 'running';
    public const PAUSED = 'paused';

    /**
     * @param string       $to         Language tag that is added
     * @param string       $from       Language tag the texts are translated from
     * @param list<string> $groups     TranslationGroups
     * @param bool         $isFormal   Whether customers are addressed formally
     * @param string       $about      What the store says about itself
     * @param string       $translator BY_CBX or BY_AGENT
     * @param string       $status     READY, RUNNING or PAUSED. Whether anything is left is counted, not kept
     * @param string       $message    Why it is paused
     */
    public function __construct(
        public readonly string $to,
        public readonly string $from,
        public readonly array $groups,
        public readonly bool $isFormal = true,
        public readonly string $about = '',
        public readonly string $translator = self::BY_CBX,
        public readonly string $status = self::READY,
        public readonly string $message = ''
    ) {
    }

    /**
     * The same plan with other values; what is left out stays.
     *
     * @param list<string>|null $groups
     */
    public function with(
        ?string $from = null,
        ?array $groups = null,
        ?bool $isFormal = null,
        ?string $about = null,
        ?string $translator = null,
        ?string $status = null,
        ?string $message = null
    ): self {
        return new self(
            $this->to,
            $from ?? $this->from,
            $groups ?? $this->groups,
            $isFormal ?? $this->isFormal,
            $about ?? $this->about,
            $translator ?? $this->translator,
            $status ?? $this->status,
            $message ?? $this->message
        );
    }

    /**
     * @param string                $model The model that translates
     * @param list<string>          $context StoreContext::getLines()
     * @param array<string, string> $words Fixed translations
     */
    public function getBrief(string $model, array $context, array $words): TranslationBrief
    {
        return new TranslationBrief($model, $this->from, $this->to, $this->isFormal, $context, $words);
    }
}
