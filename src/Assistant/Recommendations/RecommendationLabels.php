<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use ConfigboxChatOutreachHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The words the screens and the mails show for a status and for an audience, in the language of the request.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationLabels`; the texts
 * themselves are in the language packs (RECOMMENDATION_STATUS_...).
 */
class RecommendationLabels
{
    /**
     * @return array<string, string> status => label, in the order of the workflow
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getStatusLabels')]
    public function getStatusLabels(): array
    {
        return [
            Recommendations::STATUS_OPEN => (string) KText::_('RECOMMENDATION_STATUS_OPEN', 'Open'),
            Recommendations::STATUS_IN_PROGRESS => (string) KText::_('RECOMMENDATION_STATUS_IN_PROGRESS', 'In progress'),
            Recommendations::STATUS_REVIEW => (string) KText::_('RECOMMENDATION_STATUS_READY_FOR_REVIEW', 'Ready for review'),
            Recommendations::STATUS_COMPLETED => (string) KText::_('RECOMMENDATION_STATUS_COMPLETED', 'Completed'),
            Recommendations::STATUS_DISMISSED => (string) KText::_('RECOMMENDATION_STATUS_DISMISSED', 'Dismissed'),
        ];
    }

    /**
     * @return string The label; what was given for what is no status
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getStatusLabel')]
    public function getStatusLabel(string $status): string
    {
        return $this->getStatusLabels()[$status] ?? $status;
    }

    /**
     * @return array<string, string> audience => label, the software vendor included
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getAudienceLabels')]
    public function getAudienceLabels(): array
    {
        $out = [];

        foreach ($this->getStakeholders() as $key => $stakeholder) {
            $title = \is_array($stakeholder) ? ($stakeholder['title'] ?? '') : '';
            $out[(string) $key] = \is_scalar($title) ? (string) $title : '';
        }

        return $out;
    }

    /**
     * @return array<array-key, mixed> The audiences as the analysis knows them: key => title and more
     */
    protected function getStakeholders(): array
    {
        return (array) ConfigboxChatOutreachHelper::getStakeholders();
    }
}
