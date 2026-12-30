<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use Commerce2QuoteService;
use KenedoDatabase;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * A quote as the people who price it see it: its row, and everything the pricing page shows of it - the
 * store's view, internal note included (QuoteInternalNotes).
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 */
class QuotePricingDetails
{
    public function __construct(protected PricerNames $names, protected Partners $partners, protected Database $database)
    {
    }

    /**
     * @return object|null The #__cbx_quote row
     */
    #[LegacyName('ConfigboxQuotePricing::getQuoteRow')]
    public function getQuoteRow(int $quoteId): ?object
    {
        // With the database class from before the interfaces: the whole row goes out as it is read, whole numbers
        // as numbers
        $db = $this->getLegacyDatabase();
        $db->setPreparedQuery('SELECT * FROM `#__cbx_quote` WHERE `id` = :id', ['id' => $quoteId]);
        $row = $db->loadObject();

        return \is_object($row) ? $row : null;
    }

    /**
     * The database class from before the interfaces, for the rows that go out whole as they are read (the quote,
     * its customer): the database interface gives every value as text, and what these tables hold is not this
     * class's to say.
     *
     * @return KenedoDatabase
     */
    protected function getLegacyDatabase()
    {
        return KenedoPlatform::getDb();
    }

    /**
     * Everything the pricing page shows of a quote - the store's view of it, internal note included.
     *
     * Dates, the projection and the rows are given as they were read: this is what the templates of the pricing
     * page, the approvals page and the back-office quote print.
     *
     * @return array{
     *     quote: object,
     *     projection: mixed,
     *     customer: mixed,
     *     customerName: string,
     *     partner: mixed,
     *     managerName: string,
     *     lines: list<array{id: int, title: string, code: string, quantity: int, calculatedUnitNet: float, unitNet: float, own: bool, belowList: bool, ownBy: string, ownAt: string, partnerUnitNet: float|null, totalNet: float, taxAmount: float, taxRate: float, overrideReason: string, selections: list<array{question: string, answer: string}>}>,
     *     revisions: mixed,
     *     declinedBy: string,
     *     requestedAt: mixed,
     *     releasedAt: mixed,
     *     releasedBy: string,
     *     internalNote: string,
     *     internalNoteBy: string,
     *     internalNoteAt: mixed
     * }|null null for a quote that is not there. quote: the row; projection: projectQuote(), not the buyer's
     *     view; customer: the party row; partner: the company row with manager_*; lines: unitNet is what the store
     *     charges, calculatedUnitNet the list price, own / belowList / ownBy / ownAt the store's own price
     */
    #[LegacyName('ConfigboxQuotePricing::getDetail')]
    public function getDetail(int $quoteId): ?array
    {
        $quote = $this->getQuoteRow($quoteId);

        if ($quote === null) {
            return null;
        }

        $quoteRow = new Row(\get_object_vars($quote));
        // The customer goes out whole as well: see getQuoteRow()
        $db = $this->getLegacyDatabase();
        $db->setPreparedQuery('SELECT * FROM `#__cbx_party` WHERE `id` = :id', ['id' => $quoteRow->int('customer_party_id')]);
        $customer = $db->loadObject();

        $partner = $quoteRow->int('sales_partner_id') ? $this->partners->get($quoteRow->int('sales_partner_id')) : null;

        $lineRows = Row::listOf($this->database->getRows('SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id ORDER BY `ordering`, `id`', ['id' => $quoteRow->int('id')]));

        $lines = [];

        foreach ($lineRows as $row) {
            $snapshot = \json_decode($row->string('product_snapshot'), true);
            $title = \is_array($snapshot) ? $this->text($snapshot['title'] ?? $snapshot['name'] ?? '') : '';

            $configs = $this->database->getRows('SELECT `question_snapshot`, `output_value`, `value` FROM `#__cbx_quote_line_config` WHERE `line_id` = :id AND `show_in_overviews` = 1 ORDER BY `ordering`, `id`', ['id' => $row->int('id')]);
            $selections = [];

            foreach (Row::listOf($configs) as $config) {
                $question = \json_decode($config->string('question_snapshot'), true);
                $selections[] = [
                    'question' => \is_array($question) ? $this->text($question['question_title'] ?? $question['title'] ?? '') : '',
                    'answer' => ($config->string('output_value') !== '') ? $config->string('output_value') : $config->string('value'),
                ];
            }

            $own = ($row->raw('price_override_net') !== null);

            $lines[] = [
                'id' => $row->int('id'),
                'title' => ($title !== '') ? $title : '#' . $row->int('product_id'),
                'code' => $row->string('configuration_code'),
                'quantity' => $row->int('quantity'),
                // A delivery line takes no part in the quote's own percentage (ConfigboxDocumentDiscount::amountFor)
                'delivery' => ($row->string('line_kind') === 'delivery'),
                'calculatedUnitNet' => $row->float('unit_price_net'),
                'unitNet' => $own ? $row->float('price_override_net') : $row->float('unit_price_net'),
                // The store's own price (StoreLinePrices): set, and below the list price.
                'own' => $own,
                'belowList' => ($own && \round($row->float('price_override_net'), 4) < \round($row->float('unit_price_net'), 4)),
                'ownBy' => $this->names->getLinePricerNameOf($row),
                'ownAt' => !empty($row->raw('approver_price_at')) ? $row->string('approver_price_at') : '',
                'partnerUnitNet' => ($row->raw('partner_unit_price_net') !== null) ? $row->float('partner_unit_price_net') : null,
                'totalNet' => $row->float('line_total_net'),
                'taxAmount' => $row->float('tax_amount'),
                'taxRate' => $row->float('tax_rate'),
                'overrideReason' => $row->string('override_reason'),
                'selections' => $selections,
            ];
        }

        $customerRow = \is_object($customer) ? new Row(\get_object_vars($customer)) : null;
        $partnerRow = \is_object($partner) ? new Row(\get_object_vars($partner)) : null;

        return [
            'quote' => $quote,
            'projection' => Commerce2QuoteService::projectQuote($quoteRow->int('id'), false),
            'customer' => $customer,
            'customerName' => ($customerRow !== null) ? $customerRow->string('display_name') : '',
            'partner' => $partner,
            'managerName' => ($partnerRow !== null) ? $partnerRow->string('manager_name') : '',
            'lines' => $lines,
            'revisions' => Commerce2QuoteService::getRevisions($quoteRow->int('id')),
            'declinedBy' => $this->names->getDeclinerName($quote),
            'requestedAt' => !empty($quoteRow->raw('requested_at')) ? $quoteRow->raw('requested_at') : (($quoteRow->raw('pricing_mode') === 'on_request') ? $quoteRow->raw('created_at') : null),
            'releasedAt' => $quoteRow->raw('released_at'),
            'releasedBy' => $this->names->getReleaserName($quote),
            'internalNote' => $quoteRow->string('internal_note'),
            'internalNoteBy' => $this->names->getNoteWriterName($quote),
            'internalNoteAt' => $quoteRow->raw('internal_note_updated_at'),
        ];
    }

    /**
     * @return string A value of a snapshot as text; '' for what is no plain value
     */
    protected function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
