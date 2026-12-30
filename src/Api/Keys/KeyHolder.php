<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

/**
 * Whom a key works for: a member of staff (personal), the store, the server's command line, or - with no kind of
 * these - a customer. Written with the key, never changed afterwards.
 */
class KeyHolder
{
    /** Works for one member of staff and never does more than they may */
    public const PERSONAL = 'personal';

    /** Works for the store: an ERP, a website */
    public const STORE = 'store';

    /** The command line of this server. Refused over the internet */
    public const SERVER = 'server';

    /**
     * @param string $kind One of the constants; '' for a key of a customer
     * @param int $ownerId Personal key: the owner's account in the host
     * @param bool $holdsEverything Personal key: everything the owner may do, now and later. Server key: every permission
     * @param int $contactId Store key: the account of the person to ask about it
     */
    public function __construct(
        public readonly string $kind,
        public readonly int $ownerId = 0,
        public readonly bool $holdsEverything = false,
        public readonly int $contactId = 0,
    ) {
    }
}
