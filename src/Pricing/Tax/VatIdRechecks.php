<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Exception;
use KenedoObserver;
use Rovexo\CbxCore\Customer\OrderAddresses;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Compliance\FeatureSwitches;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRuns;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;

/**
 * Asking again about a document's VAT ID: the admin's "Check the VAT ID again", and the scheduled job
 * (vatids:recheck) for the documents whose check found no answer.
 *
 * The document's tax stays as it was made: a placed order is not taxed again. Only the answer on it changes
 * (DocumentVatIdChecks::recordRecheck()).
 *
 * Event: onConfigboxVatIdDocumentRechecked($docType, $docId, $check) - $check is the plain record of a VatIdCheck,
 * fired by recheckDocument().
 */
class VatIdRechecks
{
    /** How far back the scheduled job looks for documents whose check found no answer. */
    public const RECHECK_DAYS = 60;

    public function __construct(
        protected VatIdFormat $format,
        protected VatIdChecks $checks,
        protected DocumentVatIdChecks $documentChecks,
        protected DocumentTaxTreatments $documentTreatments,
        protected OrderAddresses $orderAddresses,
        protected FeatureSwitches $featureSwitches,
        protected JobRuns $jobRuns
    ) {
    }

    /**
     * Checks the VAT ID of a document again (the admin's button, the scheduled job) and records the answer on it.
     * The document's tax stays as it was made: a placed order is not taxed again.
     *
     * @param string $docType quote | order | classic
     * @param string $context What asked - stored with the answer
     * @return VatIdCheck|null Null when the document has no VAT ID
     */
    #[LegacyName('ConfigboxVatIdValidation::recheckDocument')]
    public function recheckDocument(string $docType, int $docId, string $context = 'admin'): ?VatIdCheck
    {
        $vatId = $this->getDocumentVatId($docType, $docId);

        if ($vatId === '') {
            return null;
        }

        $check = $this->checks->describe($this->checks->check($vatId, $context, true));
        $this->documentChecks->recordRecheck($docType, $docId, $check);

        KenedoObserver::triggerEvent('onConfigboxVatIdDocumentRechecked', [$docType, $docId, $check->record]);

        // Read anew from the record: an observer may have changed it
        return VatIdCheck::fromRecord($check->record);
    }

    /**
     * The VAT ID a document was taxed with.
     *
     * @param string $docType quote | order | classic
     * @return string normalised, '' for none
     */
    #[LegacyName('ConfigboxVatIdValidation::getDocumentVatId')]
    public function getDocumentVatId(string $docType, int $docId): string
    {
        if ($docType === 'classic') {
            $address = $this->orderAddresses->get($docId, false, false);

            return is_object($address) ? $this->format->normalize((new Row(get_object_vars($address)))->string('vat_number')) : '';
        }

        if ($docType === 'quote') {
            return $this->format->normalize($this->documentTreatments->forQuote($docId)->buyerVatId);
        }

        if ($docType === 'order') {
            return $this->format->normalize($this->documentTreatments->forSalesOrder($docId)->buyerVatId);
        }

        return '';
    }

    /**
     * The scheduled job: documents whose check got no answer are asked about again, one request per VAT ID.
     *
     * @param int $limit At most this many VAT IDs per run
     * @param string|null $trigger see JobTriggers
     * @return array{checked: int, documents: int, valid: int, invalid: int, unavailable: int} checked (VAT IDs
     *                                                                                          asked), documents (updated)
     */
    #[LegacyName('ConfigboxVatIdValidation::recheckPending')]
    public function recheckPending(int $limit = 50, ?string $trigger = null): array
    {
        $startedAt = $this->jobRuns->recordStart(ScheduledJobs::VAT_ID_RECHECK, $trigger);
        $report = ['checked' => 0, 'documents' => 0, 'valid' => 0, 'invalid' => 0, 'unavailable' => 0];

        // Switched off (Settings, Legal and tax: "VAT-free sales to businesses in other EU countries"): nothing to
        // recheck - no exemption depends on an answer. The stored results stay on their documents.
        if (!$this->featureSwitches->isFeatureOn('eu_b2b_exemption')) {
            $this->jobRuns->recordFinish(ScheduledJobs::VAT_ID_RECHECK, $trigger, $startedAt, 'done', $report);

            return $report;
        }

        try {
            $since = gmdate('Y-m-d H:i:s', $this->now() - self::RECHECK_DAYS * 86400);
            $byVatId = [];

            foreach ($this->documentChecks->getPending($since) as $doc) {
                $vatId = $this->getDocumentVatId($doc['type'], $doc['id']);

                if ($vatId !== '') {
                    $byVatId[$vatId][] = $doc;
                }
            }

            foreach (array_slice($byVatId, 0, max(1, $limit), true) as $docs) {
                $report['checked']++;
                $check = null;

                foreach ($docs as $doc) {
                    // One request per ID: the first document asks, the others use its answer
                    if ($check === null) {
                        $check = $this->recheckDocument($doc['type'], $doc['id'], 'recheck');
                    } else {
                        $this->documentChecks->recordRecheck($doc['type'], $doc['id'], $check);
                    }

                    $report['documents']++;
                }

                if ($check !== null && in_array($check->status, [VatIdCheckResult::VALID, VatIdCheckResult::INVALID, VatIdCheckResult::UNAVAILABLE], true)) {
                    $report[$check->status]++;
                }
            }
        } catch (Exception $e) {
            $this->jobRuns->recordFinish(ScheduledJobs::VAT_ID_RECHECK, $trigger, $startedAt, 'failed', $report);

            throw $e;
        }

        $this->jobRuns->recordFinish(ScheduledJobs::VAT_ID_RECHECK, $trigger, $startedAt, 'done', $report);

        return $report;
    }

    /**
     * @return int The time now (a test sets its own)
     */
    protected function now(): int
    {
        return time();
    }
}
