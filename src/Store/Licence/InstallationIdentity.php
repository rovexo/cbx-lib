<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * This installation as the licence server knows it: a proof of the licence key (never the key), and an identity
 * bound to the address.
 *
 * The same construction as the vendor relay's install identity with its own prefix, so a hub record can never
 * be replayed at the licence server. The key itself leaves this class only as its last four characters.
 */
class InstallationIdentity
{
    /** @var array{identity: string, proof: string, siteUrl: string}|null */
    protected ?array $identity = null;

    public function __construct(protected Database $database, protected InstallationAddress $address)
    {
    }

    /**
     * @return array{identity: string, proof: string, siteUrl: string}
     */
    #[LegacyName('ConfigboxLicense::getIdentity')]
    public function get(): array
    {
        if ($this->identity !== null) {
            return $this->identity;
        }

        $key = $this->getLicenceKey();
        $siteUrl = $this->address->getSiteUrl();

        $proof = ($key !== '') ? \hash('sha256', 'cbx-licence-proof|v1|' . $key) : '';
        $identity = ($proof !== '')
            ? 'cbx-' . \substr(\hash('sha256', $proof . '|' . $siteUrl), 0, 40)
            : 'site-' . \substr(\hash('sha256', $siteUrl), 0, 40);

        return $this->identity = [
            'identity' => $identity,
            'proof' => $proof,
            'siteUrl' => $siteUrl,
        ];
    }

    /**
     * @return bool Whether a licence key is entered (read from the store's settings each time)
     */
    public function hasKey(): bool
    {
        return $this->getLicenceKey() !== '';
    }

    /**
     * @return string The key's last four characters, for the licence screen; '' without a key
     */
    #[LegacyName('ConfigboxLicense::getKeyEnding')]
    public function getKeyEnding(): string
    {
        $key = $this->getLicenceKey();

        return ($key !== '') ? \substr($key, -4) : '';
    }

    /**
     * Forgets the identity: the next question works it out again (after a key or an address changed).
     */
    public function forget(): void
    {
        $this->identity = null;
    }

    /**
     * @return string The stored licence key, upper-case, or ''
     */
    protected function getLicenceKey(): string
    {
        return \strtoupper(\trim((string) $this->database->getValue('SELECT `product_key` FROM `#__cbx_config` LIMIT 1')));
    }
}
