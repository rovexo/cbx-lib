<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use DateTime;
use KenedoTimeHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\PriceFormatter;

/**
 * The words the approvals share: how long somebody has waited, an amount, a company that sounds alike, and
 * "already decided by ... on ...".
 */
class ApprovalTexts
{
    public function __construct(protected PriceFormatter $prices)
    {
    }

    /**
     * How long somebody has been waiting, in days: "today", "yesterday", "9 days ago".
     *
     * @param string $datetime UTC, as stored
     * @return string '' for what is no time
     */
    #[LegacyName('ConfigboxApprovals::getAgo')]
    public function getAgo(string $datetime): string
    {
        $then = DateTime::createFromFormat('!Y-m-d', self::toText(KenedoTimeHelper::getFormattedOnly($datetime, 'Y-m-d')));
        $today = DateTime::createFromFormat('!Y-m-d', self::toText(KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d')));

        if (!$then || !$today) {
            return '';
        }

        $days = (int) $then->diff($today)->format('%r%a');

        if ($days <= 0) {
            return KText::_('APPROVALS_AGO_TODAY', 'today');
        }

        return ($days === 1) ? KText::_('APPROVALS_AGO_YESTERDAY', 'yesterday') : \sprintf(KText::_('APPROVALS_AGO_DAYS', '%s days ago'), $days);
    }

    /**
     * One of the store's companies that sounds like the one a person named: "Your sales partner SP-1001 in
     * Linz. The name is alike."
     *
     * @param object $company partner_code (sales partners), city
     */
    #[LegacyName('ConfigboxApprovals::describeSimilarCompany')]
    public function describeSimilarCompany(object $company, bool $isPartner): string
    {
        $values = new Row(\get_object_vars($company));
        $code = $isPartner ? \trim($values->string('partner_code')) : '';
        $what = \trim(($isPartner ? KText::_('APPROVALS_SIMILAR_PARTNER', 'Your sales partner') : KText::_('APPROVALS_SIMILAR_COMPANY', 'Your customer')) . ' ' . $code);
        $city = \trim($values->string('city'));

        return (($city !== '') ? \sprintf(KText::_('APPROVALS_SIMILAR_IN', '%1$s in %2$s.'), $what, $city) : $what . '.') . ' ' . KText::_('APPROVALS_SIMILAR_NAME', 'The name is alike.');
    }

    /**
     * @return string The store's money format (symbol, the language's marks): "€ 15,000.00", "15.000,00 €"
     */
    #[LegacyName('ConfigboxApprovals::formatAmount')]
    public function formatAmount(float $amount, string $currency): string
    {
        return $this->prices->formatIn($amount, $currency);
    }

    /**
     * "This was already decided by Nina Hofer on 13.12.2026 14:05." - in the reader's zone.
     *
     * @param object $state ApprovalStates::getOf()
     */
    #[LegacyName('ConfigboxApprovals::describeDecided')]
    public function describeDecided(object $state): string
    {
        $values = new Row(\get_object_vars($state));
        $decidedAt = $values->string('decidedAt');
        $when = ($decidedAt !== '' && \substr($decidedAt, 0, 4) !== '0000') ? self::toText(KenedoTimeHelper::getFormatted($decidedAt)) : '';
        $who = \trim($values->string('decidedBy'));

        if ($who !== '' && $when !== '') {
            return \sprintf(KText::_('APPROVALS_ALREADY_DECIDED_BY_AT', 'This was already decided by %1$s on %2$s.'), $who, $when);
        }

        if ($when !== '') {
            return \sprintf(KText::_('APPROVALS_ALREADY_DECIDED_AT', 'This was already decided on %s.'), $when);
        }

        return KText::_('APPROVALS_ALREADY_DECIDED', 'This was already decided.');
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
