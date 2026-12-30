<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;

/**
 * The size a visitor named, against the size answers of a question.
 */
class StatedSizes
{
    public function __construct(protected Database $database, protected RecordTexts $recordTexts)
    {
    }

    /**
     * Sizes the visitor named, in millimetres: "etwa 1 m", "ca. 100 cm", "about 1 metre", "1,2 m", "1.000 mm".
     * A number with its unit; m³ and m² are not lengths. A point or comma in metres or centimetres is a
     * decimal; in millimetres "1.000" and "1,000" are a thousand.
     *
     * @param array<array-key, mixed> $texts
     * @return list<float>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getStatedSizes')]
    public function getStated(array $texts): array
    {
        $sizes = [];

        foreach ($texts as $text) {
            if (!\preg_match_all('/(?<![\p{L}\p{N}.,])(\d+(?:[.,]\d+)*)\s?(mm|cm|m|metres?|meters?|Metern?|millimet(?:re|er)s?|Millimetern?|centimet(?:re|er)s?|Zentimetern?)(?![\p{L}\p{N}\x{00B2}\x{00B3}\/])/iu', Loose::text($text), $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $mm = $this->toMillimetres($match[1], $match[2]);
                if ($mm > 0) {
                    $sizes[] = $mm;
                }
            }
        }

        return \array_values(\array_unique($sizes));
    }

    /**
     * A number and a length unit in millimetres; 0 when it is none.
     *
     * @param string $number as written
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::toMillimetres')]
    public function toMillimetres(string $number, string $unit): float
    {
        $unit = \mb_strtolower($unit);

        if ($unit === 'mm' || \strpos($unit, 'millimet') === 0) {
            $value = (float) \preg_replace('/[.,]/', '', $number);
            if (!\preg_match('/^\d{1,3}([.,]\d{3})+$/', $number) && \preg_match('/^\d+[.,]\d{1,2}$/', $number)) {
                $value = (float) \str_replace(',', '.', $number);
            }

            return $value;
        }

        $value = (float) \str_replace(',', '.', $number);

        if ($unit === 'cm' || \strpos($unit, 'centimet') === 0 || \strpos($unit, 'zentimet') === 0) {
            return $value * 10;
        }

        return $value * 1000;
    }

    /**
     * For set_selection: is the chosen answer of a size question the nearest to a size the visitor named?
     * Applies when every answer of the question is a length ("1,000 mm") and a size the visitor named lies
     * within the question's range (a quarter beyond its ends). Empty when the choice is fine or nothing applies.
     *
     * @param array<array-key, mixed> $visitorTexts what the visitor wrote in this conversation
     * @param string                  $selection    the answer id
     * @return array{}|array{visitorSaid: string, youChose: string, nearest: array{id: int, title: string}, atOrAbove: list<string>}
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::checkStatedSize')]
    public function check(array $visitorTexts, int $questionId, string $selection): array
    {
        if (!\ctype_digit($selection) || !$visitorTexts) {
            return [];
        }

        $stated = $this->getStated($visitorTexts);
        if (!$stated) {
            return [];
        }

        $answerIds = $this->database->getColumn(
            'SELECT `id` FROM `#__cbx_answers` WHERE `question_id` = :question AND `published` = 1 ORDER BY `ordering`',
            ['question' => $questionId]
        );

        $sizes = [];
        $titles = [];
        foreach ($answerIds as $answerId) {
            $answerId = (int) $answerId;
            $title = \trim($this->recordTexts->get(5, $answerId));
            if (!\preg_match('/^(\d+(?:[.,]\d+)*)\s?(mm|cm|m)$/iu', $title, $match)) {
                return [];
            }
            $sizes[$answerId] = $this->toMillimetres($match[1], $match[2]);
            $titles[$answerId] = $title;
        }

        $selected = (int) $selection;

        if (\count($sizes) < 2 || !isset($sizes[$selected])) {
            return [];
        }

        $min = \min($sizes);
        $max = \max($sizes);
        $relevant = [];
        foreach ($stated as $size) {
            if ($size >= $min * 0.75 && $size <= $max * 1.25) {
                $relevant[] = $size;
            }
        }

        if (!$relevant) {
            return [];
        }

        $chosen = $sizes[$selected];
        $nearestFor = null;
        $nearestId = 0;

        foreach ($relevant as $size) {
            $best = 0;
            foreach ($sizes as $answerId => $answerSize) {
                if (!$best || \abs($answerSize - $size) < \abs($sizes[$best] - $size)) {
                    $best = $answerId;
                }
            }
            if (\abs($chosen - $size) <= \abs($sizes[$best] - $size)) {
                return [];
            }
            if ($nearestFor === null) {
                $nearestFor = $size;
                $nearestId = $best;
            }
        }

        $atOrAbove = [];
        foreach ($sizes as $answerId => $answerSize) {
            if ($answerSize >= $nearestFor) {
                $atOrAbove[] = $titles[$answerId];
            }
        }

        return [
            'visitorSaid' => 'about ' . \round((float) $nearestFor) . ' mm',
            'youChose' => $titles[$selected],
            'nearest' => ['id' => $nearestId, 'title' => $titles[$nearestId]],
            'atOrAbove' => $atOrAbove,
        ];
    }
}
