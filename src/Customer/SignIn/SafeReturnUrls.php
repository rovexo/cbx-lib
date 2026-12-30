<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\SignIn;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Addresses a customer may be sent back to after signing in: only this site's.
 *
 * The result becomes a redirect target right after somebody typed a password. An address of another site
 * there would be an open redirect: a link that looks like the shop's own sign-in and lands the customer on
 * somebody else's page.
 *
 * A store replaces this class with `CbxCustom\Customer\SignIn\SafeReturnUrls`.
 */
class SafeReturnUrls
{
    public function __construct(protected Urls $urls)
    {
    }

    /**
     * The address of this site that $candidate names, in full - or '' when it names another site or nothing
     * usable.
     *
     * Accepted:
     *  - an absolute http(s) address whose scheme, host and port are this site's
     *  - a path from the root ("/en/cart.html") - but never "//host" or "/\host", which browsers read as
     *    another host
     *  - a link before routing ("index.php?option=..."), which is routed here
     * Refused: everything else, "javascript:" and the like included, and anything with a control character or a
     * backslash.
     */
    #[LegacyName('ConfigboxLoginHelper::toSafeReturnUrl')]
    public function toSafe(string $candidate): string
    {
        $candidate = \trim($candidate);

        if ($candidate === '' || \preg_match('/[\x00-\x1f\x7f\\\\]/', $candidate) === 1) {
            return '';
        }

        $origin = $this->getSiteOrigin();

        if ($origin === '') {
            return '';
        }

        if (\strpos($candidate, 'index.php?') === 0) {
            $candidate = $this->urls->getRoute($candidate, false);

            if ($candidate === '') {
                return '';
            }
        }

        if (\preg_match('#^https?://#i', $candidate) === 1) {
            // Same scheme, host and port - the slash after the origin keeps "shop.example.com.evil.test" out
            $sameSite = (\strcasecmp($candidate, $origin) === 0 || \stripos($candidate, $origin . '/') === 0 || \stripos($candidate, $origin . '?') === 0);

            return $sameSite ? $candidate : '';
        }

        if ($candidate[0] === '/' && (\strlen($candidate) === 1 || ($candidate[1] !== '/' && $candidate[1] !== '\\'))) {
            return $origin . $candidate;
        }

        return '';
    }

    /**
     * @return string scheme://host[:port] of the storefront, '' when unknown
     */
    #[LegacyName('ConfigboxLoginHelper::getSiteOrigin')]
    public function getSiteOrigin(): string
    {
        return (\preg_match('#^(https?://[^/?\#]+)#i', $this->urls->getUrlBase(), $match) === 1) ? $match[1] : '';
    }
}
