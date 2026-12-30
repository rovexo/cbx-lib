<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;

/**
 * Says what update work is outstanding, WITHOUT applying anything.
 *
 * The component keeps its own version (a system variable). The host's own status - Joomla's extension version,
 * Magento's `setup:db:status` - therefore says "up to date" while scripts of the component are outstanding, and
 * the first sign is an error on a product page once the code expects a table the database does not have. This is
 * the check that shows that state; the console has it as `configbox:migrate --status`.
 *
 * It only reads: no lock is taken and no script runs, so it can be asked at any time, also while updates are
 * stopped.
 */
class UpdateStatus
{
    public function __construct(
        protected SystemVariablesTable $table,
        protected UpdateTracks $tracks,
        protected UpdateScripts $scripts,
        protected SystemVariables $variables,
        protected FreshInstall $freshInstall,
        protected UpdateFreeze $freeze,
        protected UpdateLock $lock,
    ) {
    }

    #[LegacyName('ConfigboxUpdateHelper::getPendingUpdates')]
    public function get(): PendingUpdates
    {
        $this->table->ensure();

        $core = $this->tracks->getCore();
        $customization = $this->tracks->getCustomization();

        $pendingCore = $this->scripts->getPending($core->directory, $core->versionKey);
        $pendingCustomization = $this->scripts->getPending($customization->directory, $customization->versionKey);

        // The newest script the component ships: what the installed version is once everything has run
        $coreVersions = $this->scripts->getVersions($core->directory);

        return new PendingUpdates(
            $this->variables->get($core->versionKey),
            ($coreVersions !== []) ? $coreVersions[\count($coreVersions) - 1] : null,
            self::toVersions($pendingCore),
            $this->variables->get($customization->versionKey),
            self::toVersions($pendingCustomization),
            $this->freshInstall->isPossible(),
            $this->freeze->isFrozen(),
            $this->freeze->getFailedScript(),
            $this->freeze->getFailedError(),
            $this->lock->isHeld(),
        );
    }

    /**
     * @param list<string> $files
     * @return list<string> The scripts' versions: their file names without `.php`
     */
    protected static function toVersions(array $files): array
    {
        return \array_map(static fn (string $file): string => \basename($file, '.php'), $files);
    }
}
