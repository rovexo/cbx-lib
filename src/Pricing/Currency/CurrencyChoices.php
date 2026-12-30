<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use KenedoHtml;
use KenedoModel;
use KText;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The currencies as forms offer them and texts name them: "EUR - Euro (€)".
 *
 * Forms offer the enabled currencies, in the store's order. A record that already has a currency the store has
 * disabled since keeps showing it, marked "(disabled)". Where somebody may prefer a currency, the first choice is
 * "Store default (EUR)" - and forms offer a preference only where the store has more than one currency
 * (storeHasChoice()).
 */
class CurrencyChoices implements Forgettable
{
    /** @var array<int, string>|null Every currency of the store: a list asks for them once per row */
    protected ?array $withDisabled = null;

    public function __construct(protected CurrencyRepository $currencies, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * Every currency of the store as a choice: the enabled ones in the store's order, then the disabled ones, marked
     * "(disabled)" - for telling what a record has, not for offering.
     *
     * @return array<int, string> Currency id => label
     */
    public function withDisabled(): array
    {
        return $this->withDisabled ??= $this->all() + $this->labelRecords(static fn (): bool => true);
    }

    public function forget(): void
    {
        $this->withDisabled = null;
    }

    /**
     * The enabled currencies as choices "EUR - Euro (€)", in the store's order; a currency given in $keepId that is
     * disabled is added with "(disabled)" - a document or preference that already has it shows it as it is.
     *
     * @return array<int, string> Currency id => label
     */
    #[LegacyName('ConfigboxDocumentCurrency::getChoices')]
    public function all(?int $keepId = null): array
    {
        return $this->labelRecords(static fn (int $id, bool $enabled): bool => $enabled || $id === (int) $keepId);
    }

    /**
     * @param callable(int, bool): bool $isWanted Gets the currency's id and whether it is enabled
     *
     * @return array<int, string> Currency id => label
     */
    protected function labelRecords(callable $isWanted): array
    {
        $choices = [];
        $records = KenedoModel::getModel('ConfigboxModelCurrencies')->getRecords();

        foreach (is_array($records) ? $records : [] as $record) {
            $row = new Row(get_object_vars($record));
            $id = $row->int('id');
            $enabled = ($row->int('published') === 1);

            if ($isWanted($id, $enabled)) {
                $choices[$id] = $this->label($record) . ($enabled ? '' : ' ' . KText::_('CURRENCY_DISABLED_SUFFIX', '(disabled)'));
            }
        }

        return $choices;
    }

    /**
     * A currency id as a request or an e-mail shows it - "EUR - Euro (€)" - or the value itself when the store has
     * no such currency.
     *
     * @param int|string $currencyId What a form or a stored field holds
     */
    #[LegacyName('ConfigboxDocumentCurrency::describe')]
    public function describe(int|string $currencyId): string
    {
        $currency = is_numeric($currencyId) ? $this->currencies->find((int) $currencyId) : null;

        if ($currency === null) {
            return (string) $currencyId;
        }

        return $this->all($currency->id)[$currency->id] ?? $currency->code;
    }

    /**
     * @param object $currency A Currency, or a currency's record with code, title and symbol
     * @return string "EUR - Euro (€)"; without the name where the record has none, without the symbol where it is the code
     */
    #[LegacyName('ConfigboxDocumentCurrency::label')]
    public function label(object $currency): string
    {
        $row = new Row(get_object_vars(($currency instanceof Currency) ? $currency->record : $currency));
        $code = $row->string('code');
        $title = trim($row->string('title'));
        $symbol = $row->string('symbol');

        return $code . (($title !== '') ? ' - ' . $title : '') . (($symbol !== '' && $symbol !== $code) ? ' (' . $symbol . ')' : '');
    }

    /**
     * @return string The ISO code of the currency the storefront shows when nobody prefers one
     */
    #[LegacyName('ConfigboxDocumentCurrency::getDefaultCode')]
    public function defaultCode(): string
    {
        $default = $this->currencies->getDefault() ?? $this->currencies->getBase();

        return ($default !== null) ? $default->code : '';
    }

    /**
     * Whether forms offer a preferred currency at all: only where the store has more than one enabled.
     */
    #[LegacyName('ConfigboxDocumentCurrency::storeHasChoice')]
    public function storeHasChoice(): bool
    {
        return count($this->currencies->getEnabled()) > 1;
    }

    /**
     * The property definition of a `preferred_currency_id` (company, party, shop account): the enabled currencies,
     * and "Store default" for none.
     *
     * @return array<string, mixed> As KenedoModel::getPropertyDefinitions() lists them
     */
    #[LegacyName('ConfigboxDocumentCurrency::getPreferenceProperty')]
    public function preferenceProperty(int $positionForm, string $tooltip, string $apiDescription): array
    {
        return [
            'name' => 'preferred_currency_id', 'nullable' => true,
            'label' => KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency'),
            'tooltip' => $tooltip,
            'type' => 'currencyselect',
            'emptyLabel' => $this->storeDefaultLabel(),
            'required' => 0,
            'positionForm' => $positionForm,
            'apiTitle' => 'Preferred currency',
            'apiDescription' => $apiDescription,
        ];
    }

    /**
     * A storefront `<select>` of the enabled currencies with "Store default (EUR)" first.
     *
     * @param string $name The field's name
     * @param int|null $currentId The preference as it is; a currency disabled since is offered with "(disabled)"
     * @return string HTML
     */
    #[LegacyName('ConfigboxDocumentCurrency::renderPreferenceSelect')]
    public function renderPreferenceSelect(string $name, string $cssId, ?int $currentId, string $cssClass = ''): string
    {
        $options = ['' => $this->storeDefaultLabel()] + $this->all($currentId);
        // No preference selects "Store default", whose value is no text at all
        $selected = ($currentId !== null) ? (string) $currentId : '';

        return KenedoHtml::getSelectField($name, $options, $selected, null, false, trim('cb-preferred-currency ' . $cssClass), $cssId);
    }

    /**
     * @return string "Store default (EUR)": the choice of somebody who prefers no currency
     */
    protected function storeDefaultLabel(): string
    {
        return sprintf(KText::_('CURRENCY_PREFERRED_DEFAULT', 'Store default (%s)'), $this->defaultCode());
    }
}
