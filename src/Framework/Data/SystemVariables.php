<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Data;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What the component keeps under a name from one request to the next: the version the database is at, when a job
 * last ran, a count that is worked out once an hour, a switch of a test site. One row per name in
 * #__cbx_system_vars, the value a text.
 *
 * Nothing is remembered here: every get() reads the table, so a value written by another request, by a migration or
 * by a test's fixture (they write the table themselves) is what the next get() gives. A name is found whatever its
 * case (the table's collation), and holds up to 128 characters.
 *
 * Settings an administrator chooses are not here (CbSettings); this is the component's own memory.
 */
class SystemVariables
{
    /** Names of what is not shown to anybody who lists the variables */
    protected const SECRET_NAMES = '/secret|salt|token|passw|passphrase|private_?key|api_?key|store_key|credential|licen[cs]e\w*_key|product_?key|licen[cs]e_(data|entitlement)$/i';

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return string|null The value; null when nothing was ever kept under the name
     */
    #[LegacyName('ConfigboxSystemVars::getVar')]
    public function get(string $key): ?string
    {
        return $this->database->getValue('SELECT `value` FROM `#__cbx_system_vars` WHERE `key` = :key', ['key' => $key]);
    }

    /**
     * Several at once, with one statement.
     *
     * @param non-empty-list<string> $keys
     * @return array<string, string> Name => value, of those that are there
     */
    public function getMany(array $keys): array
    {
        $values = [];

        foreach ($this->database->getRows('SELECT `key`, `value` FROM `#__cbx_system_vars` WHERE `key` IN (:keys)', ['keys' => $keys]) as $row) {
            $values[(string) $row['key']] = (string) $row['value'];
        }

        return $values;
    }

    /**
     * Whether the value is a secret, by its name: lists and tools show that it is there, not what it is.
     */
    public function isSecret(string $key): bool
    {
        return \preg_match(static::SECRET_NAMES, $key) === 1;
    }

    /**
     * Keeps a value under a name, in the place of what was there.
     */
    #[LegacyName('ConfigboxSystemVars::setVar')]
    public function set(string $key, string $value): void
    {
        $this->database->run('REPLACE INTO `#__cbx_system_vars` SET `key` = :key, `value` = :value', ['key' => $key, 'value' => $value]);
    }
}
