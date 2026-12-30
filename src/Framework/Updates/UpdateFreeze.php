<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use Exception;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Throwable;

/**
 * The stop after a failed update script.
 *
 * A script has no transaction. When one fails, the schema is somewhere between two versions, and running the
 * next scripts on top of that is how real damage is done. So a failure sets a flag (the system variable
 * `failed_update_detected`), and while it is set no update runs - on no request and from no console command.
 * What failed and why is kept beside it (`failed_update_script`, `failed_update_error`), so that the stop can
 * explain itself.
 *
 * Clearing it is a person's decision, after looking at what happened: the console command
 * `configbox:migrate:unblock`. Nothing clears it by itself.
 */
class UpdateFreeze
{
    /** The system variable that says '1' while the stop is on */
    public const VARIABLE = 'failed_update_detected';

    public function __construct(
        protected SystemVariables $variables,
        protected SystemVariablesTable $table,
        protected UpdateTracks $tracks,
    ) {
    }

    public function isFrozen(): bool
    {
        return $this->variables->get(self::VARIABLE) === '1';
    }

    /**
     * @return string|null The script that failed; '' after the stop was cleared, null when none ever failed
     */
    public function getFailedScript(): ?string
    {
        return $this->variables->get('failed_update_script');
    }

    /**
     * @return string|null What the script failed with (class, message, file and line)
     */
    public function getFailedError(): ?string
    {
        return $this->variables->get('failed_update_error');
    }

    /**
     * Stops all updates from now on and keeps what failed.
     *
     * @param string|null $script The script that was running; null when the failure was outside one
     */
    public function freeze(?string $script, Throwable $failure): void
    {
        $this->variables->set('failed_update_detected', '1');

        // WHICH script failed and why: without it the operator sees "updates are frozen" and has to match
        // timestamps by hand
        $this->variables->set('failed_update_script', $script ?? '');
        $this->variables->set('failed_update_error', \get_class($failure) . ': ' . $failure->getMessage() . ' in ' . $failure->getFile() . ':' . $failure->getLine());

        KLog::log(
            'Update script "' . ($script ?? 'unknown') . '" FAILED: ' . \get_class($failure) . ': ' . $failure->getMessage()
            . ' in file ' . $failure->getFile() . ':' . $failure->getLine() . "\n\nTrace:\n" . $failure->getTraceAsString(),
            'upgrade_errors'
        );
    }

    /**
     * Clears the stop, and can say that a series is at a version.
     *
     * Setting a version is the way out for a script that cannot be made to pass (its change was made by hand, or
     * does not apply to this installation): that script and every one below it then count as applied. It SKIPS
     * them - they never run. Only for somebody who knows that the schema already is what the script would have
     * made it.
     *
     * @param bool $clearFreeze Clear the flag and what was kept about the failure
     * @param string|null $setVersion The version to set the series to; null leaves it alone
     * @param string $track 'core' or 'customization': which series $setVersion is for
     * @throws Exception When $setVersion is no version (digits with dots between them)
     */
    #[LegacyName('ConfigboxUpdateHelper::unblockUpdates')]
    public function unblock(bool $clearFreeze = true, ?string $setVersion = null, string $track = UpdateTracks::CORE): UnblockResult
    {
        $this->table->ensure();

        $key = $this->tracks->get($track)->versionKey;

        $wasFrozen = $this->isFrozen();
        $failedScript = $this->getFailedScript();
        $failedError = $this->getFailedError();
        $previousVersion = $this->variables->get($key);

        if ($setVersion !== null) {
            // A typing mistake must not turn the installation's version into nonsense, which would run every script
            // again or skip all of them
            if (\preg_match('/^[0-9]+(\.[0-9]+)*$/', $setVersion) !== 1) {
                throw new Exception('"' . $setVersion . '" is not a valid version string (expected digits separated by dots, e.g. 3.6.3).');
            }

            $this->variables->set($key, $setVersion);

            KLog::log('Operator set ' . $key . ' from "' . $previousVersion . '" to "' . $setVersion . '" via the unblock command.', 'upgrade_errors');
        }

        if ($clearFreeze) {
            $this->variables->set('failed_update_detected', '0');
            $this->variables->set('failed_update_script', '');
            $this->variables->set('failed_update_error', '');
            KLog::log('Operator cleared the failed-update freeze via the unblock command.', 'upgrade_errors');
        }

        return new UnblockResult($wasFrozen, $failedScript, $failedError, $previousVersion, $setVersion);
    }
}
