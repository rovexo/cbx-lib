<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Which host names are development hosts: allowed for every licence key without being listed (spec §7.8,
 * decision D10), and the only ones the development mock answers on.
 *
 * A store replaces this class with `CbxCustom\Store\Licence\DevelopmentHosts`; the licence server and the
 * encoded engine keep their own lists.
 */
class DevelopmentHosts
{
    /** @var list<string> */
    public const HOSTS = ['localhost', '127.0.0.1', '[::1]', '::1'];

    /** @var list<string> A host that ends with one of these and has something before it */
    public const SUFFIXES = ['.localhost', '.local', '.test', '.example', '.invalid', '.ddev.site', '.lndo.site'];

    /**
     * @return bool Whether the host is a development host
     */
    #[LegacyName('ConfigboxLicense::isDevelopmentHost')]
    public function isDevelopmentHost(string $host): bool
    {
        $host = \strtolower(\trim($host));

        if ($host === '') {
            return false;
        }

        if (\in_array($host, static::HOSTS, true)) {
            return true;
        }

        foreach (static::SUFFIXES as $suffix) {
            if (\substr($host, -\strlen($suffix)) === $suffix && \strlen($host) > \strlen($suffix)) {
                return true;
            }
        }

        return false;
    }
}
