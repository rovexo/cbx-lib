<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the country rules say for each feature, read with the store's answers to "Who buys from you?" and "Where
 * do you deliver?". Our best effort, not legal advice.
 *
 * A rule may say something else for a store that sells to businesses only (`businessesOnly`), to consumers only
 * (`consumersOnly`) or that delivers at home only (`homeOnly`): that part then is the rule.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\FeatureRecommendations`.
 */
class FeatureRecommendations
{
    public function __construct(
        protected ComplianceFeatures $features,
        protected FeatureSwitches $switches,
        protected SwitchAvailability $availability,
        protected StoreAnswers $storeAnswers,
        protected CountryRules $rules,
        protected ComplianceLevels $levels
    ) {
    }

    /**
     * What the rules say for each feature listed for the country, with the store's answers.
     *
     * @param string|null $iso null: the store's country
     * @param string|null $buyers null: the store's answer
     * @param string|array<array-key, mixed>|null $areas null: the store's answer
     * @param array<array-key, mixed>|null $availableSettings see SwitchAvailability::isSwitchable()
     * @return array<array-key, array<array-key, mixed>> feature key => the feature (ComplianceFeatures::getAll())
     *               + level, badge (the badge's text), why, law, since, audience, preset (0|1 for a switch),
     *               switchable. What a feature's row names itself comes first. Whether it is on now:
     *               FeatureSwitches::isFeatureOn()
     */
    #[LegacyName('ConfigboxComplianceRules::getRecommendations')]
    public function getFor(?string $iso = null, ?string $buyers = null, string|array|null $areas = null, ?array $availableSettings = null): array
    {
        $iso = ($iso === null) ? $this->storeAnswers->getCountryCode() : \strtoupper($iso);
        $buyers ??= $this->storeAnswers->getBuyerTypes();
        $areas = ($areas === null) ? $this->storeAnswers->getDeliveryAreas() : $this->storeAnswers->cleanDeliveryAreas($areas);
        $homeOnly = ($areas === [StoreAnswers::AREA_HOME]);

        $countryRules = LooseValues::map($this->rules->getProfile($iso)['rules'] ?? null);
        $out = [];

        foreach ($this->features->getAll() as $key => $feature) {
            $rule = $countryRules[$key] ?? null;

            if (!\is_array($rule) || !\is_array($feature)) {
                continue;
            }

            $key = (string) $key;

            if ($buyers === StoreAnswers::BUYERS_BUSINESSES && isset($rule['businessesOnly'])) {
                $rule = LooseValues::map($rule['businessesOnly']) + ['preset' => null];
            } elseif ($buyers === StoreAnswers::BUYERS_CONSUMERS && isset($rule['consumersOnly'])) {
                $rule = LooseValues::map($rule['consumersOnly']) + ['preset' => null];
            }

            if ($homeOnly && isset($rule['homeOnly'])) {
                $rule = LooseValues::map($rule['homeOnly']) + ['preset' => null];
            }

            $level = isset($rule['level']) ? LooseValues::text($rule['level']) : ComplianceLevels::CHOICE;

            // Not on this platform at all: no row, whatever the country's rules say
            if (!$this->switches->isOffered($key)) {
                continue;
            }

            $switchable = $this->availability->isSwitchable($key, $iso, $availableSettings);

            // A built-in row stays built-in; a switch the store does not have here is no row
            if (($feature['setting'] ?? null) !== '' && !$switchable && !\in_array($level, [ComplianceLevels::NOT_FOR_COUNTRY, ComplianceLevels::NOT_NEEDED], true)) {
                continue;
            }

            if (isset($rule['preset'])) {
                $preset = LooseValues::number($rule['preset']);
            } elseif (\in_array($level, [ComplianceLevels::REQUIRED, ComplianceLevels::RECOMMENDED], true)) {
                $preset = 1;
            } elseif (\in_array($level, [ComplianceLevels::NOT_NEEDED, ComplianceLevels::NOT_FOR_COUNTRY], true)) {
                $preset = 0;
            } else {
                $preset = LooseValues::number($feature['default'] ?? null);
            }

            $badge = LooseValues::text($rule['badge'] ?? null);

            $out[$key] = $feature + [
                'level' => $level,
                'badge' => ($badge !== '') ? $badge : $this->levels->getLabel($level),
                'why' => LooseValues::text($rule['why'] ?? null),
                'law' => LooseValues::text($rule['law'] ?? null),
                'since' => LooseValues::text($rule['since'] ?? null),
                'audience' => LooseValues::text($rule['audience'] ?? null),
                'preset' => $preset,
                'switchable' => $switchable,
            ];
        }

        return $out;
    }

    /**
     * Whether the law requires the feature for a store in that country, with the store's own answer to "Who buys
     * from you?" and "Where do you deliver?".
     *
     * @param string $countryIso2 ISO 3166 alpha-2, in either case; '' for a store without a country
     */
    #[LegacyName('ConfigboxComplianceRules::isRequired')]
    public function isRequired(string $feature, string $countryIso2): bool
    {
        $recommendation = $this->getFor($countryIso2)[$feature] ?? null;

        return $recommendation !== null && ($recommendation['level'] ?? null) === ComplianceLevels::REQUIRED;
    }
}
