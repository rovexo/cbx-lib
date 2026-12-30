<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxDocumentCurrency;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeepsRecordId;
use Rovexo\CbxCore\Framework\Properties\Types\CurrencyselectProperty as KenedoPropertyCurrencyselect;
use Rovexo\CbxCore\Framework\Properties\Types\DropdownProperty as KenedoPropertyDropdown;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Currency\CurrencyChoices;
use stdClass;

use function defined;
use function is_callable;
use function property_exists;
use function sprintf;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyCurrencyselect — one of the store's currencies, by id (an `int unsigned` FK to
 * #__cbx_currencies).
 *
 * Offers the ENABLED currencies as "EUR - Euro (€)". A record that already has a currency the store has
 * disabled since keeps showing it, marked "(disabled)" (ConfigboxDocumentCurrency::getChoices()).
 *
 * Definition keys of its own:
 *   - `emptyLabel`     a first choice for "none" - a preference that leaves it to the store's default
 *                      ("Store default (EUR)"); without it, a currency must be chosen.
 *   - `lockedReason`   callable($record): why the record's currency cannot be changed any more ('' when it
 *                      can). Locked, the select is shown disabled with the reason under it, and the stored
 *                      value is posted back unchanged. The model refuses a change regardless - the lock
 *                      here is what a person sees, not the guard.
 */
#[LegacyName('KenedoPropertyCurrencyselect')]
class CurrencyselectProperty extends KenedoPropertyDropdown
{
    use KeepsRecordId;

    /**
     * The enabled currencies, plus every disabled one (a record may still have it - getChoices() of the
     * template narrows it down to the record's own).
     *
     * @return string[]
     */
    protected function getChoices()
    {
        return Cbx::get(CurrencyChoices::class)->withDisabled();
    }

    /**
     * The choices a form offers for a record: enabled currencies, and the record's own if it is disabled.
     *
     * @param int|null $currentId
     * @return string[]
     */
    public function getFormChoices($currentId)
    {
        return ConfigboxDocumentCurrency::getChoices($currentId ? (int) $currentId : null);
    }

    /**
     * @param object $record
     * @return string Why the record's currency cannot be changed, '' when it can
     */
    public function getLockedReason($record)
    {
        $callback = $this->getPropertyDefinition('lockedReason');
        if ($callback && is_callable($callback) && !empty($record->id)) {
            return (string) StoreCall::call($callback, $record);
        }
        return '';
    }

    /**
     * An enabled currency, or the one the record already has (a currency disabled since stays, it cannot
     * be chosen anew), or none.
     *
     * @param object $data
     * @return bool
     */
    public function check($data)
    {
        if (!KenedoProperty::check($data)) {
            return false;
        }

        $value = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : null;
        if ($value === null || $value === '' || (int) $value === 0) {
            return true;
        }

        if (ConfigboxDocumentCurrency::getEnabled((int) $value)) {
            return true;
        }

        if (!empty($data->id)) {
            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery('SELECT `'.$this->propertyName.'` FROM `'.$this->model->getTableName().'` WHERE `id` = :id', ['id' => (int) $data->id]);
            if ((int) $db->loadResult() === (int) $value) {
                return true;
            }
        }

        throw KenedoValidationException::forProperty($this, sprintf(KText::_('CURRENCY_NOT_ENABLED', 'The currency %s is not one of the store\'s enabled currencies.'), (string) $value));
    }

    /**
     * No currency is NULL, never '' or 0 (an int FK column): a record made in code (an empty record filled
     * in by a service) brings '' for a field nobody set.
     *
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage(&$data)
    {
        if (property_exists($data, $this->propertyName)) {
            $value = $data->{$this->propertyName};
            $data->{$this->propertyName} = ($value === null || $value === '' || (int) $value === 0) ? null : (int) $value;
        }
        return true;
    }

    public function getDefaultNullable()
    {
        return true;
    }
}
