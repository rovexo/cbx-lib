<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

/**
 * A question of a link whose selection could not be opened, as the page tells the visitor about it.
 */
class LeftOutQuestion
{
    /**
     * @param string $selection The title of the answer the link carried; '' where the store does not offer it any
     *                          more (anybody can write a link, so the name of an unpublished answer is not told),
     *                          and for what is no answer (a text, a number)
     * @param int $pageId The configurator page the question is on
     * @param bool $applies Whether the customer can answer the question now
     * @param bool $isFile Whether the question takes a file
     */
    public function __construct(
        public readonly int $questionId,
        public readonly string $title,
        public readonly string $selection,
        public readonly int $pageId,
        public readonly bool $applies,
        public readonly bool $isFile
    ) {
    }

    /**
     * @return array{questionId: int, title: string, selection: string, pageId: int, applies: bool, isFile: bool}
     */
    public function toRecord(): array
    {
        return [
            'questionId' => $this->questionId,
            'title' => $this->title,
            'selection' => $this->selection,
            'pageId' => $this->pageId,
            'applies' => $this->applies,
            'isFile' => $this->isFile,
        ];
    }
}
