<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use Rovexo\CbxCore\Assistant\Advisor\Briefing\ProductStructure;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Reply checks for codes and grades ("IP66", "1.4301", "UL-508A"): a code that was given the meaning of a
 * sibling gets its own back, and a sentence that names a grade or class neither the product's data nor the
 * visitor ever wrote goes.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Replies\CodeChecks`.
 */
class CodeChecks
{
    public function __construct(protected ReplyWords $words, protected ProductStructure $structure)
    {
    }

    /**
     * Answers titled "code - label" ("IP55 - dust protected"): where the reply writes one's code with the words
     * of another's label, the code's own label is put there.
     *
     * @param string $text The reply
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::correctCodeLabels')]
    public function correctLabels(string $text, int $productId): string
    {
        $structure = $this->structure->read($productId, 0);

        foreach (StructureReading::questions($structure) as $question) {
            $labels = [];

            foreach (StructureReading::answers($question) as $answer) {
                if (\preg_match('/^\s*(\S*\d\S*)\s+[-\x{2013}\x{2014}]\s+(\S.*)$/u', TraceValues::text($answer['title'] ?? null), $parts)) {
                    $labels[TraceValues::int($answer['id'] ?? null)] = ['code' => $parts[1], 'label' => \trim($parts[2])];
                }
            }

            if (\count($labels) < 2) {
                continue;
            }

            foreach ($labels as $answerId => $own) {
                $others = [];

                foreach ($labels as $otherId => $other) {
                    if ($otherId !== $answerId) {
                        $others[] = $other['label'];
                    }
                }

                $ownWords = $this->words->namingWords($own['label'], $others);
                $siblingWords = [];

                foreach ($labels as $otherId => $other) {
                    if ($otherId !== $answerId) {
                        $siblingWords = \array_merge($siblingWords, $this->words->namingWords($other['label'], [$own['label']]));
                    }
                }

                if (!$siblingWords) {
                    continue;
                }

                // The code, a dash or colon or bracket, then its label: words up to a comma, dash or full stop,
                // and before a joining word ("IP55 - staubgeschützt, aber für starkes Abspritzen ..." is not one)
                $pattern = '/(?<![\p{L}\d])(' . \preg_quote($own['code'], '/') . '(?:\*\*)?\s*(?:[-\x{2013}\x{2014}:(]|\*\*)\s*(?:\*\*)?)([^\n.,;!?)*\x{2013}\x{2014}]{1,60})/iu';

                $text = (string) \preg_replace_callback($pattern, function (array $m) use ($own, $ownWords, $siblingWords): string {
                    $whole = $m[0];
                    $m[2] = (\preg_split('/(?<!\p{L})(?:und|and|aber|but|oder|or|denn|weil|because|nicht|not|statt|instead)(?!\p{L})/iu', $m[2]) ?: [''])[0];
                    $tail = \substr($whole, \strlen($m[1] . $m[2]));
                    $phrase = \mb_strtolower($m[2]);

                    if (($ownWords && $this->words->findWords($phrase, $ownWords) !== false) || $this->words->findWords($phrase, $siblingWords) === false) {
                        return $whole;
                    }

                    // Up to the end of the last borrowed word: "Spritzwasserschutz für die Molkerei" keeps its tail
                    $end = 0;

                    foreach ($siblingWords as $word) {
                        $at = \mb_strrpos($phrase, $word);

                        if ($at !== false) {
                            \preg_match('/^\p{L}*/u', \mb_substr($m[2], $at + \mb_strlen($word)), $rest);
                            $end = \max($end, $at + \mb_strlen($word) + \mb_strlen($rest[0] ?? ''));
                        }
                    }

                    return $m[1] . $own['label'] . \mb_substr($m[2], $end) . $tail;
                }, $text);
            }
        }

        return $text;
    }

    /**
     * @param string                  $text         The reply
     * @param array<array-key, mixed> $productIds   The products the turn spoke of
     * @param array<array-key, mixed> $visitorTexts What the visitor wrote
     * @return string The reply without the sentences that name a code of a kind the data has, but that neither
     *                the data nor the visitor wrote; as it was when nothing would be left
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::dropInventedCodes')]
    public function dropInvented(string $text, array $productIds, array $visitorTexts): string
    {
        $pattern = '/(?<![\p{L}\d.,])(\d\.\d{4}|[A-Z]{2,4}[- ]?\d{2,4}[A-Z]?)(?![\p{L}\d]|[.,]\d)/u';

        if (!$productIds || !\preg_match($pattern, $text)) {
            return $text;
        }

        // The codes the data holds and their kinds: "GRADE" for d.dddd, the letters for the others
        $known = [];
        $kinds = [];
        $collect = static function (mixed $source) use ($pattern, &$known, &$kinds): void {
            \preg_match_all($pattern, TraceValues::text($source), $found);

            foreach ($found[1] as $code) {
                $normal = \strtoupper((string) \preg_replace('/[- ]/', '', $code));
                $known[$normal] = true;
                $kinds[\preg_match('/^\d/', $normal) ? 'GRADE' : (string) \preg_replace('/\d.*$/', '', $normal)] = true;
            }
        };

        foreach ($productIds as $productId) {
            $structure = $this->structure->read(TraceValues::int($productId), 0);
            $collect($structure['title'] ?? '');
            $collect($structure['description'] ?? '');

            foreach (StructureReading::questions($structure) as $question) {
                $collect($question['title'] ?? null);
                $collect($question['description'] ?? '');

                foreach (StructureReading::answers($question) as $answer) {
                    $collect($answer['title'] ?? null);
                    $collect($answer['description'] ?? '');
                }
            }
        }

        // What the visitor wrote is known, but makes no kind of its own
        $kindsOnly = $kinds;

        foreach ($visitorTexts as $visitorText) {
            $collect($visitorText);
        }

        $kinds = $kindsOnly;

        if (!$kinds) {
            return $text;
        }

        $lines = \explode("\n", $text);

        foreach ($lines as $l => $line) {
            $sentences = $this->words->splitSentences($line);

            foreach ($sentences as $s => $sentence) {
                \preg_match_all($pattern, $sentence, $found);

                foreach ($found[1] as $code) {
                    $normal = \strtoupper((string) \preg_replace('/[- ]/', '', $code));
                    $kind = \preg_match('/^\d/', $normal) ? 'GRADE' : (string) \preg_replace('/\d.*$/', '', $normal);

                    if (isset($kinds[$kind]) && !isset($known[$normal])) {
                        $sentences[$s] = '';

                        break;
                    }
                }
            }

            $lines[$l] = \trim(\implode(' ', \array_filter($sentences, static fn (string $sentence): bool => \trim($sentence) !== '')));
        }

        $result = \trim((string) \preg_replace('/\n{3,}/', "\n\n", \implode("\n", $lines)));

        return ($result === '') ? $text : $result;
    }
}
