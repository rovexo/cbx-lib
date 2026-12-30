<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * Deadlines of recommendations: whether one has passed, and what is wrong with one somebody typed.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationDeadlines`.
 */
class RecommendationDeadlines
{
    public function __construct(protected RecommendationTimes $times)
    {
    }

    /**
     * @param object $rec A recommendation: `deadline` and `status` are read
     * @return bool Whether its deadline has passed while it still wants work
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::isOverdue')]
    public function isOverdue(object $rec): bool
    {
        $row = new Row(get_object_vars($rec));

        return !empty($row->raw('deadline'))
            && \in_array($row->string('status'), Recommendations::ACTIVE_STATUSES, true)
            && $row->string('deadline') < $this->times->today();
    }

    /**
     * What is wrong with a deadline: it is no date, or a day that has passed. A deadline that stays as it is may
     * lie in the past - handing an overdue recommendation to somebody else changes the person only.
     *
     * @param string $deadline Y-m-d, '' for none
     * @param string $current  The deadline the recommendation has now
     * @return string The problem in the language of the request, '' when there is none
     */
    public function getProblem(string $deadline, string $current = ''): string
    {
        $deadline = trim($deadline);

        if ($deadline === '' || $deadline === $current) {
            return '';
        }

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $deadline, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return (string) KText::_('RECOMMENDATION_DEADLINE_INVALID', 'Pick a date for the deadline.');
        }

        if ($deadline < $this->times->today()) {
            return (string) KText::_('RECOMMENDATION_DEADLINE_PASSED', 'That day has passed. Pick a later one.');
        }

        return '';
    }
}
