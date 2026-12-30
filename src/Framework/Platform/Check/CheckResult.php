<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Check;

/**
 * One thing that was looked at on a host, and whether it is as the contract says.
 */
class CheckResult
{
    /**
     * @param string $contract The contract's short name (Urls); Host for the host as a whole
     * @param string $what What has to hold, as a sentence without a full stop
     * @param bool|null $passed Null when it was not looked at
     * @param string $detail What was found instead, or why it was not looked at
     */
    public function __construct(
        public readonly string $contract,
        public readonly string $what,
        public readonly ?bool $passed,
        public readonly string $detail = ''
    ) {
    }

    public function hasFailed(): bool
    {
        return $this->passed === false;
    }
}
