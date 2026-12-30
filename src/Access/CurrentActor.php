<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Runtime;
use Throwable;

/**
 * Who acts in this request. Whoever checks a key says so with actAs(); without that it is the person signed in to
 * the back office, or on the command line the store itself.
 */
class CurrentActor
{
    protected ?Actor $actor = null;

    public function __construct(protected BackOfficeUsers $backOfficeUsers, protected Runtime $runtime)
    {
    }

    public function get(): Actor
    {
        // The person signed in is asked for every time: a request may sign somebody in or out
        return $this->actor ?? $this->findOut();
    }

    /**
     * From here on the request acts as somebody else.
     *
     * @return Actor|null Who was named before, to give back with this method when the work is done
     */
    public function actAs(?Actor $actor): ?Actor
    {
        $before = $this->actor;
        $this->actor = $actor;

        return $before;
    }

    protected function findOut(): Actor
    {
        if ($this->runtime->isTrusted()) {
            return new Actor(Actor::STORE);
        }

        try {
            $accountId = $this->backOfficeUsers->getBackOfficeUserId();
        } catch (Throwable) {
            $accountId = 0;
        }

        return ($accountId !== 0) ? new Actor(Actor::PERSON, $accountId) : new Actor(Actor::NOBODY);
    }
}
