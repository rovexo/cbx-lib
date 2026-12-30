<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KenedoNotFoundException;
use KenedoObject;
use KenedoObserver;
use KenedoValidationException;
use KText;

/**
 * What every change of a recommendation is checked with before anything is written: the recommendation is there
 * and the account that acts may see it, and the store's own code has nothing against the change.
 *
 * THE EVENT `onConfigboxCheckRecommendationChange` (&$issues, $change, $rec, $data): a store's observer adds to
 * $issues - each with field, label and message - and the change is refused with them.
 *   $change  status, assign, deadline, note, create, vendor-revise, vendor-send, vendor-keep
 *   $rec     the recommendation before the change, null for a new one
 *   $data    what is about to be saved
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationChangeChecks`.
 */
class RecommendationChangeChecks
{
    public const EVENT = 'onConfigboxCheckRecommendationChange';

    public function __construct(protected Recommendations $recommendations, protected RecommendationPermissions $permissions)
    {
    }

    /**
     * The recommendation, for a change by the account that acts.
     *
     * @throws KenedoNotFoundException   When there is none with that id
     * @throws KenedoValidationException When the account that acts may not see it
     */
    public function requireVisible(int $id): KenedoObject
    {
        $rec = $this->recommendations->get($id);

        if ($rec === null) {
            throw new KenedoNotFoundException(KText::_('RECOMMENDATION_NOT_FOUND', 'This recommendation does not exist.'));
        }

        if (!$this->permissions->maySee($rec)) {
            throw new KenedoValidationException(KText::_('RECOMMENDATION_NOT_YOURS', 'This recommendation is not yours to see.'));
        }

        return $rec;
    }

    /**
     * Asks the store's own code whether a change may be saved, and refuses it with every problem found.
     *
     * @param string                   $change status, assign, deadline, note, create, vendor-revise, vendor-send, vendor-keep
     * @param object|null              $rec    The recommendation before the change, null for a new one
     * @param array<array-key, mixed>  $data   What is about to be saved
     * @param array<int, array<array-key, mixed>> $issues Problems found already: each field, label, message
     * @throws KenedoValidationException
     */
    public function check(string $change, ?object $rec, array $data, array $issues = []): void
    {
        KenedoObserver::triggerEvent(static::EVENT, [&$issues, $change, $rec, $data]);

        if ($issues) {
            throw new KenedoValidationException('', $issues);
        }
    }

    /**
     * A refusal that names the field it is about, so that the screen shows it there.
     *
     * @param string $field title, stakeholder, note, assigned_to_id, deadline
     */
    public function refuse(string $field, string $message): KenedoValidationException
    {
        return new KenedoValidationException($message, [['field' => $field, 'label' => '', 'message' => $message]]);
    }

    /**
     * @return string What is wrong, in one line
     */
    public function getProblemText(KenedoValidationException $e): string
    {
        $messages = [];

        foreach ((array) $e->getIssues() as $issue) {
            $message = \is_array($issue) ? ($issue['message'] ?? null) : null;
            if (\is_scalar($message) && $message) {
                $messages[] = (string) $message;
            }
        }

        return $messages ? implode(' ', $messages) : $e->getMessage();
    }
}
