<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

/**
 * Who does something: a person, a key, or the store itself (a scheduled job). Every check and every log entry is
 * about an actor.
 */
class Actor
{
    /** A member of staff or a website approver, signed in */
    public const PERSON = 'person';

    /** A key that works for one member of staff */
    public const PERSONAL_KEY = 'personal_key';

    /** A key that works for the store */
    public const STORE_KEY = 'store_key';

    /** The key of the server's command line */
    public const SERVER_KEY = 'server_key';

    /** The store itself */
    public const STORE = 'store';

    /** Nobody is signed in and no key was shown */
    public const NOBODY = 'nobody';

    /**
     * @param string $kind One of the constants
     * @param int $accountId The host's account of the person, or of the key's owner; 0 for none
     * @param PermissionSet|null $limit What a key allows at most; null for no limit of its own
     * @param int $keyId The key's record, 0 for none
     * @param string $keyName The key's name, for the log
     * @param bool $viaAssistant Whether an AI assistant acts for the person or key
     */
    public function __construct(
        public readonly string $kind,
        public readonly int $accountId = 0,
        public readonly ?PermissionSet $limit = null,
        public readonly int $keyId = 0,
        public readonly string $keyName = '',
        public readonly bool $viaAssistant = false,
    ) {
    }

    /**
     * Whether what the actor may do comes from a member of staff (and ends with their rights).
     */
    public function hasOwner(): bool
    {
        return $this->kind === self::PERSON || $this->kind === self::PERSONAL_KEY;
    }

    public function isKey(): bool
    {
        return \in_array($this->kind, [self::PERSONAL_KEY, self::STORE_KEY, self::SERVER_KEY], true);
    }

    /**
     * The same actor through an assistant that may do no more than the limit.
     */
    public function throughAssistant(PermissionSet $limit): self
    {
        $limit = ($this->limit === null) ? $limit : $this->limit->intersect($limit);

        return new self($this->kind, $this->accountId, $limit, $this->keyId, $this->keyName, true);
    }

    /**
     * For the log: "person 42", "store key 7 (ERP), through an assistant".
     */
    public function describe(): string
    {
        $text = \str_replace('_', ' ', $this->kind);
        $id = $this->isKey() ? $this->keyId : $this->accountId;

        if ($id !== 0) {
            $text .= ' ' . $id;
        }

        if ($this->keyName !== '') {
            $text .= ' (' . $this->keyName . ')';
        }

        return $text . ($this->viaAssistant ? ', through an assistant' : '');
    }
}
