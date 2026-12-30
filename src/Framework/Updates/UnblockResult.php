<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

/**
 * What unblocking found and did: the state before, and the version a series was set to.
 */
class UnblockResult
{
    public function __construct(
        public readonly bool $wasFrozen,
        public readonly ?string $failedScript,
        public readonly ?string $failedError,
        public readonly ?string $previousVersion,
        public readonly ?string $newVersion,
    ) {
    }

    /**
     * @return array{was_frozen: bool, failed_script: string|null, failed_error: string|null, previous_version: string|null, new_version: string|null}
     *         The record the old method gave
     */
    public function toRecord(): array
    {
        return [
            'was_frozen' => $this->wasFrozen,
            'failed_script' => $this->failedScript,
            'failed_error' => $this->failedError,
            'previous_version' => $this->previousVersion,
            'new_version' => $this->newVersion,
        ];
    }
}
