<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * How a sale is taxed, and why: the answer TaxTreatments and DocumentTaxTreatments give.
 *
 * The plain record it was made from is what the code from before the namespaces works with (prices, the cart,
 * Commerce2FreezeService, the documents), what a store's observer of onConfigboxDecideTaxTreatment gets and may
 * change, and what callers add fields of their own to (deliveryCountryId ...). It is kept here as `$record` so that
 * nothing about those changes.
 */
class TaxTreatment
{
    /** Delivered in the seller's own country: VAT */
    public const DOMESTIC = 'domestic';
    /** To a business in another member state: VAT-free intra-Community supply */
    public const INTRA_EU_EXEMPT = 'intra_eu_exempt';
    /** Delivered outside the EU: VAT-free export */
    public const EXPORT_EXEMPT = 'export_exempt';
    /** VAT is charged (a consumer in another member state; a store outside the EU by its countries' flags) */
    public const STANDARD = 'standard';
    /** Store outside the EU (or a classic order from before 3.8.180): VAT-free by the countries' flags. */
    public const EXEMPT = 'exempt';
    /** The customer (or their group) holds a tax exemption for all taxes (TaxExemptions) - since 3.8.407. */
    public const CUSTOMER_EXEMPT = 'customer_exempt';

    /**
     * @param string $kind One of the constants; '' for a Commerce document frozen before 3.8.180 (nothing recorded)
     * @param bool $exempt True for the kinds without tax
     * @param string $label The kind in words, for the back office
     * @param string $noteKey The KText key of the exemption note, '' where none is due
     * @param string $note The exemption note documents print, '' where none is due
     * @param string $buyerVatId The customer's VAT ID, normalized ('' if none)
     * @param string $sellerVatId The store's VAT ID (Store Information)
     * @param string $deliveryCountryCode ISO alpha-2 (XI for Northern Ireland), '' if unknown
     * @param string $storeCountryCode ISO alpha-2 (XI for Northern Ireland), '' if unknown
     * @param bool $euRules Whether the EU rules applied (false: store outside the EU, or an older order)
     * @param object|null $vatIdCheck The VIES check of the VAT ID (the record of a VatIdCheck) where the
     *                                decision needed one, or the one a document was made with
     * @param TaxExemption|null $exemption The customer's tax exemption, where one applies
     * @param list<string> $exemptTaxes The taxes the exemption spares the customer when not all:
     *                                  TaxComponents::SECONDARY
     * @param string $taxationCountryCode Whose rate is paid: the seller's country, the delivery country - '' where
     *                                    no tax is due
     * @param bool $oss Taxed at another member state's rate under the One-Stop Shop (declared in the OSS return)
     * @param object $record The record this was made from
     */
    public function __construct(
        public readonly string $kind,
        public readonly bool $exempt,
        public readonly string $label,
        public readonly string $noteKey,
        public readonly string $note,
        public readonly string $buyerVatId,
        public readonly string $sellerVatId,
        public readonly string $deliveryCountryCode,
        public readonly string $storeCountryCode,
        public readonly bool $euRules,
        public readonly ?object $vatIdCheck,
        public readonly ?TaxExemption $exemption,
        public readonly array $exemptTaxes,
        public readonly string $taxationCountryCode,
        public readonly bool $oss,
        public readonly object $record
    ) {
    }

    /**
     * @param object $record {kind, exempt, label, noteKey, note, buyerVatId, sellerVatId, deliveryCountryCode,
     *                       storeCountryCode, euRules, vatIdCheck, exemption (the record of a TaxExemption),
     *                       exemptTaxes, taxationCountryCode, oss}. A field that is missing reads as none.
     */
    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));
        $vatIdCheck = $row->raw('vatIdCheck');
        $exemption = $row->raw('exemption');
        $exemptTaxes = $row->raw('exemptTaxes');

        return new self(
            $row->string('kind'),
            $row->bool('exempt'),
            $row->string('label'),
            $row->string('noteKey'),
            $row->string('note'),
            $row->string('buyerVatId'),
            $row->string('sellerVatId'),
            $row->string('deliveryCountryCode'),
            $row->string('storeCountryCode'),
            $row->bool('euRules'),
            is_object($vatIdCheck) ? $vatIdCheck : null,
            is_object($exemption) ? TaxExemption::fromRecord($exemption) : null,
            is_array($exemptTaxes) ? array_values(array_filter($exemptTaxes, 'is_string')) : [],
            $row->string('taxationCountryCode'),
            $row->bool('oss'),
            $record
        );
    }

    /**
     * The same treatment with some fields of its record changed - what a document recorded in place of what would
     * be decided today. This one stays as it is.
     *
     * @param array<string, mixed> $changes Field of the record => its value
     */
    public function with(array $changes): self
    {
        return self::fromRecord((object) array_replace(get_object_vars($this->record), $changes));
    }
}
