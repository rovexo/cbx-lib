<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * The zone the reader of the request sees times in. The time helper asks it the first time a time is shown
 * (`ConfigboxTimeZoneHelper::getReaderZoneName` is registered as its resolver in helpers/init.php), so every
 * KenedoTimeHelper::getFormatted() shows the reader's zone without each caller asking.
 *
 * In the back office: the member of staff's own zone in the website's user account, else the browser's, else
 * the store's. On the storefront: the customer's (CustomerZones, with the browser), and for a back-office user
 * browsing without a customer record their own zone, else the browser's, else the store's.
 */
class ReaderZone
{
    public function __construct(
        protected Urls $urls,
        protected HostUsers $hostUsers,
        protected Session $session,
        protected CustomerZones $customers,
        protected BrowserZone $browser,
        protected StoreZone $store,
        protected ZoneNames $names
    ) {
    }

    #[LegacyName('ConfigboxTimeZoneHelper::getReaderZoneName')]
    public function getName(): string
    {
        if ($this->urls->isAdminArea()) {
            return $this->getStaffZoneName();
        }

        $customerId = $this->session->get('user_id', 0, 'com_configbox');
        $customerId = \is_scalar($customerId) ? (int) $customerId : 0;

        if ($customerId !== 0) {
            return $this->customers->getName($customerId, true);
        }

        // A back-office user browsing the storefront without a customer record of their own
        $hostUserId = $this->hostUsers->getUserId();

        if ($hostUserId !== 0) {
            $own = $this->hostUsers->getUserOwnTimezoneName($hostUserId);

            if ($this->names->isValid($own)) {
                return $own;
            }
        }

        $browser = $this->browser->getName();

        return ($browser !== '') ? $browser : $this->store->getName();
    }

    /**
     * Back-office staff: the zone in their account of the website, else the browser's, else the store's.
     *
     * @param int|null $hostUserId NULL for the current user. Somebody else is asked without the browser.
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getStaffZoneName')]
    public function getStaffZoneName(?int $hostUserId = null): string
    {
        $own = $this->hostUsers->getUserOwnTimezoneName($hostUserId);

        if ($this->names->isValid($own)) {
            return $own;
        }

        if ($hostUserId === null) {
            $browser = $this->browser->getName();

            if ($browser !== '') {
                return $browser;
            }
        }

        return $this->store->getName();
    }

    /**
     * The zone a form preselects for the current visitor: what the record has already, else what the request's
     * times are shown in.
     *
     * @param string $current The value the record already has
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getPreselectedZoneName')]
    public function getPreselected(string $current = ''): string
    {
        return $this->names->isValid($current) ? $current : $this->getOutputZoneName();
    }

    /**
     * @return string The zone the time helper shows the request's times in
     */
    protected function getOutputZoneName(): string
    {
        return (string) KenedoTimeHelper::getOutputTimeZoneName();
    }
}
