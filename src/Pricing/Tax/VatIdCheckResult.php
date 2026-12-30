<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The answer for one VAT ID: what a service (VIES) said about it, or why none was asked. VatIdChecks makes it,
 * VatIdCheckLog keeps it as the proof (#__cbx_vat_id_check).
 *
 * STATUSES (#__cbx_vat_id_check.status, cbx_address.tax_id_validation_status, the documents' vat_id_check_status):
 *   valid        VIES confirmed the ID
 *   invalid      VIES says the ID is not valid (for cross-border trade)
 *   unavailable  no answer: VIES or the member state's service is down or busy (MS_UNAVAILABLE, MS_MAX_CONCURRENT_REQ
 *                ...), or could not be reached. Never "valid": VAT is charged unless the store chose to accept and
 *                flag (setting vat_id_unverified_policy), the document is marked "VAT ID not verified" and the
 *                scheduled job (vatids:recheck) asks again.
 *   bad_input    the ID cannot be right: wrong shape for its country (checked here, no request), or VIES refused it
 *   unsupported  no service checks IDs of this prefix (a Swiss or UK one): nothing to say
 *   unchecked    nothing was asked yet
 *
 * The plain record it was made from is what the code from before the namespaces works with, what a store's observer
 * of onConfigboxBeforeVatIdCheck may answer with and what the observer of onConfigboxAfterVatIdCheck gets and may
 * change. It is kept here as `$record` so that nothing about those changes.
 */
class VatIdCheckResult
{
    public const VALID = 'valid';
    public const INVALID = 'invalid';
    public const UNAVAILABLE = 'unavailable';
    public const BAD_INPUT = 'bad_input';
    public const UNSUPPORTED = 'unsupported';
    public const UNCHECKED = 'unchecked';

    /**
     * @param int $id #__cbx_vat_id_check id, 0 when it was not stored (unsupported, bad shape)
     * @param string $vatId The ID, normalised
     * @param string $countryCode Its prefix (EL, XI ...)
     * @param string $number The ID without its prefix
     * @param string $provider The provider's key ('' when none checks the prefix)
     * @param string $status One of the constants
     * @param string $errorCode The service's code for a failed check
     * @param string $requestIdentifier VIES's consultation number ('' when the check did not name the store's VAT ID)
     * @param string $requesterVatId The store's VAT ID the check named
     * @param string $traderName What VIES has on record ('' when the member state discloses nothing)
     * @param string $traderAddress As the name
     * @param string $checkedAt UTC, Y-m-d H:i:s
     * @param string $context What asked (address, customer, order, quote, price, recheck, admin)
     * @param bool $fromCache True when this is a stored answer used again
     * @param \stdClass $record The record this was made from
     */
    public function __construct(
        public readonly int $id,
        public readonly string $vatId,
        public readonly string $countryCode,
        public readonly string $number,
        public readonly string $provider,
        public readonly string $status,
        public readonly string $errorCode,
        public readonly string $requestIdentifier,
        public readonly string $requesterVatId,
        public readonly string $traderName,
        public readonly string $traderAddress,
        public readonly string $checkedAt,
        public readonly string $context,
        public readonly bool $fromCache,
        public readonly \stdClass $record
    ) {
    }

    /**
     * An answer that says nothing yet.
     *
     * @param string $vatId The ID, normalised
     * @param string $countryCode Its prefix, '' when it starts with none
     * @param string $number The rest
     * @param string $checkedAt UTC, Y-m-d H:i:s
     */
    public static function unchecked(string $vatId, string $countryCode, string $number, string $checkedAt): self
    {
        $record = new \stdClass();
        $record->id = 0;
        $record->vatId = $vatId;
        $record->countryCode = $countryCode;
        $record->number = $number;
        $record->provider = '';
        $record->status = self::UNCHECKED;
        $record->errorCode = '';
        $record->requestIdentifier = '';
        $record->requesterVatId = '';
        $record->traderName = '';
        $record->traderAddress = '';
        $record->checkedAt = $checkedAt;
        $record->context = '';
        $record->fromCache = false;

        return self::fromRecord($record);
    }

    /**
     * @param object $record {id, vatId, countryCode, number, provider, status, errorCode, requestIdentifier,
     *                       requesterVatId, traderName, traderAddress, checkedAt, context, fromCache}. A field that
     *                       is missing reads as none.
     */
    public static function fromRecord(object $record): self
    {
        $record = ($record instanceof \stdClass) ? $record : (object) get_object_vars($record);
        $row = new Row(get_object_vars($record));

        return new self(
            $row->int('id'),
            $row->string('vatId'),
            $row->string('countryCode'),
            $row->string('number'),
            $row->string('provider'),
            $row->string('status'),
            $row->string('errorCode'),
            $row->string('requestIdentifier'),
            $row->string('requesterVatId'),
            $row->string('traderName'),
            $row->string('traderAddress'),
            $row->string('checkedAt'),
            $row->string('context'),
            $row->bool('fromCache'),
            $record
        );
    }

    /**
     * The same answer with some fields of its record changed. This one stays as it is.
     *
     * @param array<string, mixed> $changes Field of the record => its value
     */
    public function with(array $changes): self
    {
        return self::fromRecord((object) array_replace(get_object_vars($this->record), $changes));
    }
}
