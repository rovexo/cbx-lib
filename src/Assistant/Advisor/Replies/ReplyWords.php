<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * How the reply checks find a thing in a text: the words that name a title among its siblings, a word as a word
 * of its own, numbers without their thousands separators, the sentences of a line.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Replies\ReplyWords`.
 */
class ReplyWords
{
    /**
     * Whether the text names one of the things, each a list of naming words, as whole words ("230" is not found
     * in "2.302,00").
     *
     * @param array<array-key, array<array-key, string>> $things
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::namesAnyOf')]
    public function namesAnyOf(string $text, array $things): bool
    {
        $text = \mb_strtolower($text);

        foreach ($things as $words) {
            if ($words && $this->namesWord($text, $words)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The words of a title that name it among its siblings: a code with a digit ("IP66", "1.4301", "UL-508A"),
     * and words of six letters or more no sibling has, cut to eight letters so that a compound
     * ("Doppellippen-Tür") still matches. With no siblings, every such word.
     *
     * @param array<array-key, string> $siblings
     * @return list<string> lower case
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::namingWords')]
    public function namingWords(string $title, array $siblings): array
    {
        $siblingText = \mb_strtolower(\implode(' ', $siblings));
        $words = [];

        foreach (\preg_split('/[\s,;:()\/]+/u', \mb_strtolower($title)) ?: [] as $word) {
            $word = \trim($word, '.-–');

            if ($word === '') {
                continue;
            }

            if (\preg_match('/\d/u', $word)) {
                // "ul-508a-listung" names itself by "ul-508a"
                $code = (string) \preg_replace('/^((?:[^-]*-)*?[^-]*\d[^-]*).*$/u', '$1', $word);

                foreach (\array_unique([$word, $code]) as $candidate) {
                    // A code with letters ("ip66", "ul-508a"), a grade ("1.4301") or a number of three digits ("115")
                    $isCode = \preg_match('/\p{L}/u', $candidate) || \preg_match('/^\d\.\d{4}$/u', $candidate) || \preg_match('/^\d{3,}$/u', $candidate);

                    if ($isCode && \mb_strlen($candidate) >= 2 && \mb_strpos($siblingText, $candidate) === false) {
                        $words[] = $candidate;
                    }
                }

                continue;
            }

            if (\mb_strlen($word) >= 6) {
                $stem = \mb_substr($word, 0, 8);

                if (\mb_strpos($siblingText, $stem) === false) {
                    $words[] = $stem;
                }
            }
        }

        return \array_values(\array_unique($words));
    }

    /**
     * Where the first of the words appears in the text (whatever its case), as a byte offset.
     *
     * @param array<array-key, string> $words lower case
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::findWords')]
    public function findWords(string $text, array $words): int|false
    {
        $lower = \mb_strtolower($text);
        $first = false;

        foreach ($words as $word) {
            $at = \strpos($lower, $word);

            if ($at !== false && ($first === false || $at < $first)) {
                $first = $at;
            }
        }

        return $first;
    }

    /**
     * @return list<string> The sentences of a line of a reply
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::splitSentences')]
    public function splitSentences(string $line): array
    {
        return \preg_split('/(?<=[.!?])[ \t]+/u', $line) ?: [];
    }

    /**
     * A text with the thousands separators taken out of its numbers ("1.000 mm" -> "1000 mm"), so that a title
     * and a reply that write a number differently still match. A grade ("1.4301") and decimals stay.
     *
     * @return string lower case
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::withPlainNumbers')]
    public function withPlainNumbers(string $text): string
    {
        return \mb_strtolower((string) \preg_replace('/(?<=\d)[.,\x{202F}\x{00A0} ](?=\d{3}(?!\d))/u', '', $text));
    }

    /**
     * Whether a text names one of the words as a word of its own: nothing of a word before it, and a code or
     * number not running on ("100" is not in "1000 mm", "ip66" not in "ip667"). A cut stem ("doppelli") may go on
     * into its word.
     *
     * @param string                   $text  lower case
     * @param array<array-key, string> $words lower case
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::namesWord')]
    public function namesWord(string $text, array $words): bool
    {
        foreach ($words as $word) {
            $end = \preg_match('/\d$/u', $word) ? '(?!\d|[.,]\d)' : '';

            if (\preg_match('/(?<![\p{L}\d])' . \preg_quote($word, '/') . $end . '/u', $text)) {
                return true;
            }
        }

        return false;
    }

    /**
     * An answer's title up to its first comma ("115 V" of "115 V, 60 Hz, für Nordamerika") when no other answer's
     * title starts the same, else the whole title.
     *
     * @param array<array-key, string> $allTitles The titles of the question's answers
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::shortAnswerTitle')]
    public function shortAnswerTitle(string $title, array $allTitles): string
    {
        $short = \trim(\explode(',', $title)[0]);

        foreach ($allTitles as $other) {
            if ($other !== $title && \mb_stripos($other, $short) === 0) {
                return $title;
            }
        }

        return $short;
    }
}
