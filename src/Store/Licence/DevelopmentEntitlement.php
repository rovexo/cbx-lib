<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The development entitlement: a full one from the local mock (build/licence-mock) - all three add-ons,
 * complimentary. Development hosts only. It switches enforcement on for the site, so its gates behave as in
 * production. build/ never ships, so a released installation has no mock.
 */
class DevelopmentEntitlement
{
    public function __construct(
        protected InstallationAddress $address,
        protected DevelopmentHosts $developmentHosts,
        protected LicenceVariables $variables,
        protected LicenceHost $host,
        protected LicenceMemory $memory,
        protected LicenceCheck $check
    ) {
    }

    /**
     * Installs the development entitlement.
     *
     * The one console command that binds the licence to the host it is given (HTTP_HOST or --live-site): a slot
     * copied from another site starts out with that site's recorded address.
     *
     * @param array<array-key, mixed> $mockState Optional state for the mock (see build/licence-mock/server.php)
     * @return array{ok: bool, code: string, message: string}
     */
    #[LegacyName('ConfigboxLicense::installDevEntitlement')]
    public function install(array $mockState = []): array
    {
        $siteUrl = $this->address->getClaimedSiteUrl();
        $host = $this->address->getHostOf($siteUrl);

        if (!$this->developmentHosts->isDevelopmentHost($host)) {
            return CheckResult::of(false, 'NOT_A_DEVELOPMENT_HOST', 'The development entitlement installs on development hosts only (' . $host . ' is not one).');
        }

        $this->variables->set(LicenceVariables::SITE_URL, $siteUrl);

        if (!\is_file($this->host->getComponentDir() . '/build/licence-mock/server.php')) {
            return CheckResult::of(false, 'NO_MOCK', 'The development licence mock is not part of this installation (build/licence-mock/).');
        }

        $this->variables->set(LicenceVariables::SERVER_URL, LicenceServer::SELF);
        $this->variables->set(LicenceVariables::DEV_MODE, '1');
        $this->memory->forget();

        $this->writeMockState($mockState ?: $this->getDefaultMockState());

        return $this->check->checkNow('install');
    }

    /**
     * Switches the development entitlement off again: the mock, the development mode and the token go. The site
     * then checks with the production server (LicenceServer::DEFAULT_URL) like any other.
     */
    #[LegacyName('ConfigboxLicense::removeDevEntitlement')]
    public function remove(): void
    {
        foreach ([
            LicenceVariables::SERVER_URL, LicenceVariables::DEV_MODE, LicenceVariables::ENTITLEMENT, LicenceVariables::ENTITLEMENT_IAT,
            LicenceVariables::CHECKED_ON, LicenceVariables::LAST_ERROR, LicenceVariables::LAST_SUCCESS, LicenceVariables::LAST_ATTEMPT,
            LicenceVariables::FIRST_FAILURE, LicenceVariables::REFRESH_HINT,
        ] as $variable) {
            $this->variables->set($variable, '');
        }

        $this->memory->forget();
    }

    /**
     * What the mock answers by default: every add-on, complimentary, for a year; a long `exp` so an idle
     * development site does not pause its add-ons.
     *
     * @return array{addons: list<array{id: string, source: string}>, previews: array{available: list<string>, used: list<string>}, licence: array{status: string, renews: bool}, expSeconds: int}
     */
    #[LegacyName('ConfigboxLicense::getDefaultMockState')]
    public function getDefaultMockState(): array
    {
        return [
            'addons' => [
                ['id' => 'portal', 'source' => 'complimentary'],
                ['id' => 'ai', 'source' => 'complimentary'],
                ['id' => 'bom', 'source' => 'complimentary'],
            ],
            'previews' => ['available' => [], 'used' => []],
            'licence' => ['status' => 'active', 'renews' => true],
            'expSeconds' => 365 * 86400,
        ];
    }

    /**
     * @return string The mock's state file (the component's data folder, per site)
     */
    #[LegacyName('ConfigboxLicense::getMockStateFile')]
    public function getMockStateFile(): string
    {
        return $this->host->getComponentDir() . '/data/licence-mock/state.json';
    }

    /**
     * @param array<array-key, mixed> $state
     */
    #[LegacyName('ConfigboxLicense::writeMockState')]
    public function writeMockState(array $state): void
    {
        $file = $this->getMockStateFile();

        if (!\is_dir(\dirname($file))) {
            \mkdir(\dirname($file), 0775, true);
        }

        \file_put_contents($file, \json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return array<array-key, mixed> What the mock was told to answer; nothing without the file
     */
    #[LegacyName('ConfigboxLicense::readMockState')]
    public function readMockState(): array
    {
        $file = $this->getMockStateFile();

        return \is_file($file) ? Claims::decode((string) \file_get_contents($file)) : [];
    }
}
