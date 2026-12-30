<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The help of the withdrawal fields (Settings and the setup assistant's legal step), with what the law of the
 * store's country says.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\WithdrawalHelpTexts`.
 */
class WithdrawalHelpTexts
{
    public function __construct(protected StoreAnswers $storeAnswers, protected CountryRules $rules)
    {
    }

    /**
     * The help of the withdrawal period's field: the least period the law of the store's country gives, or ''
     * where the country rules have no figure.
     *
     * @param string|null $iso null: the store's country
     */
    #[LegacyName('ConfigboxComplianceRules::getWithdrawalPeriodHelp')]
    public function getPeriodHelp(?string $iso = null): string
    {
        $iso = ($iso === null) ? $this->storeAnswers->getCountryCode() : \strtoupper($iso);
        $terms = $this->rules->getWithdrawalTerms($iso);

        if ($terms['periodDays'] === null || $iso === '') {
            return '';
        }

        return \sprintf(KText::_('WITHDRAWAL_PERIOD_LAW_HELP', 'For a store in %1$s, the law gives consumers at least %2$s days.'), $this->storeAnswers->getCountryName($iso), $terms['periodDays']);
    }

    /**
     * The help of "The period starts": when the law of the store's country starts the period for goods (the
     * profile's withdrawal goodsStart), and what CBX counts from - or only the latter where the country rules do
     * not say.
     *
     * @param string|null $iso null: the store's country
     */
    #[LegacyName('ConfigboxComplianceRules::getWithdrawalStartHelp')]
    public function getStartHelp(?string $iso = null): string
    {
        $iso = ($iso === null) ? $this->storeAnswers->getCountryCode() : \strtoupper($iso);
        $terms = $this->rules->getWithdrawalTerms($iso);
        $counts = KText::_('WITHDRAWAL_PERIOD_START_COUNTS_DELIVERY', 'CBX counts from the day the order is marked as shipped, plus your days for delivery. Let the period start with the order only for services and digital content.');

        if ($terms['goodsStart'] !== 'receipt' || $iso === '') {
            return $counts;
        }

        return \sprintf(KText::_('WITHDRAWAL_PERIOD_START_LAW_HELP', 'For goods, the law in %s starts the period on the day the customer receives them.'), $this->storeAnswers->getCountryName($iso)) . ' ' . $counts;
    }

    /**
     * The help of "Days for delivery" (ConfigboxWithdrawal::getDeliveryDays()). No law of the country rules sets a
     * number of days for the way to the customer - the period runs from the actual receipt - so the help names
     * none and says whose estimate it is.
     */
    #[LegacyName('ConfigboxComplianceRules::getWithdrawalDeliveryDaysHelp')]
    public function getDeliveryDaysHelp(): string
    {
        return KText::_('WITHDRAWAL_DELIVERY_DAYS_HELP', 'Your shop doesn\'t know the day a customer receives the goods. These days are added to the day you mark the order as shipped, and the withdrawal period starts after them. No law sets this number: the period starts when the customer really receives the goods, and if in doubt you must be able to show when that was. Choose enough days for your slowest delivery – with too few, the button closes while the customer can still withdraw.');
    }
}
