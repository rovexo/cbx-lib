<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Throwable;

/**
 * What a check sends to the licence server: the installation (a proof of the key, never the key; its identity
 * and address; the versions), why it asks, the issue time of the token it has, and a nonce the answer must
 * carry.
 */
class CheckRequest
{
    public function __construct(protected InstallationIdentity $identity, protected LicenceVariables $variables, protected LicenceHost $host)
    {
    }

    /**
     * @param string $trigger daily | manual | nudge | key_changed | install
     * @return array{schema: int, install: array<string, string>, trigger: string, lastIat: int, nonce: string}
     */
    public function make(string $trigger, string $nonce): array
    {
        $identity = $this->identity->get();

        return [
            'schema' => 1,
            'install' => [
                'proof' => $identity['proof'],
                'identity' => $identity['identity'],
                'siteUrl' => $identity['siteUrl'],
                'platform' => $this->host->getPlatformName(),
                'platformVersion' => $this->safely(fn (): string => $this->host->getPlatformVersion()),
                'cbxVersion' => $this->safely(fn (): string => $this->host->getComponentVersion()),
                'engineVersion' => $this->safely(fn (): string => $this->getEngineVersion()),
                'phpVersion' => $this->host->getPhpVersion(),
                'ioncubeLoader' => $this->host->getIonCubeVersion(),
            ],
            'trigger' => $trigger,
            'lastIat' => (int) $this->variables->get(LicenceVariables::ENTITLEMENT_IAT),
            'nonce' => $nonce,
        ];
    }

    /**
     * @return string The engine version this component runs (helpers/ENGINE_VERSION), '' without the file
     */
    public function getEngineVersion(): string
    {
        $file = $this->host->getComponentDir() . '/helpers/ENGINE_VERSION';

        if (!\is_file($file)) {
            return '';
        }

        $lines = \file($file, FILE_IGNORE_NEW_LINES);

        return \trim(\is_array($lines) ? ($lines[0] ?? '') : '');
    }

    /**
     * @param callable(): string $read
     * @return string '' when it throws
     */
    protected function safely(callable $read): string
    {
        try {
            return $read();
        } catch (Throwable) {
            return '';
        }
    }
}
