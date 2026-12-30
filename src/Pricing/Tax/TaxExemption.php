<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * A customer's or a customer group's tax exemption, as the tax treatment and the documents read it.
 *
 * The plain record it was made from is what the code from before the namespaces works with, what a store's observer
 * of onConfigboxFindTaxExemption gets and may replace by its own, and what a document's treatment carries. It is kept
 * here as `$record` so that nothing about those changes.
 */
class TaxExemption
{
    /**
     * @param string $type The key of TaxExemptions::getTypeChoices()
     * @param string $region The state or province that issued the certificate
     * @param string|null $validFrom Y-m-d, null for no start
     * @param string|null $expiresOn Y-m-d, null for no end
     * @param string $scopeTaxes TaxExemptions::SCOPE_ALL or SCOPE_SECONDARY
     * @param string $note The line documents print
     * @param object $record The record this was made from
     */
    public function __construct(
        public readonly int $id,
        public readonly string $certificateNumber,
        public readonly string $type,
        public readonly string $typeLabel,
        public readonly string $reason,
        public readonly string $region,
        public readonly ?string $validFrom,
        public readonly ?string $expiresOn,
        public readonly string $scopeTaxes,
        public readonly string $note,
        public readonly object $record
    ) {
    }

    /**
     * @param object $record {id, certificateNumber, type, typeLabel, reason, region, validFrom, expiresOn, scopeTaxes,
     *                       note}
     */
    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self(
            $row->int('id'),
            $row->string('certificateNumber'),
            $row->string('type'),
            $row->string('typeLabel'),
            $row->string('reason'),
            $row->string('region'),
            $row->stringOrNull('validFrom'),
            $row->stringOrNull('expiresOn'),
            $row->string('scopeTaxes'),
            $row->string('note'),
            $record
        );
    }
}
