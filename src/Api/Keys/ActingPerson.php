<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use Rovexo\CbxCore\Access\CurrentActor;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The person behind what happens now: whoever is signed in, the owner of a personal key, the contact of a store key.
 */
class ActingPerson
{
    public function __construct(protected CurrentActor $currentActor, protected Database $database)
    {
    }

    /**
     * @return int The host's account, 0 when nobody stands behind it
     */
    public function getAccountId(): int
    {
        $actor = $this->currentActor->get();

        if ($actor->accountId > 0 || $actor->keyId <= 0) {
            return $actor->accountId;
        }

        $key = Row::of($this->database->getRow('SELECT `contact_account_id` FROM `#__cbx_api_tokens` WHERE `id` = :id', ['id' => $actor->keyId]));

        return ($key === null) ? 0 : $key->int('contact_account_id');
    }
}
