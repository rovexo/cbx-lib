<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeConditions;

/**
 * Which of the store's sales partners a company name most likely means - so whoever decides a request for a
 * sales partner account is shown the company the person belongs to.
 */
class CompanyNameMatches
{
    /** How alike two names have to be, in percent, to count */
    public const LEAST_SCORE = 80;

    /** The legal forms and filler words that say nothing about which company it is (a regular expression's alternatives) */
    public const WORDS_WITHOUT_MEANING = 'gmbh|mbh|ag|kg|og|ug|se|eu|ek|gbr|co|ltd|limited|llc|inc|corp|corporation|plc|sa|sarl|sas|srl|spa|bv|nv|ab|as|oy|aps|sro|doo|kft|sp z o o|company|und|and|the';

    public function __construct(protected Database $database, protected ScopeConditions $scopeConditions)
    {
    }

    /**
     * A company name reduced to what identifies the company: lower case, no punctuation, no legal form.
     * "Montage Nord GmbH & Co. KG" and "montage-nord" both become "montage nord".
     */
    #[LegacyName('ConfigboxCommerce2Partner::normalizeCompanyName')]
    public function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name);
        $name = (string) preg_replace('/\b(' . static::WORDS_WITHOUT_MEANING . ')\b/u', ' ', $name);

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * The store's sales partners whose name looks like the company a person named when asking.
     *
     * Looks like: the same name once legal form and punctuation are gone, one name containing the other, or
     * names that are at least 80 % alike. A regional sales manager is shown their own partners only.
     *
     * @param string $companyName The name as the person typed it
     * @return list<KenedoObject> id, company_name, partner_code, status, city, country_code and score (how alike,
     *                            in percent) - the closest first
     */
    #[LegacyName('ConfigboxCommerce2Partner::findSimilar')]
    public function findPartners(string $companyName): array
    {
        $name = $this->normalize($companyName);

        if ($name === '') {
            return [];
        }

        $rows = $this->database->getRows(
            "SELECT `id`, `company_name`, `partner_code`, `status`, `city`, `country_code` FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND " . $this->getPartnerCondition()
        );

        $matches = [];

        foreach ($rows as $row) {
            $otherName = $this->normalize(\is_scalar($row['company_name'] ?? null) ? (string) $row['company_name'] : '');

            if ($otherName === '') {
                continue;
            }

            if ($otherName === $name) {
                $score = 100.0;
            } elseif (mb_strlen($name) >= 4 && mb_strlen($otherName) >= 4 && (mb_strpos($otherName, $name) !== false || mb_strpos($name, $otherName) !== false)) {
                $score = 90.0;
            } else {
                similar_text($name, $otherName, $score);
            }

            if ($score >= static::LEAST_SCORE) {
                $row['score'] = $score;
                $matches[] = $row;
            }
        }

        usort($matches, static fn (array $a, array $b): int => ($b['score'] <=> $a['score']) ?: strcasecmp(self::nameOf($a), self::nameOf($b)));

        return array_map(static fn (array $row): KenedoObject => new KenedoObject($row), $matches);
    }

    /**
     * @return string The SQL condition on the column `id` that leaves a regional sales manager their own partners
     */
    protected function getPartnerCondition(): string
    {
        return $this->scopeConditions->getPartnerCondition('`id`');
    }

    /**
     * @param array<string, mixed> $row
     */
    protected static function nameOf(array $row): string
    {
        return \is_scalar($row['company_name'] ?? null) ? (string) $row['company_name'] : '';
    }
}
