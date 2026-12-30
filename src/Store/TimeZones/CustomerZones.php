<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use KenedoTimeHelper;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The zone a customer sees times in - any ConfigBox user record: a signed-in customer, or a guest who already
 * gave an address.
 *
 *   1. the zone they chose themselves (`cbx_users`.`timezone`, on the customer forms)
 *   2. the zone of where they are (PlaceZones: their billing state and country)
 *   3. the browser's zone - only for the one who makes the request. Somebody else - the recipient of an e-mail,
 *      the customer a PDF is for - is asked WITHOUT the browser: it is the actor's browser, not theirs
 *   4. the store's default zone
 *
 * What was found is kept for the request; forget() after the customer changed their zone or address.
 */
class CustomerZones
{
    /** @var array<string, string> Zone per customer and "with the browser", for this request */
    protected array $zones = [];

    public function __construct(
        protected Database $database,
        protected ZoneNames $names,
        protected PlaceZones $places,
        protected BrowserZone $browser,
        protected StoreZone $store,
        protected Customers $customers
    ) {
    }

    /**
     * A customer's zone: their own choice, else where they are (billing state/country), else - only when they are
     * the one making the request - the browser's, else the store's.
     *
     * @param int $customerId ConfigBox user id; 0 and an id nobody has give the browser's or the store's
     * @param bool $withBrowser TRUE only for the reader of the request (an e-mail's recipient is not)
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getCustomerZoneName')]
    public function getName(int $customerId, bool $withBrowser = false): string
    {
        $key = $customerId . '-' . ($withBrowser ? 1 : 0);

        if (isset($this->zones[$key])) {
            return $this->zones[$key];
        }

        $zone = '';

        if ($customerId !== 0) {
            $row = Row::of($this->database->getRow('SELECT `timezone`, `billing_country_id`, `billing_state_id` FROM `#__cbx_users` WHERE `id` = :id', ['id' => $customerId]));

            if ($row !== null) {
                $zone = $this->names->isValid($row->string('timezone'))
                    ? $row->string('timezone')
                    : $this->places->getZone($row->int('billing_country_id'), $row->int('billing_state_id'));
            }
        }

        if ($zone === '' && $withBrowser) {
            $zone = $this->browser->getName();
        }

        if ($zone === '') {
            $zone = $this->store->getName();
        }

        return $this->zones[$key] = $zone;
    }

    /**
     * The zone of an e-mail's recipient: the customer with that address, else the store's (a shop manager's
     * address, an invitee without an account yet).
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getZoneForEmail')]
    public function getNameForEmail(string $email): string
    {
        $customerId = ($email !== '') ? $this->getCustomerIdByEmail($email) : 0;

        return ($customerId !== 0) ? $this->getName($customerId) : $this->store->getName();
    }

    /**
     * Stores a customer's own zone. '' - and what is no zone - clears it (back to "decided by where you are").
     *
     * @param int $customerId Nothing is stored for 0
     */
    #[LegacyName('ConfigboxTimeZoneHelper::setCustomerZone')]
    public function set(int $customerId, string $zone): void
    {
        if ($customerId === 0) {
            return;
        }

        $this->database->run(
            'UPDATE `#__cbx_users` SET `timezone` = :zone WHERE `id` = :id',
            ['zone' => $this->names->isValid($zone) ? $zone : null, 'id' => $customerId]
        );
        $this->forget();
    }

    /**
     * Forgets what was resolved in this request - after the customer changed their zone or address. The zone
     * the request's times are shown in is asked again as well.
     */
    #[LegacyName('ConfigboxTimeZoneHelper::resetCache')]
    public function forget(): void
    {
        $this->zones = [];
        $this->resetOutputZone();
    }

    /**
     * @return int The registered customer with that address, 0 for none
     */
    protected function getCustomerIdByEmail(string $email): int
    {
        return $this->customers->getIdByEmail($email) ?? 0;
    }

    /**
     * Makes the time helper ask for the reader's zone again, the next time a time is shown.
     */
    protected function resetOutputZone(): void
    {
        KenedoTimeHelper::setOutputTimeZoneResolver(['ConfigboxTimeZoneHelper', 'getReaderZoneName']);
    }
}
