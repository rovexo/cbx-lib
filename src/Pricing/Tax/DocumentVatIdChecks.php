<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Exception;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * What a document keeps of the VAT ID check its tax treatment was decided with: a classic order, a Commerce quote
 * or a Commerce order carries vat_id_check_id, vat_id_check_status, vat_id_check_ref, vat_id_checked_at and
 * vat_id_not_verified - the proof that goes with the document, printed on it.
 *
 * Document types: quote (#__cbx_quote), order (#__cbx_order), classic (#__cbx_classic_order_records).
 */
class DocumentVatIdChecks
{
    /** @var array<string, array{0: string, 1: string}> Document type => its table and the column of the day it was made */
    protected const SOURCES = [
        'quote' => ['#__cbx_quote', 'created_at'],
        'order' => ['#__cbx_order', 'created_at'],
        'classic' => ['#__cbx_classic_order_records', 'created_on'],
    ];

    public function __construct(
        protected VatIdChecks $checks,
        protected VatIdCheckLog $log,
        protected VatIdCheckTexts $texts,
        protected SchemaReader $schema,
        protected Database $database,
    ) {
    }

    /**
     * The check a frozen document was made with, as VatIdChecks::describe() gives it; null when it has none
     * recorded.
     *
     * @param string $docType quote | order (Commerce) | classic (#__cbx_classic_order_records)
     */
    #[LegacyName('ConfigboxVatIdValidation::getDocumentCheck')]
    public function get(string $docType, int $docId): ?VatIdCheck
    {
        $table = $this->getTable($docType);

        if ($table === '' || $docId === 0) {
            return null;
        }

        try {
            $row = Row::of($this->database->getRow(
                'SELECT `vat_id_check_id`, `vat_id_check_status`, `vat_id_check_ref`, `vat_id_checked_at`, `vat_id_not_verified` FROM `' . $table . '` WHERE `id` = :id',
                ['id' => $docId]
            ));
        } catch (Exception $e) {
            // Before the update that adds the columns
            return null;
        }

        if ($row === null || $row->raw('vat_id_check_status') === null) {
            return null;
        }

        $result = ($row->int('vat_id_check_id') !== 0) ? $this->log->get($row->int('vat_id_check_id')) : null;
        $status = $row->string('vat_id_check_status');

        // What the document recorded counts, whatever the stored answer says
        return $this->checks->describe($result)->with([
            'status' => $status,
            'ref' => $row->string('vat_id_check_ref'),
            'checkedAt' => $row->string('vat_id_checked_at'),
            'notVerified' => ($row->int('vat_id_not_verified') === 1),
            'accepted' => ($status === VatIdCheckResult::VALID),
        ]);
    }

    /**
     * The columns a document keeps of the check its treatment was decided with (its vatIdCheck) - all NULL / 0 when
     * the treatment needed none.
     *
     * @return array{vat_id_check_id: int|null, vat_id_check_status: string|null, vat_id_check_ref: string|null,
     *               vat_id_checked_at: string|null, vat_id_not_verified: int} column => value
     */
    #[LegacyName('ConfigboxVatIdValidation::getDocumentColumns')]
    public function getColumns(TaxTreatment $treatment): array
    {
        // Read as the record has it: an observer's check may leave fields out
        $check = Row::of($treatment->vatIdCheck);

        return [
            'vat_id_check_id' => ($check !== null && $check->raw('checkId')) ? $check->int('checkId') : null,
            'vat_id_check_status' => $check?->string('status'),
            'vat_id_check_ref' => ($check !== null && $check->raw('ref') !== '') ? $check->string('ref') : null,
            'vat_id_checked_at' => ($check !== null && $check->raw('checkedAt') !== '') ? $check->string('checkedAt') : null,
            'vat_id_not_verified' => ($check !== null && $check->raw('notVerified')) ? 1 : 0,
        ];
    }

    /**
     * Records on a document the check its treatment was decided with.
     *
     * @param string $docType quote | order | classic
     */
    #[LegacyName('ConfigboxVatIdValidation::recordOnDocument')]
    public function record(string $docType, int $docId, TaxTreatment $treatment): void
    {
        $table = $this->getTable($docType);

        if ($table === '' || $docId === 0 || !$this->schema->hasColumn($table, 'vat_id_check_status')) {
            return;
        }

        $columns = $this->getColumns($treatment);
        $sets = [];

        foreach (array_keys($columns) as $column) {
            $sets[] = '`' . $column . '` = :' . $column;
        }

        $this->database->run('UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE `id` = :id', $columns + ['id' => $docId]);
    }

    /**
     * Records on a document the answer of a later check of its VAT ID. Whether it was verified when it was made
     * (vat_id_not_verified) stays: the document was made without the confirmation.
     *
     * @param string $docType quote | order | classic
     */
    public function recordRecheck(string $docType, int $docId, VatIdCheck $check): void
    {
        $this->database->run(
            'UPDATE `' . $this->getTable($docType) . '` SET `vat_id_check_id` = :checkId, `vat_id_check_status` = :status,'
            . ' `vat_id_check_ref` = :ref, `vat_id_checked_at` = :checkedAt WHERE `id` = :id',
            [
                'checkId' => $check->checkId ?: null,
                'status' => $check->status,
                'ref' => ($check->ref !== '') ? $check->ref : null,
                'checkedAt' => ($check->checkedAt !== '') ? $check->checkedAt : null,
                'id' => $docId,
            ]
        );
    }

    /**
     * Documents whose VAT ID check got no answer, made since $since.
     *
     * @param string $since UTC, Y-m-d H:i:s
     * @return list<array{type: string, id: int}>
     */
    #[LegacyName('ConfigboxVatIdValidation::getPendingDocuments')]
    public function getPending(string $since): array
    {
        $found = [];

        foreach (self::SOURCES as $type => $source) {
            if (!$this->schema->hasColumn($source[0], 'vat_id_check_status')) {
                continue;
            }

            $ids = $this->database->getColumn(
                'SELECT `id` FROM `' . $source[0] . '` WHERE `vat_id_check_status` = :status AND `' . $source[1] . '` >= :since ORDER BY `id`',
                ['status' => VatIdCheckResult::UNAVAILABLE, 'since' => $since]
            );

            foreach ($ids as $id) {
                $found[] = ['type' => $type, 'id' => (int) $id];
            }
        }

        return $found;
    }

    /**
     * How many quotes and orders of the last 30 days were made with a VAT ID that could not be verified - the
     * dashboard's notice.
     *
     * @return array{quote: int, order: int, classic: int}
     */
    #[LegacyName('ConfigboxVatIdValidation::countUnverifiedDocuments')]
    public function countUnverified(): array
    {
        $since = gmdate('Y-m-d H:i:s', $this->now() - 30 * 86400);
        $counts = ['quote' => 0, 'order' => 0, 'classic' => 0];

        foreach (self::SOURCES as $type => $source) {
            if (!$this->schema->hasColumn($source[0], 'vat_id_not_verified')) {
                continue;
            }

            $counts[$type] = (int) $this->database->getValue(
                'SELECT COUNT(*) FROM `' . $source[0] . '` WHERE `vat_id_not_verified` = 1 AND `vat_id_check_status` <> :valid AND `' . $source[1] . '` >= :since',
                ['valid' => VatIdCheckResult::VALID, 'since' => $since]
            );
        }

        return $counts;
    }

    /**
     * The properties of a Commerce quote or order that keep its VAT ID check - invisible, written when the document is
     * frozen and by a re-check, never by the form. For ConfigboxModelQuote and ConfigboxModelSalesOrder.
     *
     * @param string $docWord quote | order - for the API descriptions
     * @param int $position The first form position (five are used, one apart)
     * @return array<string, array<string, mixed>> property definitions keyed by name
     */
    #[LegacyName('ConfigboxVatIdValidation::getDocumentPropertyDefinitions')]
    public function getPropertyDefinitions(string $docWord, int $position): array
    {
        $statuses = '`valid` (VIES confirmed the VAT ID), `invalid`, `unavailable` (VIES did not answer - VAT charged unless the store accepts and flags; checked again by the scheduled job), `bad_input` (not shaped as a VAT ID of its country), `unsupported` (no service checks IDs of that country), `unchecked`';

        return [
            'vat_id_check_status' => [
                'name' => 'vat_id_check_status', 'nullable' => true, 'dataType' => 'varchar(16)',
                'label' => KText::_('VAT_ID_CHECK_LABEL_STATUS', 'VAT ID check'),
                'type' => 'dropdown', 'choices' => $this->texts->getStatusLabels(),
                'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $position,
                'apiTitle' => 'VAT ID check',
                'apiDescription' => 'What the VIES check of the buyer\'s VAT ID said when the ' . $docWord . ' was taxed: ' . $statuses . '. Null when the ' . $docWord . ' needed no check (no intra-Community exemption was in question).',
            ],
            'vat_id_check_ref' => [
                'name' => 'vat_id_check_ref', 'nullable' => true, 'dataType' => 'varchar(64)',
                'label' => KText::_('VAT_ID_CHECK_LABEL_REF', 'Consultation number'),
                'type' => 'string', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $position + 1,
                'apiTitle' => 'VIES consultation number',
                'apiDescription' => 'The consultation number (requestIdentifier) VIES gave for the check - the proof that it was made. Only a check that named the store\'s own VAT ID gets one; null otherwise.',
            ],
            'vat_id_checked_at' => [
                'name' => 'vat_id_checked_at', 'nullable' => true, 'dataType' => 'datetime',
                'label' => KText::_('VAT_ID_CHECK_LABEL_DATE', 'Checked on'),
                'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $position + 2,
                'apiTitle' => 'VAT ID checked at',
                'apiDescription' => 'When the VIES check was made (UTC).',
            ],
            'vat_id_not_verified' => [
                'name' => 'vat_id_not_verified', 'nullable' => false, 'dataType' => 'tinyint unsigned',
                'label' => KText::_('VAT_ID_CHECK_LABEL_NOT_VERIFIED', 'VAT ID not verified'),
                'type' => 'boolean', 'default' => 0, 'required' => 0, 'invisible' => true, 'positionForm' => $position + 3,
                'apiTitle' => 'VAT ID not verified',
                'apiDescription' => 'True when the ' . $docWord . ' would have been a VAT-free intra-Community supply but VIES did not confirm the VAT ID when it was made. VAT was charged - unless the store\'s policy is to accept and flag. Stays true after a later re-check confirms the ID: the ' . $docWord . ' was made without the confirmation.',
            ],
            'vat_id_check_id' => [
                'name' => 'vat_id_check_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false,
                'label' => KText::_('VAT_ID_CHECK_LABEL_ID', 'VAT ID check record'),
                // A number field: the form posts the hidden field empty, which must be stored as NULL - a string
                // field passed '' on and the strict connection refused the order's save.
                'type' => 'number', 'numberType' => 'integer', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $position + 4,
                'apiTitle' => 'VAT ID check record',
                'apiDescription' => 'The stored check (the name and address VIES has on record are kept there). Engine-owned.',
            ],
        ];
    }

    /**
     * @param string $docType quote | order | classic
     * @return string The document's table, '' for a type that is none of the three
     */
    public function getTable(string $docType): string
    {
        return self::SOURCES[$docType][0] ?? '';
    }

    /**
     * @return int The time now (a test sets its own)
     */
    protected function now(): int
    {
        return time();
    }
}
