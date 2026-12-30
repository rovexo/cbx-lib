<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\CompanyAccounts;

use KenedoObject;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Partners\CompanyNameMatches;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which of the store's companies that buy for themselves a company name most likely means - so whoever
 * decides a request is shown the company the person belongs to already.
 */
class CompanyAccountNameMatches
{
    /** How alike two names are at least to count as a match, in percent */
    protected const LEAST_SCORE = 80;

    public function __construct(protected Database $database, protected CompanyNameMatches $names)
    {
    }

    /**
     * @return list<KenedoObject> id, company_name, city, country_code, score - the closest first
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::findSimilar')]
    public function find(string $companyName): array
    {
        $name = $this->names->normalize($companyName);

        if ($name === '') {
            return [];
        }

        $rows = $this->database->getRows(
            'SELECT `id`, `company_name`, `city`, `country_code` FROM `#__cbx_company` WHERE `company_type` = :type',
            ['type' => CompanyTypes::DIRECT_CUSTOMER]
        );

        $matches = [];

        foreach ($rows as $row) {
            $otherName = $this->names->normalize(self::nameOf($row));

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
                // The id is a number, as the rows of before had it
                $row['id'] = \is_scalar($row['id'] ?? null) ? (int) $row['id'] : 0;
                $row['score'] = $score;
                $matches[] = $row;
            }
        }

        usort($matches, static fn (array $a, array $b): int => ($b['score'] <=> $a['score']) ?: strcasecmp(self::nameOf($a), self::nameOf($b)));

        return array_map(static fn (array $row): KenedoObject => new KenedoObject($row), $matches);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    protected static function nameOf(array $row): string
    {
        return \is_scalar($row['company_name'] ?? null) ? (string) $row['company_name'] : '';
    }
}
