<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Reply check: a sentence that names an amount of money the turn's data does not hold goes. (A live German take
 * gave the material's share as "etwa 2.754 €", a figure the model had worked out itself and that did not add up.)
 *
 * An amount counts as held when the tool results, the prompt's blocks or the conversation so far write it (as a
 * price or as a number), or when it is the difference of two amounts of one tool result (a preview's before and
 * after).
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Replies\MoneyFigureChecks`.
 */
class MoneyFigureChecks
{
    public function __construct(protected ReplyWords $words)
    {
    }

    /**
     * The amounts of money a text writes, in cents: "6.052,00 €", "€ 420", "2,754.50 EUR".
     *
     * @return list<int>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getMoneyFigures')]
    public function getMoneyFigures(string $text): array
    {
        \preg_match_all('/(?:€|EUR)\s?(\d(?:[\d.,\' \x{202F}\x{00A0}]*\d)?)|(\d(?:[\d.,\' \x{202F}\x{00A0}]*\d)?)\s?(?:€|EUR)/u', $text, $found, PREG_SET_ORDER);

        $out = [];

        foreach ($found as $match) {
            $first = $match[1] ?? '';
            $out[] = $this->parseAmount(($first !== '') ? $first : ($match[2] ?? ''));
        }

        return $out;
    }

    /**
     * A written amount in cents: two digits after the last point or comma are cents, any other point, comma or
     * space groups thousands.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::parseAmount')]
    public function parseAmount(string $figure): int
    {
        $figure = (string) \preg_replace('/[\' \x{202F}\x{00A0}]/u', '', $figure);

        if (\preg_match('/^(.*)[.,](\d{2})$/', $figure, $parts)) {
            return (int) \preg_replace('/\D/', '', $parts[1]) * 100 + (int) $parts[2];
        }

        return (int) \preg_replace('/\D/', '', $figure) * 100;
    }

    /**
     * @param array<array-key, string> $toolResults The turn's tool results, as the model got them
     * @param string                   $context     The prompt's blocks and the conversation, as text
     * @return string The reply without the sentences that name an amount nobody gave; the reply as it was when
     *                nothing would be left
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::dropUnfoundFigures')]
    public function dropUnfoundFigures(string $text, array $toolResults, string $context): string
    {
        if (!$this->getMoneyFigures($text)) {
            return $text;
        }

        $known = [];

        foreach (\array_merge($toolResults, [$context]) as $source) {
            foreach ($this->getMoneyFigures($source) as $cents) {
                $known[$cents] = true;
            }

            // Numbers as data writes them: 6052, 6052.5, "6.052,00"
            \preg_match_all('/(?<![\d.,])\d+(?:[.,]\d+)*(?![\d])/', $source, $numbers);

            foreach ($numbers[0] as $number) {
                $known[$this->parseAmount($number)] = true;

                if (\preg_match('/^\d+\.\d+$/', $number)) {
                    $known[(int) \round((float) $number * 100)] = true;
                }
            }
        }

        foreach ($toolResults as $source) {
            $figures = \array_values(\array_unique($this->getMoneyFigures($source)));
            \preg_match_all('/"(?:amount|value|net|gross|total|before|after|price)[A-Za-z]*"\s*:\s*(\d+(?:\.\d+)?)/', $source, $raw);

            foreach ($raw[1] as $number) {
                $figures[] = (int) \round((float) $number * 100);
            }

            $figures = \array_values(\array_unique($figures));
            $count = \count($figures);

            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $known[\abs($figures[$i] - $figures[$j])] = true;
                }
            }
        }

        $lines = \explode("\n", $text);

        foreach ($lines as $l => $line) {
            $sentences = $this->words->splitSentences($line);

            foreach ($sentences as $s => $sentence) {
                foreach ($this->getMoneyFigures($sentence) as $cents) {
                    if (!isset($known[$cents])) {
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
