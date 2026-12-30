<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Who is told about a quote that waits for prices (manual pricing, 3.8.190) - the setting "Who prices
 * requested quotes" and the accounts the store named for it.
 *
 *   manager   the quote's sales partner's regional sales manager, when they have an account that may price;
 *             else, and for quotes without a partner, the chosen accounts
 *   accounts  the chosen accounts (quote_pricers), always
 *
 * The setting decides who is told (QuotePricingRecipients); the permission decides who may price
 * (QuotePricingPermissions) - and an account named here may. The list is written by QuotePricerAccounts.
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 */
class QuotePricerSettings
{
    /** Commerce setting: manager | accounts */
    public const SETTING_MODE = 'quote_pricers_mode';

    /** Commerce setting: JSON list of platform user ids */
    public const SETTING_ACCOUNTS = 'quote_pricers';

    public const MODE_MANAGER = 'manager';
    public const MODE_ACCOUNTS = 'accounts';

    public function __construct(protected CommerceSettings $commerceSettings)
    {
    }

    /**
     * @return string manager | accounts
     */
    #[LegacyName('ConfigboxQuotePricing::getMode')]
    public function getMode(): string
    {
        return ($this->commerceSettings->get(self::SETTING_MODE, self::MODE_MANAGER) === self::MODE_ACCOUNTS) ? self::MODE_ACCOUNTS : self::MODE_MANAGER;
    }

    /**
     * @return array<string, string> mode => label
     */
    #[LegacyName('ConfigboxQuotePricing::getModeChoices')]
    public function getModeChoices(): array
    {
        return [
            self::MODE_MANAGER => KText::_('QUOTE_PRICING_MODE_MANAGER', 'The sales partner’s regional sales manager – else the people chosen below'),
            self::MODE_ACCOUNTS => KText::_('QUOTE_PRICING_MODE_ACCOUNTS', 'The people chosen below'),
        ];
    }

    /**
     * @return list<int> The chosen accounts (platform user ids)
     */
    #[LegacyName('ConfigboxQuotePricing::getAccountIds')]
    public function getAccountIds(): array
    {
        $stored = $this->commerceSettings->get(self::SETTING_ACCOUNTS, '');
        $decoded = \json_decode(\is_scalar($stored) ? (string) $stored : '', true);

        return $this->cleanAccountIds(\is_array($decoded) ? $decoded : []);
    }

    /**
     * @param array<array-key, mixed> $ids Platform user ids, as a form or a stored list gives them
     * @return list<int> Each account once, in the order given; what is no account id is left out
     */
    public function cleanAccountIds(array $ids): array
    {
        $out = [];

        foreach ($ids as $id) {
            // A list inside the list counts as before the types: account 1 when it holds something
            $id = \is_scalar($id) ? (int) $id : (int) (\is_array($id) && $id !== []);

            if ($id > 0 && !\in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return $out;
    }
}
