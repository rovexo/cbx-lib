<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Events\Observers;

/**
 * What the store chose for Commerce (quotes, sales partners, companies, the checkout that goes with them): one
 * row per name in #__cbx_commerce2_sysvar, the value a text. The mode (CommerceMode) is one of them; who prices
 * quotes, who approves, what a sales partner's application asks for are others. Each area knows its own names.
 *
 * The whole table is read at the first question of a request and remembered: a page asks dozens of times. A
 * value written here is remembered too. What somebody else wrote meanwhile (another request, a statement of a
 * test) is seen after forget().
 *
 * A database from before the table (an upgrade that has not run yet) has no settings: every name gives its
 * default.
 *
 * The document numbers are counted in the same table (number_seq_*). They are not for this class: the freeze
 * service counts with one statement that cannot count twice.
 *
 * A CHANGED VALUE IS ANNOUNCED with the event `onCbxCommerceSettingChanged(string $key, ?string $previous,
 * ?string $value)`, after it is stored: from the back office, the command line, an update or a program of the
 * store's own alike. Only a real change - the same value stored again says nothing. `$previous` is null for a
 * name the table did not have. A host that keeps pages (Magento's page cache) renews them there.
 */
class CommerceSettings
{
    /** Fired after set() changed a value: ($key, $previous, $value) */
    public const EVENT_CHANGED = 'onCbxCommerceSettingChanged';

    /** @var array<array-key, string|null>|null Name => value as the table has it; null before the first read */
    protected ?array $remembered = null;

    public function __construct(protected Database $database, protected SchemaReader $schema)
    {
    }

    /**
     * @param string|null $default What to give for a name the table does not have
     * @return string|null The value. Null for a name whose value was emptied with set(..., null) during this
     *                     request, whatever the default
     */
    #[LegacyName('ConfigboxCommerce2Settings::get')]
    public function get(string $key, ?string $default = null): ?string
    {
        $values = $this->remembered ?? $this->load();

        return \array_key_exists($key, $values) ? $values[$key] : $default;
    }

    /**
     * Whether the table has the name (a default is given only for one it does not have).
     */
    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->remembered ?? $this->load());
    }

    /**
     * Keeps a value under a name, in the place of what was there.
     *
     * @param string|null $value Null empties the setting: the table keeps '' and get() gives null for the rest of
     *                           this request (the test automation reports an emptied setting that way). From the
     *                           next request on it is ''
     */
    #[LegacyName('ConfigboxCommerce2Settings::set')]
    public function set(string $key, ?string $value): void
    {
        $before = $this->remembered ?? $this->load();
        $had = \array_key_exists($key, $before);
        $previous = $had ? $before[$key] : null;

        $this->database->run(
            'INSERT INTO `#__cbx_commerce2_sysvar` (`k`, `v`) VALUES (:key, :value) ON DUPLICATE KEY UPDATE `v` = VALUES(`v`)',
            ['key' => $key, 'value' => (string) $value]
        );

        // The table was read above, if it was not yet: the new value goes with what is remembered
        $this->remembered[$key] = $value;

        // Compared as the table keeps them: an emptied setting is '' there, whatever this request reads
        if (!$had || (string) $previous !== (string) $value) {
            Observers::triggerEvent(self::EVENT_CHANGED, [$key, $previous, $value]);
        }
    }

    /**
     * Makes the next question read the table again: after something else changed it.
     */
    #[LegacyName('ConfigboxCommerce2Settings::flushCache')]
    public function forget(): void
    {
        $this->remembered = null;
    }

    /**
     * Runs a piece of work while the settings answer with other values, and nothing is stored: the reference
     * pages describe a store with Commerce on, whatever this one is set to. What was remembered before is back
     * afterwards, also when the work fails.
     *
     * @template T
     * @param array<array-key, string|null> $values Name => value, in the place of what the table has
     * @param callable(): T $work
     * @return T What the work returns
     */
    public function pretend(array $values, callable $work): mixed
    {
        $before = $this->remembered ?? $this->load();
        // Not array_merge(): it would number a name of digits only anew
        $this->remembered = array_replace($before, $values);

        try {
            return $work();
        } finally {
            $this->remembered = $before;
        }
    }

    /**
     * @return array<array-key, string|null>
     */
    protected function load(): array
    {
        $this->remembered = [];

        if (!$this->schema->hasTable('#__cbx_commerce2_sysvar')) {
            return $this->remembered;
        }

        foreach ($this->database->getRows('SELECT `k`, `v` FROM `#__cbx_commerce2_sysvar`') as $row) {
            $this->remembered[(string) $row['k']] = $row['v'];
        }

        return $this->remembered;
    }
}
