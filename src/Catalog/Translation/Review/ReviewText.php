<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation\Review;

use Rovexo\CbxCore\Catalog\Translation\TranslatableField;

/**
 * A text with its translation as a person sees it who checks it.
 */
class ReviewText
{
    /** Sent back: another translation is on its way or waits for the agent */
    public const AGAIN = 'again';
    /** Not translated */
    public const MISSING = 'missing';
    /** Translated, and the translator or a changed source says to look at it */
    public const LOOK = 'look';
    public const UNAPPROVED = 'unapproved';
    public const APPROVED = 'approved';

    /**
     * @param string                $from      Language of the source
     * @param string                $place     What it is: "Question"
     * @param string                $title     What it belongs to: "Workbench"
     * @param int                   $productId 0 where it belongs to none
     * @param array<string, string> $others    The same text in other languages of the store
     * @param string                $state     One of the constants
     * @param string                $why       Why a person should look, '' for no reason
     * @param string                $wish      What was asked for when it was sent back
     * @param bool                  $isOwn     Whether a person wrote it
     * @param bool                  $isChanged Whether the source is newer than the translation
     * @param string                $element   The record it stands at on a page of the shop: `question-12`, '' for none
     */
    public function __construct(
        public readonly TranslatableField $field,
        public readonly int $key,
        public readonly string $from,
        public readonly string $source,
        public readonly string $translation,
        public readonly string $place,
        public readonly string $title,
        public readonly int $productId,
        public readonly array $others,
        public readonly string $state,
        public readonly string $why,
        public readonly string $wish,
        public readonly bool $isOwn,
        public readonly bool $isChanged,
        public readonly string $element
    ) {
    }

    public function getId(): string
    {
        return $this->field->type . ':' . $this->key;
    }

    /**
     * @return bool Whether it is written with formatting
     */
    public function isRich(): bool
    {
        return $this->field->input !== TranslatableField::PLAIN && \preg_match('/<[a-z][^>]*>/i', $this->source . $this->translation) === 1;
    }

    /**
     * @return array<string, mixed> For the scripts
     */
    public function toArray(): array
    {
        return [
            'id' => $this->getId(), 'from' => $this->from, 'source' => $this->source, 'translation' => $this->translation, 'place' => $this->place, 'title' => $this->title,
            'others' => $this->others, 'state' => $this->state, 'why' => $this->why, 'wish' => $this->wish, 'isOwn' => $this->isOwn, 'isChanged' => $this->isChanged,
            'isRich' => $this->isRich(), 'element' => $this->element,
        ];
    }
}
