<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KenedoNotFoundException;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Dismisses several recommendations with one reason - or keeps several from the software vendor. Each is checked on
 * its own: what may not be dismissed stays as it is.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationDismissals`.
 */
class RecommendationDismissals
{
    public function __construct(
        protected RecommendationStatusChanges $statusChanges,
        protected VendorSubmissions $vendorSubmissions,
        protected RecommendationChangeChecks $checks
    ) {
    }

    /**
     * @param array<array-key, mixed> $ids
     * @param bool $fromVendor True: each is kept from the software vendor; false: each gets the status dismissed
     * @return array{done: list<int>, failed: array<int, string>} failed: id => why
     * @throws KenedoValidationException Without a reason
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::dismissMany')]
    public function dismissMany(array $ids, string $reason, bool $fromVendor = false): array
    {
        if (trim($reason) === '') {
            throw $this->checks->refuse('note', $fromVendor
                ? (string) KText::_('RECOMMENDATION_KEEP_NEEDS_REASON', 'Say why it stays here.')
                : (string) KText::_('RECOMMENDATION_DISMISS_NEEDS_REASON', 'Say why it is dismissed.'));
        }

        $result = ['done' => [], 'failed' => []];

        foreach ($ids as $id) {
            $id = \is_scalar($id) ? (int) $id : 0;

            try {
                if ($fromVendor) {
                    $this->vendorSubmissions->keepBack($id, $reason);
                } else {
                    $this->statusChanges->set($id, Recommendations::STATUS_DISMISSED, $reason);
                }
                $result['done'][] = $id;
            } catch (KenedoValidationException $e) {
                $result['failed'][$id] = $this->checks->getProblemText($e);
            } catch (KenedoNotFoundException $e) {
                $result['failed'][$id] = $e->getMessage();
            }
        }

        return $result;
    }
}
