<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The address this request's URLs start with: scheme://host[:port].
 *
 * The cache keeps data that holds the site's address once per address the site answers on (Cache::set()).
 * Before it did, such data was kept with PLACEHOLDER in the place of the origin and the origin was put back
 * on every read; nothing is replaced any more, the constant stays for code that names it.
 */
class UrlOrigin
{
    /**
     * Stood for the site's scheme, host and port in cached data.
     *
     * @deprecated Nothing is replaced any more
     */
    public const PLACEHOLDER = '{cbx-url-origin}';

    /**
     * @return string scheme://host[:port] of the platform's base URL; '' when there is none (a console run
     *                without a site address)
     */
    #[LegacyName('ConfigboxCacheHelper::getUrlOrigin')]
    public function get(): string
    {
        $base = KenedoPlatform::p()->getUrlBase();
        $parts = \parse_url(\is_string($base) ? $base : '');

        if (!\is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
