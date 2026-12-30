<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use Rovexo\CbxCore\Assistant\Advisor\Briefing\ProductStructure;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\RuleSentences;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The answers of a product with the words that name each in a reply: the words of its title its sibling answers
 * do not share, and its short title ("1.000 mm", "IP66") where no sibling's title holds it.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Replies\AnswerMatchers`.
 *
 * @phpstan-type Matcher array{questionId: int, questionTitle: string, answerId: int, title: string, words: list<string>}
 */
class AnswerMatchers
{
    public function __construct(protected ReplyWords $words, protected ProductStructure $structure, protected RuleSentences $rules)
    {
    }

    /**
     * @return list<Matcher> words: lower case, numbers without thousands separators
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getAnswerMatchers')]
    public function get(int $productId): array
    {
        $structure = $this->structure->read($productId, 0);
        $matchers = [];

        foreach (StructureReading::questions($structure) as $question) {
            $titles = StructureReading::answerTitles($question);

            foreach ($titles as $answerId => $title) {
                $siblings = $titles;
                unset($siblings[$answerId]);

                $words = \array_map([$this->words, 'withPlainNumbers'], $this->words->namingWords($title, $siblings));

                $short = $this->words->withPlainNumbers($this->rules->subject($title));
                $sharedWithSibling = false;

                foreach ($siblings as $sibling) {
                    if (\mb_strpos($this->words->withPlainNumbers($sibling), $short) !== false) {
                        $sharedWithSibling = true;
                    }
                }

                if (\mb_strlen($short) >= 3 && !$sharedWithSibling) {
                    $words[] = $short;
                }

                if ($words) {
                    $matchers[] = [
                        'questionId' => TraceValues::int($question['id'] ?? null),
                        'questionTitle' => TraceValues::text($question['title'] ?? null),
                        'answerId' => $answerId,
                        'title' => $title,
                        'words' => \array_values(\array_unique($words)),
                    ];
                }
            }
        }

        return $matchers;
    }
}
