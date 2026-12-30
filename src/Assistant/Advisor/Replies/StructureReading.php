<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;

/**
 * Reads a product's structure (product, pages, questions, answers) as the reply checks need it. The structure is
 * a loose record, so every step is looked at before it is taken.
 */
class StructureReading
{
    /**
     * @param array<array-key, mixed> $structure
     * @return list<array<array-key, mixed>> The questions of every page, in the catalog's order
     */
    public static function questions(array $structure): array
    {
        $questions = [];

        foreach (TraceValues::items($structure['pages'] ?? null) as $page) {
            foreach (TraceValues::items(TraceValues::at($page, 'questions')) as $question) {
                if (\is_array($question)) {
                    $questions[] = $question;
                }
            }
        }

        return $questions;
    }

    /**
     * @param array<array-key, mixed> $question
     * @return list<array<array-key, mixed>> The question's answers
     */
    public static function answers(array $question): array
    {
        $answers = [];

        foreach (TraceValues::items($question['answers'] ?? null) as $answer) {
            if (\is_array($answer)) {
                $answers[] = $answer;
            }
        }

        return $answers;
    }

    /**
     * @param array<array-key, mixed> $question
     * @return array<int, string> The titles of the question's answers by their ids
     */
    public static function answerTitles(array $question): array
    {
        $titles = [];

        foreach (self::answers($question) as $answer) {
            $titles[TraceValues::int($answer['id'] ?? null)] = TraceValues::text($answer['title'] ?? null);
        }

        return $titles;
    }
}
