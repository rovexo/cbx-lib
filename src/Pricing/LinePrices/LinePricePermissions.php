<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\LinePrices;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Who may set which price of a quote line (3.8.205).
 *
 * THE LAYERS, per line (cbx_quote_line, copied verbatim onto cbx_order_line):
 *   list      what the product's pricing calculated when the line was frozen - never overwritten.
 *             unit_price_net, list_line_net, list_tax_amount, list_line_gross
 *   approver  the store's own price, set by a pricer, an approver or an administrator - on a quote
 *             that waits for prices (with the release) or on any open quote (StoreLinePrices).
 *             price_override_net (unit), approver_line_net, approver_tax_amount, approver_line_gross,
 *             approver_price_by_user_id, approver_price_at
 *   partner   what a sales partner charges ITS customer (Commerce2CommissionService::setCustomerPrices).
 *             partner_unit_price_net, partner_line_net, partner_tax_amount, partner_line_gross,
 *             partner_price_by_party_id, partner_price_at
 *
 * WHAT THE STORE CHARGES - the "buy price" of a partner, the price of a direct customer - is the
 * approver price, else the list price. It stays in line_total_net / taxable_amount / tax_amount, which
 * every total, the tax per rate, the discount, the order and the invoice read; the layers next to it are
 * what each reader is shown and the record of who changed what (LinePriceLayers).
 *
 * THE SETTINGS:
 *   quote_own_line_prices  (store, Settings > Quotes) Approvers and staff may set their own line prices.
 *   partner_line_prices    (store, Settings > Sales partners; customer group; sales partner company)
 *                          Sales partners may change prices for their customers - inherit | allow |
 *                          deny below the store, the most specific level that says something counts.
 * Both default to allow, which is what the store did before they existed.
 *
 * What a customer group says is kept for the request (forget() drops it).
 *
 * @see docs/technical/com_configbox_quote_line_prices.md
 */
class LinePricePermissions
{
    /** Commerce setting: may staff set their own line prices - '1' | '0' */
    public const SETTING_STAFF = 'quote_own_line_prices';

    /** Commerce setting / column on #__cbx_groups and #__cbx_company: may partners change prices */
    public const SETTING_PARTNER = 'partner_line_prices';

    public const INHERIT = 'inherit';
    public const ALLOW = 'allow';
    public const DENY = 'deny';

    /** Quote states whose line prices can still change */
    public const OPEN_STATUSES = ['requested', 'draft', 'sent'];

    /**
     * Open quote states in which the buyer already has the prices (automatic pricing: draft; manual: sent
     * after the release) - they hold until the quote expires: lower only (StoreLinePrices::set()).
     */
    public const QUOTED_STATUSES = ['draft', 'sent'];

    /** @var array<int, string> Customer group id => its rule, for this request */
    protected array $groupRules = [];

    public function __construct(
        protected QuotePricingPermissions $quotePricing,
        protected CommerceSettings $commerceSettings,
        protected SchemaReader $schema,
        protected Database $database,
    ) {
    }

    /**
     * @return string Why a price of a quote the buyer already has cannot go up - on the page, in the API.
     */
    #[LegacyName('ConfigboxLinePrices::getQuotedPricesHoldText')]
    public function getQuotedPricesHoldText(): string
    {
        return KText::_('LINE_PRICES_QUOTED_PRICES_HOLD', 'The customer has these prices, and they hold until the quote expires: a price can be lowered, not raised, and the discount raised, not lowered. To price it again, copy it into a new quote.');
    }

    /**
     * @return bool Whether approvers, pricers and administrators may give a line a price of their own.
     */
    #[LegacyName('ConfigboxLinePrices::staffMaySetPrices')]
    public function staffMaySetPrices(): bool
    {
        return $this->isSwitchedOn(self::SETTING_STAFF);
    }

    /**
     * @return bool The store's word on sales partners changing prices.
     */
    #[LegacyName('ConfigboxLinePrices::storeLetsPartnersChangePrices')]
    public function storeLetsPartnersChangePrices(): bool
    {
        return $this->isSwitchedOn(self::SETTING_PARTNER);
    }

    /**
     * @param string $value What a field or a column says
     * @return string inherit | allow | deny
     */
    #[LegacyName('ConfigboxLinePrices::normalise')]
    public function normalise(string $value): string
    {
        $value = strtolower(trim($value));

        return in_array($value, [self::ALLOW, self::DENY], true) ? $value : self::INHERIT;
    }

    /**
     * The choices of the field on a customer group or a company. "As the level above" names what that
     * level says, so nobody has to look it up.
     *
     * @param string|null $above allow | deny - what applies while the field leaves it to the level above;
     *                           null: the store's setting
     * @return array<string, string> inherit, allow, deny => in words
     */
    #[LegacyName('ConfigboxLinePrices::getChoices')]
    public function getChoices(?string $above = null): array
    {
        if ($above === null) {
            $above = $this->storeLetsPartnersChangePrices() ? self::ALLOW : self::DENY;
        }

        $labels = $this->getRuleLabels();

        return [
            self::INHERIT => sprintf(KText::_('LINE_PRICES_INHERIT_WITH', 'As the level above (%s)'), mb_strtolower($labels[$above] ?? '')),
            self::ALLOW => $labels[self::ALLOW],
            self::DENY => $labels[self::DENY],
        ];
    }

    /**
     * @return array<string, string> allow, deny => in words
     */
    #[LegacyName('ConfigboxLinePrices::getRuleLabels')]
    public function getRuleLabels(): array
    {
        return [
            self::ALLOW => KText::_('LINE_PRICES_ALLOWED', 'Allowed'),
            self::DENY => KText::_('LINE_PRICES_NOT_ALLOWED', 'Not allowed'),
        ];
    }

    /**
     * Whether a sales partner may change the prices for its customers: the store, then the partner's
     * customer group, then the partner itself - the most specific level that says allow or deny counts.
     *
     * @param object|null $partner A #__cbx_company row (a sales partner)
     * @return array{allowed: bool, level: string, steps: array<string, string>} level: store | group | partner;
     *         steps: level => inherit | allow | deny
     */
    #[LegacyName('ConfigboxLinePrices::resolvePartnerRule')]
    public function resolvePartnerRule(?object $partner): array
    {
        $steps = [
            'store' => $this->storeLetsPartnersChangePrices() ? self::ALLOW : self::DENY,
            'group' => self::INHERIT,
            'partner' => self::INHERIT,
        ];

        $row = Row::of($partner);

        if ($row !== null && !empty($row->raw('customer_group_id'))) {
            $steps['group'] = $this->normalise($this->getGroupRule($row->int('customer_group_id')));
        }

        if ($row !== null && $row->has('partner_line_prices')) {
            $steps['partner'] = $this->normalise($row->string('partner_line_prices'));
        }

        $level = 'store';
        $value = $steps['store'];

        foreach (['group', 'partner'] as $candidate) {
            if ($steps[$candidate] !== self::INHERIT) {
                $level = $candidate;
                $value = $steps[$candidate];
            }
        }

        return ['allowed' => ($value === self::ALLOW), 'level' => $level, 'steps' => $steps];
    }

    /**
     * @param object|null $partner A #__cbx_company row (a sales partner)
     */
    #[LegacyName('ConfigboxLinePrices::partnerMayChangePrices')]
    public function partnerMayChangePrices(?object $partner): bool
    {
        return $this->resolvePartnerRule($partner)['allowed'];
    }

    /**
     * Forgets what this request read.
     */
    #[LegacyName('ConfigboxLinePrices::flushCache')]
    public function forget(): void
    {
        $this->groupRules = [];
    }

    /**
     * The refusal a partner gets when it may not change prices - the same sentence on the page, in the
     * API and to an assistant.
     */
    #[LegacyName('ConfigboxLinePrices::getPartnerRefusal')]
    public function getPartnerRefusal(): string
    {
        return KText::_('LINE_PRICES_PARTNER_NOT_ALLOWED', 'Prices for your customers cannot be changed here. The store sets them - please contact your sales manager.');
    }

    /**
     * Why the store's own line prices of a quote cannot change, whoever asks: the store's setting and the quote's
     * state - '' when they can. StoreLinePrices::set() asks this again, so no way in (page, back office, API, CLI)
     * can skip it.
     *
     * @param object $quote A #__cbx_quote row
     */
    public function getChangeBlocker(object $quote): string
    {
        if (!$this->staffMaySetPrices()) {
            return KText::_('LINE_PRICES_STAFF_OFF', 'Your store does not let anybody set their own line prices: quotes keep the calculated prices (Settings > Quotes).');
        }

        $row = new Row(get_object_vars($quote));

        if (!in_array($row->string('status'), self::OPEN_STATUSES, true) || !empty($row->raw('converted_order_id'))) {
            return KText::_('LINE_PRICES_QUOTE_CLOSED', 'This quote is closed - its prices can no longer be changed.');
        }

        return '';
    }

    /**
     * Why the person in this request may NOT set the store's own line prices on a quote - '' when they may.
     *
     * @param object|null $quote A #__cbx_quote row, null for a quote that is not there
     * @param bool $backOffice Whether the back office asks (its refusal names the reason). Who may is the same
     *                         everywhere: QuotePricingPermissions::mayPriceQuote()
     */
    #[LegacyName('ConfigboxLinePrices::getStaffBlocker')]
    public function getStaffBlocker(?object $quote, bool $backOffice): string
    {
        if ($quote === null) {
            return KText::_('QUOTE_NOT_FOUND', 'There is no such quote.');
        }

        $blocker = $this->getChangeBlocker($quote);

        if ($blocker !== '') {
            return $blocker;
        }

        if ($this->quotePricing->mayPriceQuote($quote)) {
            return '';
        }

        if ($backOffice && $this->quotePricing->mayPrice()) {
            return KText::_('QUOTE_PRICING_NOT_YOUR_PARTNER', 'This quote is not one of your sales partners\' - it is priced by the administration of your store.');
        }

        return KText::_('QUOTE_PRICING_NOT_YOURS', 'This quote is not there, or not yours to price.');
    }

    /**
     * @return bool Whether a Commerce setting that is on unless the store switched it off ('0') is on
     */
    protected function isSwitchedOn(string $setting): bool
    {
        return $this->commerceSettings->get($setting, '1') !== '0';
    }

    /**
     * @return string The customer group's rule (inherit when it has none, or no such column yet)
     */
    protected function getGroupRule(int $groupId): string
    {
        if (!isset($this->groupRules[$groupId])) {
            $rule = self::INHERIT;

            if ($this->schema->hasColumn('#__cbx_groups', 'partner_line_prices')) {
                $stored = $this->database->getValue('SELECT `partner_line_prices` FROM `#__cbx_groups` WHERE `id` = :id', ['id' => $groupId]);
                $rule = $this->normalise((string) $stored);
            }

            $this->groupRules[$groupId] = $rule;
        }

        return $this->groupRules[$groupId];
    }
}
