<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Knowledge;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Makes a text fit for a prompt: markup spends tokens and tells a model nothing.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Knowledge\PromptText` in
 * `<customization>/src/Assistant/Advisor/Knowledge/`.
 */
class PromptText
{
    /**
     * Markup out, whitespace collapsed, cut on a word boundary. A cut text ends in ' ...', so that the model sees
     * it reads a part and fetches the whole where the detail matters.
     *
     * @param int $maxChars Characters to keep; 0 or less keeps all
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::trimForPrompt')]
    public function shorten(string $text, int $maxChars): string
    {
        // <br> and block ends become spaces first: strip_tags() alone glues "...stairwells.<br>Also for" into one
        // word and the model reads a word that does not exist
        $text = \preg_replace('@<(br|/p|/div|/li|/h[1-6])[^>]*>@i', ' ', $text) ?? '';
        $text = \strip_tags($text);
        $text = \html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = \trim(\preg_replace('/\s+/u', ' ', $text) ?? '');

        if ($text === '' || $maxChars <= 0) {
            return $text;
        }

        if (\function_exists('mb_strlen') ? \mb_strlen($text, 'UTF-8') <= $maxChars : \strlen($text) <= $maxChars) {
            return $text;
        }

        $cut = \function_exists('mb_substr') ? \mb_substr($text, 0, $maxChars, 'UTF-8') : \substr($text, 0, $maxChars);

        $lastSpace = \strrpos($cut, ' ');

        // Only honour the word boundary when it does not throw most of the text away - a single 300-character
        // word would otherwise come back as almost nothing
        if ($lastSpace !== false && $lastSpace > ($maxChars / 2)) {
            $cut = \substr($cut, 0, $lastSpace);
        }

        return \rtrim($cut, " \t\n\r\0\x0B.,;:") . ' ...';
    }
}
