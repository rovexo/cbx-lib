<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use KenedoObject;
use KenedoPlatform;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Agents\Orders\StoreApprovals;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Sales\Approvals\Company\OrderApprovals;

/**
 * Which currency a quote or an order is made in, and until when it can still be changed.
 *
 * A DOCUMENT'S CURRENCY. Every Commerce 2 document references its currency by id (`currency_id`) and keeps the frozen
 * ISO code (`currency`) and the exchange rate it was made at (`currency_rate`: the currency's multiplicator against
 * the base currency at the time). Its amounts are IN that currency: base price x rate, frozen when the document is
 * made (DocumentCurrencyConversion). Changing a currency's rate, symbol or code later never rewrites or relabels a
 * document.
 *
 * FROZEN FROM THE REQUEST ON. A quote's currency can be changed only while it is a draft - status `draft` ("not sent
 * yet"), nobody asked to approve it, not turned into an order. A request waiting for prices, a quote sent with
 * prices, accepted, declined, expired or converted, and every order keep their currency. Where a change is allowed
 * the lines are recalculated at the new rate from their base prices, never relabelled
 * (DocumentCurrencyConversion::changeQuoteCurrency()).
 *
 * @see docs/technical/com_configbox_document_currency.md
 */
class DocumentCurrencyRules
{
    public function __construct(
        protected EnabledCurrencies $enabled,
        protected CurrencyPreferences $preferences,
        protected CurrencyRepository $currencies,
        protected CurrencyContext $context,
        protected Runtime $runtime,
        protected Database $database,
    ) {
    }

    /**
     * The currency a new document is made in:
     *   1. the one asked for (an enabled currency), else
     *   2. for a document raised for somebody else (a sales partner's quote for its customer): that customer's
     *      preferred currency, else
     *   3. the currency the storefront shows right now - which follows the signed-in account's preferred currency
     *      (and its switcher choice where the store allows switching), else
     *   4. the author's preferred currency (a request without a storefront session: API, agents), else
     *   5. the base currency.
     *
     * @param int $authorPartyId #__cbx_party id of who raises the document
     * @param int $customerPartyId #__cbx_party id of whom it is for
     * @param int|string|null $requested An id or ISO code; null (or '', or 0) to decide
     * @return Currency|null Null only in a store without a base currency
     * @throws KenedoValidationException When a requested currency is not an enabled one
     */
    #[LegacyName('ConfigboxDocumentCurrency::forNewDocument')]
    public function forNewDocument(int $authorPartyId, int $customerPartyId, int|string|null $requested = null): ?Currency
    {
        if ($requested !== null && $requested !== '' && $requested !== 0) {
            return $this->enabled->need($requested);
        }

        if ($customerPartyId !== 0 && $customerPartyId !== $authorPartyId) {
            $preferred = $this->preferences->forParty($customerPartyId);

            if ($preferred !== null) {
                return $preferred;
            }
        }

        if ($this->context->hasStorefrontChoice()) {
            $shown = $this->shownIfEnabled();

            if ($shown !== null) {
                return $shown;
            }
        }

        $preferred = $this->preferences->forParty($authorPartyId);

        if ($preferred !== null) {
            return $preferred;
        }

        // Nobody is signed in (or this is the console): no storefront to follow
        if (!$this->hasStorefront()) {
            $base = $this->currencies->getBase();

            return (($base !== null) ? $this->enabled->find($base->id) : null) ?? $base;
        }

        return $this->shownIfEnabled() ?? $this->currencies->getBase();
    }

    /**
     * Why a quote's currency cannot be changed any more - '' while it can (see the class comment).
     *
     * @param object|null $quote The #__cbx_quote row, or a quote model's record (it has no approval columns: they
     *                           are read here); null for no quote
     */
    #[LegacyName('ConfigboxDocumentCurrency::getQuoteFrozenReason')]
    public function quoteFrozenReason(?object $quote): string
    {
        if ($quote === null) {
            return '';
        }

        $row = new Row(get_object_vars($quote));

        if (!property_exists($quote, 'approval_status') && $row->int('id') !== 0) {
            $row = Row::of($this->database->getRow('SELECT * FROM `#__cbx_quote` WHERE `id` = :id', ['id' => $row->int('id')])) ?? $row;
        }

        $open = $row->string('status') === 'draft'
            && empty($row->raw('converted_order_id'))
            && $row->string('approval_status') !== OrderApprovals::PENDING
            && $row->string('store_approval_status') !== StoreApprovals::PENDING;

        if ($open) {
            return '';
        }

        return KText::_('CURRENCY_FROZEN_QUOTE', 'The currency is fixed: this quote has been sent or requested. Only a draft can change its currency.');
    }

    /**
     * @return string Why an order's currency cannot be changed - always
     */
    #[LegacyName('ConfigboxDocumentCurrency::getOrderFrozenReason')]
    public function orderFrozenReason(): string
    {
        return KText::_('CURRENCY_FROZEN_ORDER', 'The currency of an order is fixed when it is placed.');
    }

    /**
     * The currency guard of a document's store() (back-office form, REST): a change of `currency_id` or of the ISO
     * `currency` is refused on a frozen document (KenedoValidationException, a 422 over the API) and otherwise taken
     * out of the plain write - the stored currency, code and rate are what the row keeps, and the caller
     * recalculates the quote with DocumentCurrencyConversion::changeQuoteCurrency() after storing the rest.
     *
     * @param string $docType quote | order
     * @param object $data The record about to be stored (changed in place)
     * @return int|null The currency to change a quote to, null for no change
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxDocumentCurrency::guardStore')]
    public function guardStore(string $docType, object $data): ?int
    {
        $given = new Row(get_object_vars($data));
        $id = $given->int('id');

        if ($id === 0) {
            return null;
        }

        $document = $this->database->getRow('SELECT * FROM `' . DocumentTables::of($docType)->document . '` WHERE `id` = :id', ['id' => $id]);
        $stored = Row::of($document);

        if ($document === null || $stored === null) {
            return null;
        }

        $requested = null;

        if ($given->raw('currency_id') !== null && $given->raw('currency_id') !== '' && $given->int('currency_id') !== $stored->int('currency_id')) {
            $requested = $given->int('currency_id');
        } elseif ($given->raw('currency') !== null && $given->raw('currency') !== '' && strcasecmp($given->string('currency'), $stored->string('currency')) !== 0) {
            $requested = strtoupper(trim($given->string('currency')));
        }

        // As the document has them: the id a whole number (or NULL), the code and the rate as the database prints them
        $this->put($data, 'currency_id', $stored->intOrNull('currency_id'));
        $this->put($data, 'currency', $stored->raw('currency'));
        $this->put($data, 'currency_rate', $stored->raw('currency_rate'));

        if ($requested === null) {
            return null;
        }

        $reason = ($docType === 'quote') ? $this->quoteFrozenReason(new KenedoObject($document)) : $this->orderFrozenReason();

        if ($reason !== '') {
            throw new KenedoValidationException($reason);
        }

        return $this->enabled->need($requested)->id;
    }

    /**
     * Whether somebody is signed in to a storefront, whose currency a new document then follows. Never on the console.
     */
    protected function hasStorefront(): bool
    {
        return KenedoPlatform::p()->isLoggedIn() && !$this->runtime->isConsole();
    }

    /**
     * @return Currency|null The currency the storefront shows in this request, where it is an enabled one
     */
    protected function shownIfEnabled(): ?Currency
    {
        $shown = $this->context->get();

        return ($shown !== null) ? $this->enabled->find($shown->id) : null;
    }

    /**
     * Sets a field of a record that is about to be stored. Such a record is a plain object without declared fields.
     */
    protected function put(object $record, string $field, mixed $value): void
    {
        $record->{$field} = $value;
    }
}
