<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberRoles;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Customer\Companies\CompanyMemory;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The preferred currency of a signed-in account, as the customer area and the partner area show and change it: the
 * "Currency" card and the tile on the overview that leads to it.
 *
 * Somebody who buys for a company sees the company's preferred currency, and changes it as one of its
 * administrators; everybody else has a preference of their own.
 */
class AccountCurrencyPreference
{
    public function __construct(
        protected CurrencyPreferences $preferences,
        protected CurrencyChoices $choices,
        protected CurrencyRepository $currencies,
        protected CurrencyContext $context,
        protected Parties $parties,
        protected Companies $companies,
        protected CompanyMemory $companyMemory,
        protected Memberships $memberships,
        protected Database $database,
    ) {
    }

    /**
     * What the "Currency" card shows for a signed-in account: the company's preferred currency for somebody who
     * buys for a company (changeable by its administrators), the account's own otherwise.
     *
     * @param int $cbUserId #__cbx_users id
     */
    #[LegacyName('ConfigboxDocumentCurrency::getPreferenceState')]
    public function stateFor(int $cbUserId): CurrencyPreferenceState
    {
        $company = Row::of($this->companies->getOfCustomer($cbUserId));

        if ($company !== null) {
            $partyId = (int) $this->parties->getIdOfCustomer($cbUserId, false);
            $membership = Row::of($this->memberships->getOf($partyId));

            return new CurrencyPreferenceState(
                CurrencyPreferenceState::COMPANY,
                $membership !== null && $membership->raw('role') === MemberRoles::ADMIN,
                $company->int('preferred_currency_id') ?: null,
                $company->string('company_name')
            );
        }

        $own = (int) $this->database->getValue('SELECT `preferred_currency_id` FROM `#__cbx_users` WHERE `id` = :id', ['id' => $cbUserId]);

        return new CurrencyPreferenceState(CurrencyPreferenceState::ACCOUNT, true, $own ?: null, '');
    }

    /**
     * The preferred currency as the overview of the customer and the partner area shows it - a tile that leads to
     * the "Currency" card, so the choice is not overlooked.
     *
     * @param int $cbUserId #__cbx_users id
     * @return CurrencyPreferenceTile|null Null where the store has only one currency (there is no card then)
     */
    #[LegacyName('ConfigboxDocumentCurrency::getTileState')]
    public function tileFor(int $cbUserId): ?CurrencyPreferenceTile
    {
        if (!$this->choices->storeHasChoice()) {
            return null;
        }

        $state = $this->stateFor($cbUserId);
        // A preferred currency the store has disabled since is still named: the card says what is stored
        $currency = ($state->currentId !== null) ? $this->currencies->find($state->currentId) : null;
        $code = ($currency !== null) ? $currency->code : $this->choices->defaultCode();
        $shown = $currency ?? $this->currencies->find($code);

        return new CurrencyPreferenceTile(
            $code,
            ($shown !== null) ? $this->choices->describe($shown->id) : $code,
            $currency === null,
            $state->canEdit,
            $state->isCompanys()
        );
    }

    /**
     * Saves the preferred currency from the "Currency" card - the company's (administrators only) or the account's
     * own - and shows it in the storefront from now on.
     *
     * @param int $cbUserId #__cbx_users id
     * @param int|float|string|null $value An enabled currency's id or ISO code; nothing for the store's default
     * @throws KenedoValidationException For a currency that is not enabled, and for a company's preference changed
     *                                   by somebody who is not one of its administrators
     */
    #[LegacyName('ConfigboxDocumentCurrency::savePreference')]
    public function save(int $cbUserId, int|float|string|null $value): void
    {
        $state = $this->stateFor($cbUserId);
        $currencyId = $this->preferences->normalize($value);

        if ($state->isCompanys()) {
            if (!$state->canEdit) {
                throw new KenedoValidationException(
                    KText::_('CURRENCY_PREFERRED_ADMIN_ONLY', 'Only an administrator of your company account can change its currency.')
                );
            }

            $company = Row::of($this->companies->getOfCustomer($cbUserId)) ?? new Row([]);
            $this->database->run(
                'UPDATE `#__cbx_company` SET `preferred_currency_id` = :cid WHERE `id` = :id',
                ['cid' => $currencyId, 'id' => $company->int('id')]
            );
            $this->companyMemory->forget();
        } else {
            $this->database->run(
                'UPDATE `#__cbx_users` SET `preferred_currency_id` = :cid WHERE `id` = :id',
                ['cid' => $currencyId, 'id' => $cbUserId]
            );
        }

        $this->context->applyPreferred($cbUserId);
    }
}
