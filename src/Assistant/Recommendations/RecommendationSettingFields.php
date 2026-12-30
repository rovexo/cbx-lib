<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use Rovexo\CbxCore\Access\Staff\NamingRights;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * The supervisor fields of the settings form (Settings > AI assistant): the form shows and stores them through
 * here, as their values are Commerce settings and no columns of the settings table.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationSettingFields`.
 */
class RecommendationSettingFields
{
    public function __construct(protected CommerceSettings $settings, protected RecommendationPeople $people, protected NamingRights $naming)
    {
    }

    /**
     * What a field shows.
     *
     * @param string $propertyName recommendation_supervised, recommendation_supervisor or recommendation_vendor_reviewer
     * @return string The switch as '1' or '0'; an account's id, '' for nobody; '' for a field that is none of these
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::loadSetting')]
    public function load(string $propertyName): string
    {
        switch ($propertyName) {
            case 'recommendation_supervised':
                return ($this->settings->get(RecommendationPeople::SETTING_SUPERVISED, '0') === '1') ? '1' : '0';
            case 'recommendation_supervisor':
                $id = $this->people->getSupervisorId();

                return $id ? (string) $id : '';
            case 'recommendation_vendor_reviewer':
                $id = (int) $this->settings->get(RecommendationPeople::SETTING_VENDOR_REVIEWER, '0');

                return $id ? (string) $id : '';
        }

        return '';
    }

    /**
     * Stores what the form sent for a field. Null (the field was not in the form) leaves the setting alone.
     *
     * @param bool|float|int|string|null $value
     * @return bool Always true: the form goes on
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::storeSetting')]
    public function store(bool|float|int|string|null $value, string $propertyName): bool
    {
        if ($value === null) {
            return true;
        }

        if ((string) (int) $value !== (string) (int) $this->load($propertyName)) {
            $this->naming->assertMayName(['conversations:manage']);
        }

        switch ($propertyName) {
            case 'recommendation_supervised':
                $this->settings->set(RecommendationPeople::SETTING_SUPERVISED, ((string) $value === '1') ? '1' : '0');
                break;
            case 'recommendation_supervisor':
                $this->settings->set(RecommendationPeople::SETTING_SUPERVISOR, (string) max(0, (int) $value));
                break;
            case 'recommendation_vendor_reviewer':
                $this->settings->set(RecommendationPeople::SETTING_VENDOR_REVIEWER, (string) max(0, (int) $value));
                break;
        }

        $this->people->forget();

        return true;
    }
}
