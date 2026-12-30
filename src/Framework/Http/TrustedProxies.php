<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use CbSettings;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * The reverse proxies the store trusts (Settings > "Trusted proxies"): only what one of them says about the visitor's
 * address is believed (ClientAddress). Addresses and networks in CIDR notation, IPv4 or IPv6.
 *
 * The store's list is read once and remembered for the request.
 */
class TrustedProxies
{
    /** @var list<string>|null The store's list; null until read */
    protected ?array $proxies = null;

    /** Whether the list is being read right now */
    protected bool $reading = false;

    /**
     * The store's own list. Without one (the default) no forwarded header is believed at all - the safe choice for a
     * shop that is reached directly.
     *
     * @return list<string> Addresses and CIDR ranges; what is neither was dropped
     */
    #[LegacyName('ConfigboxLocationHelper::getTrustedProxies')]
    public function get(): array
    {
        if ($this->proxies !== null) {
            return $this->proxies;
        }

        // Reading the settings can ask for the address again (a log entry about a failure carries it)
        if ($this->reading) {
            return [];
        }

        $this->reading = true;

        try {
            $value = CbSettings::getInstance()->get('trusted_proxies', '');
            $this->proxies = $this->parse(\is_scalar($value) ? (string) $value : '');
        } catch (Throwable $e) {
            $this->proxies = [];
        }

        $this->reading = false;

        return $this->proxies;
    }

    /**
     * Takes a list as the setting holds it apart.
     *
     * @param string $value Addresses and CIDR ranges, one a line or separated by commas, semicolons or blanks
     * @return list<string> The entries that are an address, or an address with a prefix length
     */
    #[LegacyName('ConfigboxLocationHelper::parseProxyList')]
    public function parse(string $value): array
    {
        $entries = \preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        $valid = [];

        foreach (($entries !== false) ? $entries : [] as $entry) {
            $parts = \explode('/', $entry, 2);

            if (\filter_var($parts[0], FILTER_VALIDATE_IP) === false) {
                continue;
            }

            if (isset($parts[1]) && !\ctype_digit($parts[1])) {
                continue;
            }

            $valid[] = $entry;
        }

        return $valid;
    }

    /**
     * Whether an address is one of a list of proxies, or in one of its networks.
     *
     * @param array<array-key, mixed> $proxies Addresses and CIDR ranges (get(), parse())
     */
    #[LegacyName('ConfigboxLocationHelper::isTrustedProxy')]
    public function isTrusted(string $address, array $proxies): bool
    {
        $packed = @\inet_pton($address);

        if ($packed === false) {
            return false;
        }

        foreach ($proxies as $proxy) {
            $parts = \explode('/', \is_scalar($proxy) ? (string) $proxy : '', 2);
            $net = @\inet_pton($parts[0]);

            // Another address family
            if ($net === false || \strlen($net) !== \strlen($packed)) {
                continue;
            }

            $bits = isset($parts[1]) ? (int) $parts[1] : \strlen($net) * 8;
            $bits = \max(0, \min($bits, \strlen($net) * 8));
            $bytes = \intdiv($bits, 8);
            $rest = $bits % 8;

            if (\substr($packed, 0, $bytes) !== \substr($net, 0, $bytes)) {
                continue;
            }

            if ($rest === 0) {
                return true;
            }

            $mask = (0xFF << (8 - $rest)) & 0xFF;

            if ((\ord($packed[$bytes]) & $mask) === (\ord($net[$bytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reads the store's list again next time. Call it after the setting changed, and between two jobs of a process
     * that lives longer than a request.
     */
    public function forget(): void
    {
        $this->proxies = null;
        $this->reading = false;
    }
}
