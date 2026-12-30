<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

/**
 * What a tool of the screen answers: the text the model reads, whether it is an error, and the journal row's
 * event (event_type, detail, payload - the panel acts on point, propose, scroll, refresh and draft).
 */
class ToolOutcomes
{
    /**
     * @return array{text: string, isError: bool, event: null} The tool did nothing, and why
     */
    public static function refuse(string $text): array
    {
        return ['text' => $text, 'isError' => true, 'event' => null];
    }
}
