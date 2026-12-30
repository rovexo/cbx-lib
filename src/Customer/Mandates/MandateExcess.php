<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Mandates;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Pricing\PriceFormatter;

/**
 * Says whether an amount is above somebody's mandate (Mandates), and why.
 *
 * The ceilings are looked at in this order, and the first one the amount is above is the reason: per order
 * (the lower of the connection's and the company's), the connection's per month, the company's per month.
 * An amount that is above a ceiling by less than a hundredth of a cent is within it.
 */
class MandateExcess
{
    /** What an amount may be above a ceiling and still be within it: sums of rounded lines */
    protected const TOLERANCE = 0.00005;

    public function __construct(protected Mandates $mandates, protected PriceFormatter $prices, protected CurrencyRepository $currencies)
    {
    }

    /**
     * @param float $totalNet Net, in the store's currency
     * @param bool $viaConnection Whether an AI agent acts (its ceilings count) or the person in the shop
     * @return array{reason: string, limit: float, text: string}|null null: within the mandate. reason:
     *               connection_limit | company_limit | connection_month_limit | company_month_limit; limit:
     *               the ceiling; text: the sentence people read, with the amounts in the store's currency
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getExcess')]
    public function of(int $partyId, float $totalNet, bool $viaConnection = false): ?array
    {
        $mandate = $this->mandates->getOf($partyId, $viaConnection);
        $totalNet = \round($totalNet, 4);
        $company = (string) $mandate['company'];

        if ($mandate['perOrder'] !== null && $totalNet > $mandate['perOrder'] + self::TOLERANCE) {
            $byConnection = ($mandate['perOrderSource'] === 'connection');

            return [
                'reason' => $byConnection ? 'connection_limit' : 'company_limit',
                'limit' => $mandate['perOrder'],
                'text' => $byConnection
                    ? \sprintf(KText::_('COMMERCE2_MANDATE_OVER_CONNECTION', 'It is above what the assistant may order by itself (%s net).'), $this->money($mandate['perOrder']))
                    : \sprintf(KText::_('COMMERCE2_MANDATE_OVER_COMPANY', 'It is above what %s lets the buyer order per order (%s net).'), $company, $this->money($mandate['perOrder'])),
            ];
        }

        if ($mandate['connectionPerMonth'] !== null && $mandate['connectionOrderedThisMonth'] + $totalNet > $mandate['connectionPerMonth'] + self::TOLERANCE) {
            return [
                'reason' => 'connection_month_limit',
                'limit' => $mandate['connectionPerMonth'],
                'text' => \sprintf(
                    KText::_('COMMERCE2_MANDATE_OVER_CONNECTION_MONTH', 'With it the assistant would be above what it may order by itself per month (%s net, %s ordered so far).'),
                    $this->money($mandate['connectionPerMonth']),
                    $this->money($mandate['connectionOrderedThisMonth'])
                ),
            ];
        }

        if ($mandate['perMonth'] !== null && $mandate['orderedThisMonth'] + $totalNet > $mandate['perMonth'] + self::TOLERANCE) {
            return [
                'reason' => 'company_month_limit',
                'limit' => $mandate['perMonth'],
                'text' => \sprintf(
                    KText::_('COMMERCE2_MANDATE_OVER_MONTH', 'With it the buyer would be above what %s lets them order per month (%s net, %s ordered so far).'),
                    $company,
                    $this->money($mandate['perMonth']),
                    $this->money($mandate['orderedThisMonth'])
                ),
            ];
        }

        return null;
    }

    /**
     * @return string An amount of a mandate for a sentence people read: in the store's currency and its
     *                money format, e.g. "€ 15,000.00" or "15.000,00 €"
     */
    protected function money(float $amount): string
    {
        return $this->prices->formatIn($amount, (string) $this->currencies->getBase()?->code);
    }
}
