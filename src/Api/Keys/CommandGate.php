<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Actor;
use Rovexo\CbxCore\Access\CurrentActor;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Errors\SystemException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;

/**
 * Lets a command run or not. Every host's console asks it once, before the command does anything: it finds the key
 * (CBX_KEY, else the server key), says from here on who acts, and asks for the command's permission.
 */
class CommandGate
{
    /** What a command that was refused exits with */
    public const EXIT_REFUSED = 3;

    public function __construct(
        protected ServerKey $serverKey,
        protected KeyRights $rights,
        protected CommandPermissions $commands,
        protected CurrentActor $currentActor,
        protected AccessCheck $access,
        protected SchemaReader $schema,
    ) {
    }

    /**
     * @param string $command Its whole name: `configbox:cache:clear`
     * @param string $given The value of CBX_KEY; '' for none
     * @return string|null Why it may not run and what to do about it; null when it may
     */
    public function getRefusal(string $command, string $given): ?string
    {
        $needed = $this->commands->get($command);

        if ($needed === CommandPermissions::NO_KEY) {
            return null;
        }

        // Before the update that brings the keys there can be none: the store itself acts, and the update can run
        if (!$this->schema->hasColumn('#__cbx_api_tokens', 'owner_account_id')) {
            return null;
        }

        try {
            if ($given === '') {
                $this->serverKey->makeFirst();
            }
        } catch (SystemException $failure) {
            return $failure->getMessage();
        }

        $key = $this->serverKey->find($given);
        $actor = ($key === null) ? null : $this->rights->getActor($key);

        if ($actor === null) {
            return ($given !== '')
                ? 'The key in ' . ServerKey::VARIABLE . ' does not work here. It may be mistyped, revoked, expired, or a key of a customer.'
                : 'The server key does not work: its file is missing or cannot be read, or it belongs to another database. Make a new one with cbx:key:server --reset, or name another key in the environment variable ' . ServerKey::VARIABLE . '.';
        }

        $this->currentActor->actAs($actor);
        $this->serverKey->noteUse($actor->keyId);

        if ($needed === CommandPermissions::ANY_KEY || $needed === CommandPermissions::ASKS_ITSELF) {
            return null;
        }

        return $this->getRefusalFor($command, $needed);
    }

    /**
     * For an AI that is started on the server: it needs a key of its own. With the server key it would quietly get
     * every right.
     *
     * @param string $given The value of CBX_KEY
     */
    public function getRefusalOfAssistant(string $given): ?string
    {
        if ($given !== '' && $this->currentActor->get()->kind !== Actor::SERVER_KEY) {
            return null;
        }

        return 'An AI needs a key of its own, so that you decide what it may do. Make one with "' . ConfigboxCliHelper::getCliInvocation('cbx:key:create') . '" and give it to the AI in the environment variable ' . ServerKey::VARIABLE . '. The server key is not accepted here.';
    }

    /**
     * For a command that knows only when it runs what it needs (`run`, a store's own command).
     *
     * @param string|null $needed null for something nobody declared
     */
    public function getRefusalFor(string $command, ?string $needed): ?string
    {
        if ($needed === null) {
            if ($this->access->isUnlimited()) {
                return null;
            }

            $reason = 'The command ' . $command . ' does not say which permission it needs, so it runs only with a key that holds every permission. A store\'s own command names it with \'permission\' in its definition.';
        } elseif ($this->access->may($needed)) {
            return null;
        } else {
            $reason = 'The command ' . $command . ' needs the permission ' . $needed . ', which this key does not hold.';
        }

        KLog::log('Refused on the command line for ' . $this->currentActor->get()->describe() . ': ' . $reason, 'authorization');

        return $reason;
    }
}
