<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

/**
 * What became of opening a link.
 */
class OpenedLink
{
    /** The link's configuration is a new cart position */
    public const STATUS_OPENED = 'opened';

    /** The visitor's configuration is the link's already: nothing was made */
    public const STATUS_UNCHANGED = 'unchanged';

    /** A short link whose time is up */
    public const STATUS_EXPIRED = 'expired';

    /** No link, or a link of another product */
    public const STATUS_INVALID = 'invalid';

    /**
     * @param int $cartPositionId The position that holds the link's configuration; 0 when nothing was opened
     * @param list<LeftOutQuestion> $leftOutQuestions The product's questions whose selection was left out
     * @param int $leftOutCount How many selections were left out: also counts questions the product no longer has
     */
    public function __construct(
        public readonly string $status,
        public readonly int $cartPositionId = 0,
        public readonly array $leftOutQuestions = [],
        public readonly int $leftOutCount = 0
    ) {
    }

    /**
     * @return array{status: string, cartPositionId: int, leftOut: list<string>, leftOutCount: int,
     *               leftOutQuestions: list<array{questionId: int, title: string, selection: string, pageId: int, applies: bool, isFile: bool}>}
     *         What the code from before the namespaces works with, and what the task openConfigurationLink answers;
     *         leftOut: the titles of the questions left out
     */
    public function toRecord(): array
    {
        $titles = [];
        $questions = [];

        foreach ($this->leftOutQuestions as $question) {
            $titles[] = $question->title;
            $questions[] = $question->toRecord();
        }

        return [
            'status' => $this->status,
            'cartPositionId' => $this->cartPositionId,
            'leftOut' => $titles,
            'leftOutCount' => $this->leftOutCount,
            'leftOutQuestions' => $questions,
        ];
    }
}
