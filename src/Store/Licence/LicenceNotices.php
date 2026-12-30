<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use ConfigboxBomHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The licence notices for a place in the back office (spec §10) - never on the storefront: the licence as a
 * whole (it concerns every add-on), the offer to add the materials of orders placed while the bill of materials
 * was off, and the notices of the add-ons (AddonNotices).
 */
class LicenceNotices
{
    public function __construct(
        protected LicenceServer $server,
        protected LicenceState $state,
        protected StoredEntitlement $stored,
        protected LicenceVariables $variables,
        protected LicenceLinks $links,
        protected NoticeBuilder $builder,
        protected AddonGrace $grace,
        protected Addons $addons,
        protected AddonNotices $addonNotices,
        protected InstallationIdentity $identity,
        protected InstallationAddress $address,
        protected LicenceClock $clock
    ) {
    }

    /**
     * @param string $context dashboard | licence | addon (the screens of one add-on, $addon set)
     * @param string $addon   For the context addon
     * @return list<array{key: string, level: string, title: string, text: string, buttons: list<array{label: string, url: string, class: string}>, addon: string}>
     *         level is info, warning or danger
     */
    #[LegacyName('ConfigboxLicense::getNotices')]
    public function get(string $context = 'dashboard', string $addon = ''): array
    {
        $notices = [];

        if (!$this->server->isEnforced()) {
            return $notices;
        }

        $state = $this->state->get();
        $entitlement = $this->stored->get();
        $termEnd = Claims::text(Claims::at($entitlement, 'licence', 'termEnd'));
        $checkNow = ['label' => KText::_('LICENCE_BUTTON_CHECK_NOW', 'Check now'), 'url' => '', 'class' => 'trigger-licence-check-now'];
        $renew = ['label' => KText::_('LICENCE_BUTTON_RENEW', 'Renew licence'), 'url' => $this->links->getOrderUrl('', 'portal'), 'class' => ''];

        // The licence as a whole - everywhere, since it concerns every add-on
        switch ($state) {
            case 'check_failing':
                $since = $this->builder->formatTimestamp((int) $this->variables->get(LicenceVariables::LAST_SUCCESS));
                // Within the grace of an expired token the add-ons still run (AddonGrace)
                $paused = ($entitlement === null || (isset($entitlement['exp']) && Claims::int($entitlement['exp']) < $this->clock->now())) && $this->grace->getEnd() === 0;
                $notices[] = $this->builder->make(
                    'check_failing',
                    $paused ? 'danger' : 'warning',
                    $paused
                        ? \str_replace('{date}', $since, KText::_('LICENCE_NOTICE_CHECK_PAUSED_TITLE', 'Your add-ons are paused because CBX could not check your licence since {date}.'))
                        : \str_replace('{date}', $since, KText::_('LICENCE_NOTICE_CHECK_FAILING_TITLE', 'CBX could not check your licence since {date}.')),
                    $paused
                        ? KText::_('LICENCE_NOTICE_CHECK_PAUSED_TEXT', 'Your shop stays online. They are back with the next successful check.')
                        : KText::_('LICENCE_NOTICE_CHECK_FAILING_TEXT', 'Everything keeps working. CBX tries again by itself; if this message stays, click Check now or contact us.'),
                    [$checkNow]
                );
                break;

            case 'expiring':
                $notices[] = $this->builder->make(
                    'licence_ending',
                    'warning',
                    \str_replace('{date}', $this->builder->formatDate($termEnd), KText::_('LICENCE_NOTICE_LICENCE_ENDING_TITLE', 'Your CBX licence ends on {date}.')),
                    KText::_('LICENCE_NOTICE_LICENCE_ENDING_TEXT', 'Renew it to keep updates, support and your add-ons.'),
                    [$renew]
                );
                break;

            case 'expired_grace':
                $notices[] = $this->builder->make(
                    'licence_expired_grace',
                    'warning',
                    \str_replace('{date}', $this->builder->formatDate($termEnd), KText::_('LICENCE_NOTICE_EXPIRED_TITLE', 'Your CBX licence expired on {date}.')),
                    \str_replace('{graceDate}', $this->builder->formatDate(Claims::text(Claims::at($entitlement, 'licence', 'graceEnd'))), KText::_('LICENCE_NOTICE_EXPIRED_GRACE_TEXT', 'Your shop stays online. Renew by {graceDate} to keep your add-ons.')),
                    [$renew]
                );
                break;

            case 'expired':
                $notices[] = $this->builder->make(
                    'licence_expired',
                    'danger',
                    \str_replace('{date}', $this->builder->formatDate($termEnd), KText::_('LICENCE_NOTICE_EXPIRED_TITLE', 'Your CBX licence expired on {date}.')),
                    KText::_('LICENCE_NOTICE_EXPIRED_TEXT', 'Your shop stays online, but add-ons are off and products can no longer be changed. Renew to continue.'),
                    [$renew]
                );
                break;

            case 'suspended':
                $notices[] = $this->builder->make(
                    'licence_suspended',
                    'danger',
                    KText::_('LICENCE_NOTICE_SUSPENDED_TITLE', 'Your CBX licence is suspended.'),
                    KText::_('LICENCE_NOTICE_SUSPENDED_TEXT', 'Your shop stays online, but add-ons are off. Please contact us.'),
                    []
                );
                break;

            case 'domain_not_licensed':
                $notices[] = $this->builder->make(
                    'domain_not_licensed',
                    'danger',
                    \str_replace('{host}', $this->address->getSiteHost(), KText::_('LICENCE_NOTICE_DOMAIN_TITLE', 'This address ({host}) is not in your CBX licence.')),
                    \str_replace('{primary}', Claims::text(Claims::at($entitlement, 'domains', 'primary')), KText::_('LICENCE_NOTICE_DOMAIN_TEXT', 'Your licence is for {primary}. Add this address as a test domain in the client portal, or contact us.')),
                    [['label' => KText::_('LICENCE_BUTTON_MANAGE_DOMAINS', 'Manage domains'), 'url' => $this->links->getOrderUrl('', 'portal'), 'class' => '']]
                );
                break;

            case 'key_not_for_cb4':
                $getOne = $this->links->getOrderUrl('', 'portal');
                $getOne = ($getOne !== '') ? $getOne : LicenceLinks::WEBSITE_URL;
                $notices[] = $this->builder->make(
                    'key_not_for_cb4',
                    'danger',
                    KText::_('LICENCE_NOTICE_KEY_NOT_FOR_CB4_TITLE', 'This licence key is for CBX 2/3. CBX 4 needs a CBX 4 licence.'),
                    \str_replace('{url}', (string) \preg_replace('#^https?://#i', '', LicenceLinks::WEBSITE_URL), KText::_('LICENCE_NOTICE_KEY_NOT_FOR_CB4_TEXT', 'You get one at {url}. Enter its key under Settings › Licence key. Until then your shop stays online and products can be changed, but the add-ons are off.')),
                    [['label' => KText::_('LICENCE_BUTTON_GET_CB4_LICENCE', 'Get a CBX 4 licence'), 'url' => $getOne, 'class' => 'cb-licence-get-cb4']]
                );
                break;

            case 'denied':
                $notices[] = $this->builder->make(
                    'denied',
                    'danger',
                    \str_replace('{code}', Claims::text(Claims::at($entitlement, 'denial')), KText::_('LICENCE_NOTICE_DENIED_TITLE', 'The licence server refused this licence ({code}).')),
                    KText::_('LICENCE_NOTICE_SUSPENDED_TEXT', 'Your shop stays online, but add-ons are off. Please contact us.'),
                    [$checkNow]
                );
                break;

            case 'key_unknown':
                $notices[] = $this->builder->make(
                    'key_unknown',
                    'danger',
                    KText::_('LICENCE_NOTICE_KEY_UNKNOWN_TITLE', 'Your licence key was not recognised.'),
                    KText::_('LICENCE_NOTICE_KEY_UNKNOWN_TEXT', 'Check the key under Settings › Licence key, or find it in the client portal.'),
                    [$checkNow]
                );
                break;

            case 'unchecked':
                // No key at all: the health check says so ("No licence key is entered yet"), there is nothing to check
                if (!$this->identity->hasKey()) {
                    break;
                }

                $notices[] = $this->builder->make(
                    'unchecked',
                    'info',
                    KText::_('LICENCE_NOTICE_UNCHECKED_TITLE', 'Your licence has not been checked yet.'),
                    KText::_('LICENCE_NOTICE_UNCHECKED_TEXT', 'Add-ons switch on after the first check.'),
                    [$checkNow]
                );
                break;
        }

        // The bill of materials is back: offer once to add the materials of the orders placed meanwhile (D7)
        $backfillSince = (int) $this->variables->get(LicenceVariables::BOM_BACKFILL);

        if ($backfillSince > 0 && $context !== 'addon' && $this->addons->has(Addons::BOM)) {
            $missing = $this->countOrdersMissingMaterials($backfillSince);

            if ($missing > 0) {
                $notices[] = $this->builder->make(
                    'bom_backfill',
                    'info',
                    \str_replace('{count}', (string) $missing, KText::_('LICENCE_NOTICE_BOM_BACKFILL_TITLE', '{count} orders were placed while the bill of materials was off.')),
                    KText::_('LICENCE_NOTICE_BOM_BACKFILL_TEXT', 'Add their materials now? They are worked out from each order’s configuration with today’s materials lists and marked as added later.'),
                    [
                        ['label' => KText::_('LICENCE_BUTTON_BOM_BACKFILL', 'Add their materials'), 'url' => '', 'class' => 'trigger-licence-bom-backfill'],
                        ['label' => KText::_('LICENCE_BUTTON_BOM_BACKFILL_NO', 'No, thanks'), 'url' => '', 'class' => 'trigger-licence-bom-dismiss'],
                    ],
                    Addons::BOM
                );
            }
        }

        foreach (($context === 'addon') ? [$addon] : Addons::ALL as $id) {
            foreach ($this->addonNotices->getFor($id) as $notice) {
                $notices[] = $notice;
            }
        }

        return $notices;
    }

    /**
     * @return int How many orders placed since then have no materials. The bill of materials is not moved yet
     */
    protected function countOrdersMissingMaterials(int $since): int
    {
        return \count((array) ConfigboxBomHelper::getOrdersMissingMaterials($since));
    }
}
