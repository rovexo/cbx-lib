<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Readiness;

use Rovexo\CbxCore\Access\Staff\RequestHandlers;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Approvals\PendingApprovals;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientLists;

/**
 * Requests that wait while nobody who is told about them can act.
 */
class StuckRequests
{
    public function __construct(
        protected RequestHandlers $handlers,
        protected ReadyCheck $check,
        protected PendingApprovals $pending,
    ) {
    }

    /**
     * The people named to handle requests who cannot do it.
     *
     * @return array<string, array{name: string, why: string}> Account => what is missing
     */
    public function getUnready(): array
    {
        $unready = [];

        foreach ($this->handlers->getRequests() as $handler) {
            foreach ($handler['people'] as $person) {
                $why = $this->getObstacle($person);

                if ($why !== '') {
                    $unready[(string) $person['id']] = ['name' => $person['name'], 'why' => $why];
                }
            }
        }

        return $unready;
    }

    /**
     * The requests nobody who is named for them can decide.
     *
     * @param int|null $accountId Only what this person of the staff is named for; null for all
     * @return array<string, int> Label of the kind => how many wait
     */
    public function getStuck(?int $accountId = null): array
    {
        $stuck = [];

        foreach ($this->handlers->getRequests() as $handler) {
            if ($handler['key'] === RecipientLists::DEFAULT_ROW || $handler['people'] === []) {
                continue;
            }

            if ($accountId !== null && !\in_array((string) $accountId, \array_map('strval', \array_column($handler['people'], 'id')), true)) {
                continue;
            }

            foreach ($handler['people'] as $person) {
                if ($this->getObstacle($person) === '') {
                    continue 2;
                }
            }

            $count = \count($this->pending->getRowsOf($handler['key']));

            if ($count > 0) {
                $stuck[$handler['label']] = $count;
            }
        }

        return $stuck;
    }

    /**
     * What keeps somebody named under Who handles what from acting, in a few words; '' for nothing.
     *
     * @param array{id: int|string, name: string, isGone: bool, isBlocked: bool} $person
     */
    public function getObstacle(array $person): string
    {
        if ($person['isGone']) {
            return KText::_('PERMISSIONS_GONE', 'No longer there');
        }

        if ($person['isBlocked']) {
            return KText::_('PERMISSIONS_BLOCKED', 'Blocked');
        }

        $missing = \is_numeric($person['id']) ? $this->check->getMissingOf((int) $person['id']) : [];

        return ($missing !== []) ? $missing[0]->short : '';
    }
}
