<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Whether this installation has what a check sends: a site address with a host, and (for any server but the
 * development mock, which needs no key) the proof of a licence key. A fresh install set up from the console has
 * neither until a web request recorded its address and a key was entered; a check then would only earn the
 * server's BAD_REQUEST and log it as a failure.
 *
 * Not ready is not a failure: a check answers this result without a request, and nothing of the stored licence
 * or the daily schedule changes.
 */
class CheckReadiness
{
    public function __construct(protected InstallationIdentity $identity, protected InstallationAddress $address, protected LicenceServer $server)
    {
    }

    /**
     * @return array{ok: bool, code: string, message: string}|null NOT_READY, or null when a check can run
     */
    #[LegacyName('ConfigboxLicense::getNotReady')]
    public function get(): ?array
    {
        $identity = $this->identity->get();
        $reasons = [];

        if ($this->address->getHostOf($identity['siteUrl']) === '') {
            $reasons[] = KText::_('LICENCE_NOT_READY_NO_SITE_URL', 'No site address recorded yet: open the site once in a browser, or run the command with --live-site (WP-CLI: --url).');
        }

        if ($identity['proof'] === '' && !$this->server->isOwnMock()) {
            $reasons[] = KText::_('LICENCE_NOT_READY_NO_KEY', 'No licence key entered: enter it on the Licence screen in the back office.');
        }

        return $reasons ? CheckResult::of(false, 'NOT_READY', \implode(' ', $reasons)) : null;
    }
}
