<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

/**
 * Whose preferred currency a signed-in account sees and may change: its company's, or its own
 * (AccountCurrencyPreference::stateFor()).
 */
class CurrencyPreferenceState
{
    /** The preference is the company's the account buys for */
    public const COMPANY = 'company';

    /** The preference is the account's own */
    public const ACCOUNT = 'account';

    /**
     * @param string $target COMPANY or ACCOUNT
     * @param bool $canEdit A company's preference is changed by its administrators only
     * @param int|null $currentId The preferred currency; null for the store's default
     * @param string $companyName '' for an account's own preference
     */
    public function __construct(
        public readonly string $target,
        public readonly bool $canEdit,
        public readonly ?int $currentId,
        public readonly string $companyName
    ) {
    }

    public function isCompanys(): bool
    {
        return $this->target === self::COMPANY;
    }

    /**
     * @return array{target: string, canEdit: bool, currentId: int|null, companyName: string} As the templates get it
     */
    public function toRecord(): array
    {
        return ['target' => $this->target, 'canEdit' => $this->canEdit, 'currentId' => $this->currentId, 'companyName' => $this->companyName];
    }
}
