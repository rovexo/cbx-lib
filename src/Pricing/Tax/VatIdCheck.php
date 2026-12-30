<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * A VAT ID check as the tax treatment, the documents and the screens read it: what the answer was, and what it
 * means for an intra-Community exemption (VatIdChecks::describe()).
 *
 * The plain record it was made from is what a treatment carries as vatIdCheck, what the templates read and what the
 * observer of onConfigboxVatIdDocumentRechecked gets. It is kept here as `$record` so that nothing about those
 * changes.
 */
class VatIdCheck
{
    /**
     * @param string $vatId The ID, normalised ('' when there was no answer to describe)
     * @param string $status One of VatIdCheckResult's statuses
     * @param string $ref VIES's consultation number, '' for none
     * @param string $checkedAt UTC, Y-m-d H:i:s - '' when the answer was not stored
     * @param string $name What VIES has on record for the ID ('' when the member state discloses nothing)
     * @param string $address As the name
     * @param int $checkId #__cbx_vat_id_check id, 0 when the answer was not stored
     * @param string $provider The key of the provider that answered
     * @param bool $accepted Whether the exemption may be granted: valid, or no answer with the policy "accept and
     *                       flag"
     * @param bool $notVerified Nobody could tell: VIES did not answer (or was not asked). An ID VIES rejects is
     *                          known to be wrong - not "not verified" - and pays VAT without a flag or a re-check
     * @param \stdClass $record The record this was made from
     */
    public function __construct(
        public readonly string $vatId,
        public readonly string $status,
        public readonly string $ref,
        public readonly string $checkedAt,
        public readonly string $name,
        public readonly string $address,
        public readonly int $checkId,
        public readonly string $provider,
        public readonly bool $accepted,
        public readonly bool $notVerified,
        public readonly \stdClass $record
    ) {
    }

    /**
     * @param object $record {vatId, status, ref, checkedAt, name, address, checkId, provider, accepted, notVerified}.
     *                       A field that is missing reads as none.
     */
    public static function fromRecord(object $record): self
    {
        $record = ($record instanceof \stdClass) ? $record : (object) get_object_vars($record);
        $row = new Row(get_object_vars($record));

        return new self(
            $row->string('vatId'),
            $row->string('status'),
            $row->string('ref'),
            $row->string('checkedAt'),
            $row->string('name'),
            $row->string('address'),
            $row->int('checkId'),
            $row->string('provider'),
            $row->bool('accepted'),
            $row->bool('notVerified'),
            $record
        );
    }

    /**
     * The same check with some fields of its record changed - what a document recorded in place of what the stored
     * answer says. This one stays as it is.
     *
     * @param array<string, mixed> $changes Field of the record => its value
     */
    public function with(array $changes): self
    {
        return self::fromRecord((object) array_replace(get_object_vars($this->record), $changes));
    }
}
