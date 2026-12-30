<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * The zone of the visitor's browser: configbox/timezone.js writes it into a cookie, and the session remembers
 * it, so a request without the cookie still knows it.
 *
 * It is the zone of whoever makes the request - never of somebody else a mail or a PDF is for.
 */
class BrowserZone
{
    /** The cookie configbox/timezone.js writes the browser's zone into */
    public const COOKIE_NAME = 'cbx_tz';

    /** Where the browser's zone is remembered */
    public const SESSION_KEY = 'browser_timezone';

    public const SESSION_CONTEXT = 'com_configbox';

    public function __construct(protected CurrentRequest $currentRequest, protected Session $session, protected ZoneNames $names)
    {
    }

    /**
     * @return string '' when the browser has not told us yet (and for what is not a zone)
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getBrowserZoneName')]
    public function getName(): string
    {
        $cookie = $this->getCookie();

        if ($cookie !== '' && $this->names->isValid($cookie)) {
            if ($this->session->get(self::SESSION_KEY, '', self::SESSION_CONTEXT) !== $cookie) {
                $this->session->set(self::SESSION_KEY, $cookie, self::SESSION_CONTEXT);
            }

            return $cookie;
        }

        $remembered = $this->session->get(self::SESSION_KEY, '', self::SESSION_CONTEXT);

        return (\is_string($remembered) && $this->names->isValid($remembered)) ? $remembered : '';
    }

    /**
     * @return string The cookie of the request that is being answered, '' without one
     */
    protected function getCookie(): string
    {
        $value = $this->currentRequest->get()->getVar(self::COOKIE_NAME, '', Request::FROM_COOKIE);

        return \is_scalar($value) ? (string) $value : '';
    }
}
