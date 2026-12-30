<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store;

use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Store\Licence\LicenceVariables;
use Throwable;

/**
 * The address the shop runs under, for work without a request: a scheduled job sends e-mails with links and has nobody
 * whose browser tells the address. It is what the owner entered in the settings. Without that it is the address of the
 * last visit, where it belongs to the domain of the website in Store information; else that website.
 *
 * A visit alone is not trusted against the website: whoever sends a request under a made-up host name would otherwise
 * decide where the links in e-mails lead.
 *
 * Only Joomla asks: WordPress and Magento keep their address themselves. A store replaces this class with
 * `CbxCustom\Store\SiteAddress`.
 */
class SiteAddress
{
    /** The setting, a column of the settings' record */
    public const SETTING = 'site_address';

    protected ?string $entered = null;

    /** @var array<string, true> The tables that are there. One that is not is looked for again: an installation makes them */
    protected array $tables = [];

    public function __construct(protected Database $database, protected LicenceVariables $variables, protected SchemaReader $schema)
    {
    }

    /**
     * @return string https://host[/path] without a slash at the end; '' when nothing is known yet
     */
    public function get(): string
    {
        $entered = $this->getEntered();

        return ($entered !== '') ? $entered : $this->getWithoutSetting();
    }

    /**
     * @return string What applies while the setting is empty; '' when nothing is known yet
     */
    public function getWithoutSetting(): string
    {
        $recorded = $this->getRecorded();
        $website = $this->getWebsite();

        if ($website === '' || ($recorded !== '' && $this->belongTogether($recorded, $website))) {
            return $recorded;
        }

        return $website;
    }

    /**
     * @return string The address in the settings, '' without one
     */
    public function getEntered(): string
    {
        if ($this->entered === null) {
            if (!$this->hasTable('#__cbx_config')) {
                return '';
            }

            try {
                // The whole record: during the update to the version that brings the column, naming it would be an error in the log
                $settings = $this->database->getRow('SELECT * FROM `#__cbx_config` LIMIT 1');
                $entered = $settings[self::SETTING] ?? '';
                $this->entered = \is_scalar($entered) ? $this->normalize((string) $entered) : '';
            } catch (Throwable) {
                $this->entered = '';
            }
        }

        return $this->entered;
    }

    /**
     * @return string The address of the last visit, '' before the first one
     */
    public function getRecorded(): string
    {
        if (!$this->hasTable('#__cbx_system_vars')) {
            return '';
        }

        try {
            return $this->normalize((string) $this->variables->get(LicenceVariables::SITE_URL));
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * @return string The website in Store information as a full address, '' without a usable one
     */
    protected function getWebsite(): string
    {
        if (!$this->hasTable('#__cbx_shopdata')) {
            return '';
        }

        try {
            $website = $this->normalize((string) $this->database->getValue('SELECT `shopwebsite` FROM `#__cbx_shopdata` LIMIT 1'));
        } catch (Throwable) {
            return '';
        }

        if ($website !== '' && \preg_match('#^[a-z][a-z0-9+.-]*:#i', $website) !== 1) {
            $website = 'https://' . $website;
        }

        return $this->isValid($website) ? $website : '';
    }

    /**
     * The address is asked for while the component is being installed, before its tables are there. Asked first, because
     * a statement that fails goes to the log.
     */
    protected function hasTable(string $table): bool
    {
        if (!isset($this->tables[$table])) {
            try {
                if (!$this->schema->hasTable($table)) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }

            $this->tables[$table] = true;
        }

        return true;
    }

    /**
     * @return bool Whether one host is the other or lies under it (shop.example.com and www.example.com)
     */
    protected function belongTogether(string $one, string $other): bool
    {
        $one = $this->getDomain($one);
        $other = $this->getDomain($other);

        return $one !== '' && $other !== '' && ($one === $other || \str_ends_with($one, '.' . $other) || \str_ends_with($other, '.' . $one));
    }

    protected function getDomain(string $address): string
    {
        $host = \parse_url($address, PHP_URL_HOST);

        return \is_string($host) ? (string) \preg_replace('#^www\.#', '', \strtolower($host)) : '';
    }

    /**
     * Forgets what was read: the settings were stored.
     */
    public function forget(): void
    {
        $this->entered = null;
    }

    public function normalize(string $address): string
    {
        return \rtrim(\trim($address), '/');
    }

    /**
     * @return bool Whether links can start with it: a full http(s) address without a login, a query or a fragment
     */
    public function isValid(string $address): bool
    {
        $address = $this->normalize($address);
        $parts = \parse_url($address);

        return \is_array($parts)
            && \in_array(\strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && \preg_match('/[\s?#]/', $address) !== 1;
    }
}
