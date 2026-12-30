<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;

/**
 * The store's own words on an answer and its question.
 */
class AnswerFacts
{
    public function __construct(protected Database $database, protected RecordTexts $recordTexts)
    {
    }

    /**
     * What the store writes about an answer and its question, in the page's language: their descriptions,
     * verbatim. Empty texts are left out.
     *
     * @param string $selection the answer id (other selections - text, numbers - get the question's text only)
     * @return array{answer?: string, question?: string}
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getAnswerFacts')]
    public function get(int $questionId, string $selection): array
    {
        $facts = [];

        if (\ctype_digit($selection)) {
            $answerText = \trim(\strip_tags($this->recordTexts->get(15, (int) $selection)));
            if ($answerText !== '') {
                $facts['answer'] = $answerText;
            }
        }

        $questionText = \trim(\strip_tags($this->recordTexts->get(14, $questionId)));
        if ($questionText !== '') {
            $facts['question'] = $questionText;
        }

        return $facts;
    }

    /**
     * The title of a question's preset answer, in the page's language; '' without one.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getPresetAnswerTitle')]
    public function getPresetAnswerTitle(int $questionId): string
    {
        if (!$questionId) {
            return '';
        }

        $answerId = (int) $this->database->getValue(
            'SELECT `id` FROM `#__cbx_answers` WHERE `question_id` = :question AND `default` = 1 AND `published` = 1 ORDER BY `ordering` LIMIT 1',
            ['question' => $questionId]
        );

        return $answerId ? \trim($this->recordTexts->get(5, $answerId)) : '';
    }
}
