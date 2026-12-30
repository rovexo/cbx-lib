<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\LinePrices;

use Commerce2CommissionService;
use Commerce2QuoteService;
use ConfigboxApiRepresentation;
use KenedoNotFoundException;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Api\Webhooks\ResourceChanges;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Approvals\AnsweringBackOfficeUser;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;
use Stringable;

/**
 * The store's own price of a quote line - the approver layer (see LinePricePermissions for the layers).
 *
 * set() is the one way in for a pricer, an approver, the back office, the API and the command line: it checks
 * what was entered, the store's setting and the quote's state, writes the lines (apply()) and has everything
 * that follows from the prices follow (LinePriceTotals). The release of prices on a quote that waits for them
 * writes its lines with apply() as well.
 *
 * @see docs/technical/com_configbox_quote_line_prices.md
 */
class StoreLinePrices
{
    /** The largest unit price anybody can enter (the columns hold 16 digits before the point) */
    public const PRICE_MAX = 999999999999;

    public function __construct(
        protected LinePricePermissions $permissions,
        protected LinePriceLayers $layers,
        protected LinePriceTotals $totals,
        protected BelowListPrices $belowList,
        protected Database $database,
        protected DocumentChangeTimes $changeTimes,
        protected ResourceChanges $resourceChanges,
        protected WebhookEmitter $webhooks,
        protected AnsweringBackOfficeUser $answering,
    ) {
    }

    /**
     * What is wrong with a unit price entered for a line - '' when nothing is.
     *
     * @param string $value What was entered
     */
    #[LegacyName('ConfigboxLinePrices::getPriceProblem')]
    public function getPriceProblem(string $value): string
    {
        $normalised = \str_replace(',', '.', \trim($value));

        if (\preg_match('/^-?(\d+\.?\d*|\.\d+)$/', $normalised) !== 1) {
            return \sprintf(KText::_('COMMERCE2_PARTNER_PRICE_INVALID', '%s is not a price.'), \trim($value));
        }

        if ((float) $normalised < 0) {
            return KText::_('COMMERCE2_PARTNER_PRICE_NEGATIVE', 'A price cannot be below zero.');
        }

        if ((float) $normalised > self::PRICE_MAX) {
            return KText::_('COMMERCE2_PARTNER_PRICE_TOO_HIGH', 'That price is too high. Please check it.');
        }

        return '';
    }

    /**
     * The name of a line's unit price field on the pricing page and the back-office quote - and the field a
     * refusal names.
     */
    #[LegacyName('ConfigboxLinePrices::fieldName')]
    public function fieldName(int $lineId): string
    {
        return 'unit_price[' . $lineId . ']';
    }

    /**
     * Sets the store's own unit price of lines of an open quote (or takes it off: the line is at its list
     * price again), and the quote's discount in percent. Everything that follows from the prices follows:
     * the line's tax, the quote's totals and tax per rate, the discount, what a sales partner earns.
     *
     * The caller has asked LinePricePermissions::getStaffBlocker() - this checks the store's setting and the
     * quote's state again, so no way in (page, back office, API, CLI) can skip them.
     *
     * @param array<array-key, mixed> $unitNetByLineId line id => unit net price; '', null or the list price itself =
     *                                                 back to the list price; a line not named keeps what it has
     * @param int $byUserId The host user acting (0 from the CLI or an API key)
     * @param float|int|string|false|null $discountPct false: unchanged; null or '': no quote discount; a number 0-100
     * @param string $reason Why, stored on the lines given a price
     * @return array<string, mixed> getFigures() of the quote afterwards
     * @throws KenedoNotFoundException|KenedoValidationException
     */
    #[LegacyName('ConfigboxLinePrices::setStorePrices')]
    public function set(int $quoteId, array $unitNetByLineId, int $byUserId = 0, float|int|string|false|null $discountPct = false, string $reason = ''): array
    {
        $quote = $this->database->getRow('SELECT * FROM `#__cbx_quote` WHERE `id` = :id', ['id' => $quoteId]);

        if ($quote === null) {
            throw new KenedoNotFoundException('There is no quote with ID ' . $quoteId . '.');
        }

        $blocker = $this->permissions->getChangeBlocker(new KenedoObject($quote));

        if ($blocker !== '') {
            throw new KenedoValidationException($blocker);
        }

        $quoteRow = new Row($quote);

        $lines = [];
        $rows = [];

        foreach ($this->database->getRows('SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id ORDER BY `ordering`, `id`', ['id' => $quoteId]) as $line) {
            $row = new Row($line);
            // A line as a record, the way apply() and the layers take it from everybody: every value text or NULL
            $lines[$row->int('id')] = new KenedoObject($line);
            $rows[$row->int('id')] = $row;
        }

        $changes = [];
        $issues = [];
        $label = KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');

        foreach ($unitNetByLineId as $lineId => $value) {
            $lineId = (int) $lineId;

            if (!isset($rows[$lineId])) {
                $issues[] = ['field' => $this->fieldName($lineId), 'label' => $label, 'message' => 'Line ' . $lineId . ' is not a line of quote ' . $quoteRow->string('quote_number') . '.'];
                continue;
            }

            $entered = $this->textOf($value);

            if (\trim($entered) === '') {
                $changes[$lineId] = null;
                continue;
            }

            $problem = $this->getPriceProblem($entered);

            if ($problem !== '') {
                $issues[] = ['field' => $this->fieldName($lineId), 'label' => $label, 'message' => $problem];
                continue;
            }

            $unit = \round((float) \str_replace(',', '.', \trim($entered)), 4);

            // The list price sent back is no price of the store's own - the line is at its list price.
            $changes[$lineId] = ($unit == \round($rows[$lineId]->float('unit_price_net'), 4)) ? null : $unit;
        }

        // false: the discount stays; null: none; else what was entered, as a number in text ('' is none as well)
        $discount = ($discountPct === false || $discountPct === null) ? $discountPct : \str_replace(',', '.', \trim((string) $discountPct));
        $discountLabel = KText::_('LINE_PRICES_DISCOUNT', 'Discount on the quote');

        if (\is_string($discount) && $discount !== '' && (!\is_numeric($discount) || (float) $discount < 0 || (float) $discount > 100)) {
            $issues[] = ['field' => 'discount_pct', 'label' => $discountLabel, 'message' => KText::_('LINE_PRICES_DISCOUNT_INVALID', 'The discount is a percentage between 0 and 100.')];
        }

        $oldPct = ($quoteRow->raw('discount_pct') === null) ? null : \round($quoteRow->float('discount_pct'), 2);
        $newPct = \is_string($discount) && $discount !== '' ? \round((float) $discount, 2) : null;

        // QUOTED PRICES HOLD until the quote expires (Martin: "the quoted prices are honored until then"):
        // once the buyer has them - a quote that is not waiting for prices - the store can still lower a
        // price or raise its discount, never the other way. Pricing it again is a copy (a new quote).
        if (\in_array($quoteRow->string('status'), LinePricePermissions::QUOTED_STATUSES, true)) {
            $noRaise = $this->permissions->getQuotedPricesHoldText();

            foreach ($changes as $lineId => $unit) {
                $newUnit = $unit ?? \round($rows[$lineId]->float('unit_price_net'), 4);

                if ($newUnit > \round($this->layers->getStoreUnitNet($lines[$lineId]), 4)) {
                    $issues[] = ['field' => $this->fieldName($lineId), 'label' => $label, 'message' => $noRaise];
                }
            }

            if ($discount !== false && ($newPct ?? 0.0) < ($oldPct ?? 0.0)) {
                $issues[] = ['field' => 'discount_pct', 'label' => $discountLabel, 'message' => $noRaise];
            }
        }

        if ($issues !== []) {
            throw new KenedoValidationException('', $issues);
        }

        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        $changed = [];
        $discountChanged = false;
        $before = ConfigboxApiRepresentation::get('quote', $quoteId);

        // Changes that the database takes back as a whole when anything in here fails
        $this->database->transaction(function () use ($changes, $lines, $byUserId, $now, $reason, $discount, $newPct, $oldPct, $quoteId, &$changed, &$discountChanged): void {
            foreach ($changes as $lineId => $unit) {
                if ($this->apply($lines[$lineId], $unit, $byUserId, $now, $reason)) {
                    $changed[] = $lineId;
                }
            }

            if ($discount !== false) {
                // No discount is kept as none, not as 0 %
                $storedPct = ($newPct === 0.0) ? null : $newPct;

                if ($storedPct !== $oldPct) {
                    $this->database->run('UPDATE `#__cbx_quote` SET `discount_pct` = :pct WHERE `id` = :id', ['pct' => $storedPct, 'id' => $quoteId]);
                    $discountChanged = true;
                }
            }

            if ($changed !== [] || $discountChanged) {
                $this->totals->refresh('quote', $quoteId);
                $this->changeTimes->touchQuotes($quoteId);
                if ($changed !== []) {
                    $this->changeTimes->touchQuoteLines($changed);
                }
            }
        });

        if ($changed !== [] || $discountChanged) {
            KLog::log('Quote ' . $quoteRow->string('quote_number') . ': store prices set by user ' . $byUserId . ' on line(s) ' . \implode(', ', $changed) . ($discountChanged ? ', discount changed' : '') . '.', 'debug');

            $diff = $this->resourceChanges->diff($before, ConfigboxApiRepresentation::get('quote', $quoteId));

            if ($diff) {
                $this->webhooks->emit(WebhookEvents::QUOTE_UPDATED, $quoteId, $diff);
            }

            Commerce2QuoteService::tellObservers('onConfigboxCommerceQuotePricesSaved', [$quoteId, $changed, $byUserId]);
        }

        return $this->getFigures($quoteId);
    }

    /**
     * Writes the store's own unit price onto one line, or takes it off - the line's totals, its tax, its
     * frozen tax-rate row and the approver layer. The quote's totals are the caller's (LinePriceTotals::refresh()).
     *
     * @param object $line A #__cbx_quote_line row
     * @param float|null $unit null: back to the list price
     * @param int $byUserId The account of the website; 0: a back-office user where those are users of their own
     *                      (AnsweringBackOfficeUser), else nobody
     * @return bool Whether the line changed
     */
    #[LegacyName('ConfigboxLinePrices::applyStorePrice')]
    public function apply(object $line, ?float $unit, int $byUserId, string $now, string $reason = ''): bool
    {
        $row = new Row(\get_object_vars($line));
        $lineId = $row->int('id');
        $quantity = \max(1, $row->int('quantity'));
        $hadOwn = ($row->raw('price_override_net') !== null && $row->raw('price_override_net') !== '');

        if ($unit === null) {
            if (!$hadOwn) {
                return false;
            }

            // Back to the list price: the frozen list layer (a line from before 3.8.205 without one: unit x qty).
            $net = ($row->raw('list_line_net') !== null) ? \round($row->float('list_line_net'), 4) : \round($row->float('unit_price_net') * $quantity, 4);
            $tax = ($row->raw('list_tax_amount') !== null) ? \round($row->float('list_tax_amount'), 4) : $this->layers->taxOf($line, $net);

            // updateObject() skips NULLs - written by hand so the approver price really goes.
            $this->database->run('UPDATE `#__cbx_quote_line` SET `price_override_net` = NULL, `override_reason` = NULL, `overridden_by_party_id` = NULL,
					`approver_line_net` = NULL, `approver_tax_amount` = NULL, `approver_line_gross` = NULL, `approver_price_by_user_id` = NULL, `approver_price_in_back_office` = NULL, `approver_price_at` = NULL,
					`line_total_net` = :net, `taxable_amount` = :net2, `tax_amount` = :tax
				WHERE `id` = :id', ['net' => $net, 'net2' => $net, 'tax' => $tax, 'id' => $lineId]);
        } else {
            $unit = \round($unit, 4);

            if ($hadOwn && \round($row->float('price_override_net'), 4) == $unit) {
                return false;
            }

            $net = \round($unit * $quantity, 4);
            $tax = $this->layers->taxOf($line, $net);
            $backOfficeUserId = $this->answering->getId($byUserId);

            $this->database->run('UPDATE `#__cbx_quote_line` SET `price_override_net` = :unit, `override_reason` = :reason,
					`approver_line_net` = :net, `approver_tax_amount` = :tax, `approver_line_gross` = :gross, `approver_price_by_user_id` = :by, `approver_price_in_back_office` = :inBackOffice, `approver_price_at` = :now,
					`line_total_net` = :net2, `taxable_amount` = :net3, `tax_amount` = :tax2
				WHERE `id` = :id', [
                'unit' => $unit,
                'reason' => (\trim($reason) !== '') ? \mb_substr(\trim($reason), 0, 255) : null,
                'net' => $net,
                'tax' => $tax,
                'gross' => \round($net + $tax, 4),
                'by' => ($backOfficeUserId ?: $byUserId) ?: null,
                'inBackOffice' => ($backOfficeUserId !== 0) ? 1 : 0,
                'now' => $now,
                'net2' => $net,
                'net3' => $net,
                'tax2' => $tax,
                'id' => $lineId,
            ]);
        }

        // The frozen tax-rate row of the line follows its line; a line that has no tax has none.
        $this->database->run(
            'UPDATE `#__cbx_quote_tax_rate` SET `taxable_amount` = :net, `tax_amount` = :tax WHERE `quote_id` = :quote AND `line_id` = :line',
            ['net' => $net, 'tax' => $tax, 'quote' => $row->int('quote_id'), 'line' => $lineId]
        );

        return true;
    }

    /**
     * A quote's figures after a change, for the page that changed it: per line the list and the store's
     * price, the totals per tax rate, the discount and what a partner earns. Staff only.
     *
     * A plain array, as the page's script and the API's answer read it: quoteId, currency, lines (line id =>
     * unitNet, listUnitNet, net, tax as decimal strings, own, belowList), listNet, discountPct (or null),
     * discount, net, taxes, tax, gross, earnings, belowList (BelowListPrices::getLines()).
     *
     * @return array<string, mixed>
     */
    #[LegacyName('ConfigboxLinePrices::figures')]
    public function getFigures(int $quoteId): array
    {
        // A quote that is not there has figures of nothing, as it always had
        $quoteRow = Row::of($this->database->getRow('SELECT * FROM `#__cbx_quote` WHERE `id` = :id', ['id' => $quoteId])) ?? new Row([]);

        $lines = [];

        foreach ($this->database->getRows('SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id ORDER BY `ordering`, `id`', ['id' => $quoteId]) as $values) {
            $row = new Row($values);
            $line = new KenedoObject($values);
            $store = $this->layers->getLayer($line, LinePriceLayers::STORE);
            $list = $this->layers->getLayer($line, LinePriceLayers::LIST);
            $hasOwn = ($row->raw('price_override_net') !== null);

            $lines[$row->int('id')] = [
                'unitNet' => $this->decimal($store['unitNet'] ?? 0.0),
                'listUnitNet' => $this->decimal($list['unitNet'] ?? 0.0),
                'net' => $this->decimal($store['net'] ?? 0.0),
                'tax' => $this->decimal($store['tax'] ?? 0.0),
                'own' => $hasOwn,
                'belowList' => ($hasOwn && \round($row->float('price_override_net'), 4) < \round($row->float('unit_price_net'), 4)),
            ];
        }

        return [
            'quoteId' => $quoteId,
            'currency' => $quoteRow->string('currency'),
            'lines' => $lines,
            'listNet' => $this->decimal($quoteRow->float('list_total_net')),
            'discountPct' => ($quoteRow->raw('discount_pct') !== null) ? $this->decimal($quoteRow->float('discount_pct')) : null,
            'discount' => $this->decimal($quoteRow->float('total_discount')),
            'net' => $this->decimal($quoteRow->float('total_net')),
            'taxes' => Commerce2QuoteService::getTaxesByRate('quote', $quoteId),
            'tax' => $this->decimal($quoteRow->float('total_tax')),
            'gross' => $this->decimal($quoteRow->float('total_gross')),
            'earnings' => Commerce2CommissionService::getEarnings('quote', $quoteId),
            // The store's own prices below the list price: allowed, and said (BelowListPrices::getWarning()).
            'belowList' => $this->belowList->getLines($quoteId),
        ];
    }

    /**
     * What was entered for a price, as text. What is no text and no number is given as a word that is no
     * price, so it is refused and never read as "take the price off".
     */
    protected function textOf(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (\is_scalar($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        return \is_array($value) ? 'Array' : 'Object';
    }

    /**
     * @return string A decimal string - money never travels as a JSON number (as Commerce2QuoteService::decimal())
     */
    protected function decimal(float $value, int $decimals = 2): string
    {
        return \number_format($value, $decimals, '.', '');
    }
}
