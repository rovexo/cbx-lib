<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Which cart line a visitor's message names. Text matching, not judgement.
 */
class CartLineNaming
{
    /**
     * The one cart line the visitor's message names, or 0 when it names none or several.
     *
     * Which line's product title does what they just wrote quote the most of? It exists because the model
     * would not make the call on its own even holding the list.
     *
     * NOBODY QUOTES A PRODUCT TITLE IN FULL. A cart holds "Espresso Machine Product" and "E2E fixture product"
     * and the visitor says "Make the espresso machine three, please" - two of the three title words, in order,
     * and no whole title anywhere. That is how people name things, and it is not ambiguous.
     *
     * So the measure is the longest run of CONSECUTIVE title words quoted as a phrase in the
     * message, and the winner has to beat every other line outright. Still conservative, because a
     * named id is acted on as given:
     * - a run of one word only counts when that word is the entire title, so "product" or "machine"
     *   on its own names nothing;
     * - any tie is 0 - two of the same product, one title inside another ("Heavy 27" in
     *   "Heavy 270"), or two titles sharing the quoted phrase;
     * - a phrase under three characters is ignored, since short tokens turn up inside ordinary
     *   words.
     *
     * @param array<array-key, mixed> $lines   The cart lines, as CartLines::get() projects them
     * @param string                  $message What the visitor just wrote
     * @return int The cart position id, or 0
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getLineNamedInMessage')]
    public function getLineNamedIn(array $lines, string $message): int
    {
        $words = $this->tokenize($message);

        if (!\count($words)) {
            return 0;
        }

        // Padded, so a phrase lookup can require word boundaries on both ends.
        $haystack = ' ' . \implode(' ', $words) . ' ';

        $best = 0;
        $bestRun = 0;
        $tied = false;

        foreach ($lines as $line) {
            $titleWords = $this->tokenize(Loose::text(Loose::at($line, 'title')));
            $titleCount = \count($titleWords);
            $run = 0;

            for ($start = 0; $start < $titleCount; $start++) {
                // Longest first, and only lengths that could beat what this line already has.
                for ($length = $titleCount - $start; $length > $run; $length--) {
                    $phrase = \implode(' ', \array_slice($titleWords, $start, $length));
                    if (\mb_strlen($phrase) >= 3 && \mb_strpos($haystack, ' ' . $phrase . ' ') !== false) {
                        $run = $length;
                        break;
                    }
                }
            }

            // One word out of a longer title is not a naming - it is a word they happened to use.
            if ($run === 1 && $titleCount > 1) {
                $run = 0;
            }

            if ($run === 0) {
                continue;
            }

            $lineId = Loose::int(Loose::at($line, 'cartPositionId'));

            if ($run > $bestRun) {
                $bestRun = $run;
                $best = $lineId;
                $tied = false;
            } elseif ($run === $bestRun && $lineId !== $best) {
                $tied = true;
            }
        }

        return $tied ? 0 : $best;
    }

    /**
     * Lowercased words, punctuation dropped, letters and digits of any script kept - "Heavy 27" and
     * "Lumen 40" are product names, so digits are part of a title as much as letters are.
     *
     * @return list<string>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::tokenizeForMatching')]
    public function tokenize(string $text): array
    {
        $text = \mb_strtolower(\trim($text));
        $text = \preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);
        $words = \preg_split('/\s+/u', \trim((string) $text), -1, PREG_SPLIT_NO_EMPTY);

        return \is_array($words) ? $words : [];
    }
}
