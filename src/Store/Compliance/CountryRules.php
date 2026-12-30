<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * The country rules: per country what is required, recommended, the store's choice, not needed or not for its
 * country, with a line why. Our best effort, not legal advice.
 *
 * They come from `helpers/data/compliance_rules.php` in the component's folder (a plain array: lastChecked,
 * profiles), and a store has the last word in two ways:
 *
 *   <customization>/compliance/country_rules.php   an array of the data file's shape, merged over it
 *                                                  (array_replace_recursive)
 *   onConfigboxGetComplianceRules (&$rules)        the merged rules
 *
 * Both are read once per request, at the first question about the rules.
 *
 * A profile is a country's (its ISO code), `EU` for a member state without one of its own, or `default`. A profile
 * may name another it `extends`: the chain is read from the furthest parent to the country.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\CountryRules`.
 *
 * @see docs/customization/com_configbox_compliance.md
 */
class CountryRules
{
    /** @var array<array-key, mixed>|null The rules as the store left them, once they were asked */
    protected ?array $rules = null;

    public function __construct(protected Paths $paths, protected StoreAnswers $storeAnswers)
    {
    }

    /**
     * @return array<array-key, mixed> lastChecked, profiles - the shipped data with the store's own over it
     */
    #[LegacyName('ConfigboxComplianceRules::getRules')]
    public function getAll(): array
    {
        if ($this->rules !== null) {
            return $this->rules;
        }

        $rules = LooseValues::map(require $this->getDataFile());

        $customFile = $this->getCustomFile();

        if (\is_file($customFile)) {
            $own = require $customFile;
            if (\is_array($own)) {
                $rules = \array_replace_recursive($rules, $own);
            }
        }

        $this->rules = $this->askObservers($rules);

        return $this->rules;
    }

    /**
     * Forgets what was read (a test, or a customization that changed while the request runs).
     */
    public function forget(): void
    {
        $this->rules = null;
    }

    /**
     * @return string Y-m-d, when the rules were last checked
     */
    #[LegacyName('ConfigboxComplianceRules::getLastChecked')]
    public function getLastChecked(): string
    {
        return LooseValues::text($this->getAll()['lastChecked'] ?? null);
    }

    /**
     * @param string $iso ISO 3166 alpha-2, in either case
     * @return string The profile that holds the country's rules: its own, EU for a member state without one, default
     */
    #[LegacyName('ConfigboxComplianceRules::getProfileKey')]
    public function getProfileKey(string $iso): string
    {
        $iso = \strtoupper(\trim($iso));
        $profiles = $this->getProfiles();

        if ($iso !== '' && isset($profiles[$iso])) {
            return $iso;
        }

        if ($this->storeAnswers->isEuCountry($iso) && isset($profiles['EU'])) {
            return 'EU';
        }

        return 'default';
    }

    /**
     * @param string $iso ISO 3166 alpha-2, in either case
     * @return array<string, mixed> noRules, delivery (home, region, world labels, %s filled in), rules (the extends
     *               chain resolved), retention and withdrawal where the chain has them
     */
    #[LegacyName('ConfigboxComplianceRules::getProfile')]
    public function getProfile(string $iso): array
    {
        $profiles = $this->getProfiles();
        $key = $this->getProfileKey($iso);
        $chain = [];
        $seen = [];

        while ($key !== '' && isset($profiles[$key]) && !isset($seen[$key])) {
            $seen[$key] = true;
            $part = LooseValues::map($profiles[$key]);
            \array_unshift($chain, $part);
            $key = LooseValues::text($part['extends'] ?? null);
        }

        $delivery = [];
        $rules = [];
        $profile = ['noRules' => false, 'delivery' => [], 'rules' => []];

        foreach ($chain as $part) {
            if (isset($part['delivery'])) {
                $delivery = \array_merge($delivery, (array) $part['delivery']);
            }
            if (isset($part['rules'])) {
                $rules = \array_merge($rules, (array) $part['rules']);
            }
            if (isset($part['retention'])) {
                $profile['retention'] = (array) $part['retention'];
            }
            if (isset($part['withdrawal'])) {
                $profile['withdrawal'] = (array) $part['withdrawal'];
            }
            $profile['noRules'] = !empty($part['noRules']);
        }

        $name = $this->storeAnswers->getCountryName($iso);

        foreach ($delivery as $area => $label) {
            $label = LooseValues::text($label);
            $delivery[$area] = ($label === '') ? '' : \sprintf($label, $name);
        }

        $delivery += [StoreAnswers::AREA_HOME => '', StoreAnswers::AREA_REGION => '', StoreAnswers::AREA_WORLD => ''];

        $profile['delivery'] = $delivery;
        $profile['rules'] = $rules;

        return $profile;
    }

    /**
     * @param string $profileKey a key of the rules' profiles (EU, GB, ...)
     * @return string Y-m-d from when the law requires the feature there (the rule's since), '' for none
     */
    #[LegacyName('ConfigboxComplianceRules::getRuleSince')]
    public function getRuleSince(string $profileKey, string $feature): string
    {
        $profile = LooseValues::map($this->getProfiles()[$profileKey] ?? null);
        $rule = LooseValues::map(LooseValues::map($profile['rules'] ?? null)[$feature] ?? null);

        return LooseValues::text($rule['since'] ?? null);
    }

    /**
     * How long orders are kept, by the country's rules: the preset of "Keep orders for ... years" and its note.
     *
     * @param string|null $iso null: the store's country
     * @return array{years: int, note: string} 10 years where neither the country nor the default profile says
     */
    #[LegacyName('ConfigboxComplianceRules::getRetention')]
    public function getRetention(?string $iso = null): array
    {
        $iso = ($iso === null) ? $this->storeAnswers->getCountryCode() : \strtoupper($iso);
        $profile = $this->getProfile($iso);
        $retention = LooseValues::map($profile['retention'] ?? null);

        if (!$retention) {
            $default = LooseValues::map($this->getProfiles()['default'] ?? null);
            $retention = isset($default['retention']) ? (array) $default['retention'] : [];
        }

        return [
            'years' => isset($retention['years']) ? LooseValues::number($retention['years']) : 10,
            'note' => LooseValues::text($retention['note'] ?? null),
        ];
    }

    /**
     * The consumer's right of withdrawal as the law of the country sets it (profile key withdrawal of the country
     * rules): the figures the withdrawal policy template, the text after a withdrawal and the period's help put in.
     * A figure the rules do not have is null - the texts then say it without a number.
     *
     * @param string|null $iso null: the store's country
     * @return array{source: string, goodsStart: string, periodDays: int|null, returnDays: int|null, refundDays: int|null}
     *               periodDays (the least period the law gives), returnDays (the consumer sends the goods back
     *               within), refundDays (the store refunds within), source (the law, '' when unknown), goodsStart
     *               (`receipt` where the period for goods starts when the customer has them)
     */
    #[LegacyName('ConfigboxComplianceRules::getWithdrawalTerms')]
    public function getWithdrawalTerms(?string $iso = null): array
    {
        $iso = ($iso === null) ? $this->storeAnswers->getCountryCode() : \strtoupper($iso);
        $terms = LooseValues::map($this->getProfile($iso)['withdrawal'] ?? null);

        return [
            'source' => LooseValues::text($terms['source'] ?? null),
            'goodsStart' => LooseValues::text($terms['goodsStart'] ?? null),
            'periodDays' => $this->getDays($terms, 'periodDays'),
            'returnDays' => $this->getDays($terms, 'returnDays'),
            'refundDays' => $this->getDays($terms, 'refundDays'),
        ];
    }

    /**
     * @param array<array-key, mixed> $terms
     * @return int|null A number of days above 0, else null
     */
    protected function getDays(array $terms, string $key): ?int
    {
        $days = LooseValues::number($terms[$key] ?? null);

        return ($days > 0) ? $days : null;
    }

    /**
     * @return array<array-key, mixed> The rules' profiles by their key; an empty list when the rules have none
     */
    protected function getProfiles(): array
    {
        return LooseValues::map($this->getAll()['profiles'] ?? null);
    }

    /**
     * @return string The shipped rules: helpers/data/compliance_rules.php in the component's folder
     */
    protected function getDataFile(): string
    {
        return \dirname(__DIR__, 3) . '/helpers/data/compliance_rules.php';
    }

    /**
     * @return string The store's own rules; the file need not exist
     */
    protected function getCustomFile(): string
    {
        return $this->paths->getDirCustomization() . '/compliance/country_rules.php';
    }

    /**
     * The store's last word on the rules.
     *
     * @param array<array-key, mixed> $rules
     * @return array<array-key, mixed> What the observers left; rules without a profile when they left no list
     */
    protected function askObservers(array $rules): array
    {
        KenedoObserver::triggerEvent('onConfigboxGetComplianceRules', [&$rules]);

        // An observer gets the rules by reference and may leave anything
        return $this->orEmptyRules($rules);
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function orEmptyRules(mixed $rules): array
    {
        return \is_array($rules) ? $rules : ['lastChecked' => '', 'profiles' => []];
    }
}
