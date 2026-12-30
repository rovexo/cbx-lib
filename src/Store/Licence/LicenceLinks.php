<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KLink;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The links around the licence: the client portal's, as the entitlement names them (the installation never
 * builds website URLs itself, spec §7.3), whether a preview can still be started, and the licence screen.
 */
class LicenceLinks
{
    /** Where a CBX 4 licence is to be had, when the token names no client-portal link */
    public const WEBSITE_URL = 'https://www.cbx-configurator.com';

    /** How long a preview runs, in days */
    public const PREVIEW_DAYS = 28;

    public function __construct(protected StoredEntitlement $stored, protected LicenceVariables $variables, protected TokenVerifier $verifier)
    {
    }

    /**
     * A link of the client portal, as the entitlement names it.
     *
     * @param string $addon '' for the licence overview
     * @param string $kind  portal | order | preview
     * @return string '' when the entitlement has none, or what it names is no http(s) address
     */
    #[LegacyName('ConfigboxLicense::getOrderUrl')]
    public function getOrderUrl(string $addon, string $kind = 'order'): string
    {
        $entitlement = $this->stored->get();

        // A paused or refused token still carries the links the customer needs to fix it
        $source = ($entitlement === null) ? $this->verifier->peek((string) $this->variables->get(LicenceVariables::ENTITLEMENT)) : $entitlement;
        $links = Claims::at($source, 'links');

        if (!\is_array($links) || empty($links[$kind])) {
            return '';
        }

        $url = \str_replace('{addon}', \rawurlencode($addon), Claims::text($links[$kind]));

        return (\preg_match('#^https?://#i', $url) === 1) ? $url : '';
    }

    /**
     * @return bool Whether a preview of the add-on can still be started (once per add-on per licence)
     */
    #[LegacyName('ConfigboxLicense::canPreview')]
    public function canPreview(string $addon): bool
    {
        $available = Claims::at($this->stored->get(), 'previews', 'available');

        return !empty($available) && \is_array($available) && \in_array($addon, $available, true);
    }

    /**
     * @return string The link to the licence screen of the back office
     */
    #[LegacyName('ConfigboxLicense::getLicenceScreenLink')]
    public function getLicenceScreenLink(): string
    {
        return Claims::text(KLink::getRoute('index.php?option=com_configbox&controller=adminlicense', false));
    }
}
