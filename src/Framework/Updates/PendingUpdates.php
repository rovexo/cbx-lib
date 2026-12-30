<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

/**
 * What update work is outstanding on an installation, as UpdateStatus::get() found it.
 */
class PendingUpdates
{
    /**
     * @param string|null $installedVersion The version the component's series has reached; null when it never ran
     * @param string|null $latestAvailableVersion The newest script the component ships; null without any
     * @param list<string> $pendingCore Versions of the component's scripts that have not run, oldest first
     * @param string|null $installedCustomizationVersion The same for the store's series
     * @param list<string> $pendingCustomization
     * @param bool $freshInstall Whether the database is empty of the component, so that it gets the baseline
     * @param bool $frozen Whether a failed script stops all updates until an administrator clears it
     * @param string|null $failedScript The script that failed; '' or null when none did
     * @param string|null $failedError What it failed with
     * @param bool $lockHeld Whether some process is applying updates right now
     */
    public function __construct(
        public readonly ?string $installedVersion,
        public readonly ?string $latestAvailableVersion,
        public readonly array $pendingCore,
        public readonly ?string $installedCustomizationVersion,
        public readonly array $pendingCustomization,
        public readonly bool $freshInstall,
        public readonly bool $frozen,
        public readonly ?string $failedScript,
        public readonly ?string $failedError,
        public readonly bool $lockHeld,
    ) {
    }

    public function isUpToDate(): bool
    {
        return !$this->freshInstall && $this->pendingCore === [] && $this->pendingCustomization === [];
    }

    /**
     * @return array{installed_version: string|null, latest_available_version: string|null, pending_core: list<string>, installed_customization_version: string|null, pending_customization: list<string>, fresh_install: bool, frozen: bool, failed_script: string|null, failed_error: string|null, lock_held: bool}
     *         The record the old method gave
     */
    public function toRecord(): array
    {
        return [
            'installed_version' => $this->installedVersion,
            'latest_available_version' => $this->latestAvailableVersion,
            'pending_core' => $this->pendingCore,
            'installed_customization_version' => $this->installedCustomizationVersion,
            'pending_customization' => $this->pendingCustomization,
            'fresh_install' => $this->freshInstall,
            'frozen' => $this->frozen,
            'failed_script' => $this->failedScript,
            'failed_error' => $this->failedError,
            'lock_held' => $this->lockHeld,
        ];
    }
}
