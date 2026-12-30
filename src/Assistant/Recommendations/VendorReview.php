<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Where a recommendation for the software vendor stands: it waits for somebody to read it, it was sent, or it
 * was kept back. While the automatic relay is off, new ones wait.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\VendorReview`.
 */
class VendorReview
{
    public const PENDING = 'pending';
    public const SENT = 'sent';
    public const DISMISSED = 'dismissed';

    public function __construct(protected Database $database, protected VendorRelay $relay)
    {
    }

    /**
     * @param object $rec A recommendation: `stakeholder`, `vendor_review` and `status` are read
     * @return bool Whether it is the vendor's and waits for somebody to read it before it is sent
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::awaitsVendorReview')]
    public function isAwaited(object $rec): bool
    {
        $row = new Row(get_object_vars($rec));

        return $row->raw('stakeholder') === RecommendationPeople::AUDIENCE_VENDOR
            && $row->string('vendor_review') === static::PENDING
            && \in_array($row->string('status'), Recommendations::ACTIVE_STATUSES, true);
    }

    /**
     * @param object $rec A recommendation: `stakeholder`, `vendor_review`, `relayed_at` and `status` are read
     * @return string PENDING, SENT, DISMISSED, or '' for one that is not the vendor's or was settled without them
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getVendorState')]
    public function getState(object $rec): string
    {
        $row = new Row(get_object_vars($rec));

        if ($row->raw('stakeholder') !== RecommendationPeople::AUDIENCE_VENDOR) {
            return '';
        }

        $review = $row->string('vendor_review');

        if ($review === static::DISMISSED || $review === static::SENT) {
            return $review;
        }

        // Sent by the automatic relay, which nobody reviewed
        if ($review === '' && $row->raw('relayed_at') !== null) {
            return static::SENT;
        }

        return \in_array($row->string('status'), Recommendations::ACTIVE_STATUSES, true) ? static::PENDING : '';
    }

    /**
     * Marks the vendor recommendations that wait for review: new ones, while the automatic relay is off. Called
     * after each analysis and when the list opens; cheap.
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::markVendorReviewDue')]
    public function markDue(): void
    {
        if ($this->relay->isAutomatic()) {
            return;
        }

        $this->database->run("
        UPDATE `#__cbx_chat_recommendations` SET `vendor_review` = 'pending'
        WHERE `stakeholder` = 'vendor' AND `vendor_review` IS NULL AND `relayed_at` IS NULL
            AND `status` IN ('open', 'in_progress', 'ready_for_review')");
    }
}
