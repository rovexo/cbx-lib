<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxApiTokenHelper;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Api\Keys\KeyHolder;
use Rovexo\CbxCore\Api\Tokens\ScopePresets;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Properties\Listing\FilterConditions;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeyLists;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_filter;
use function array_map;
use function defined;
use function explode;
use function implode;
use function in_array;
use function trim;

defined('CB_VALID_ENTRY') or die();

/**
 * What a key may do: a level per area and the separate rights, stored as the comma-separated list of
 * #__cbx_api_tokens.scopes ('catalog:manage,quotes:price'). The rows are Permissions::getAreas() and
 * getSeparateRights(), so an area a customization adds has its row.
 *
 * Offered is what whoever is signed in holds. What the key holds beyond that stays in it and is shown locked.
 * Validation refuses an unknown permission instead of dropping it.
 *
 * A store overrides the template as properties/tmpl/apitokenscopes.php in its customization folder.
 */
#[LegacyName('KenedoPropertyApitokenscopes')]
class ApitokenscopesProperty extends KenedoProperty
{
    /**
     * The hidden input the template posts next to the inputs, so that nothing chosen is a choice, not "unchanged".
     *
     * @return string
     */
    public function getRequestMarkerName()
    {
        return $this->propertyName.'_submitted';
    }

    /**
     * The rows of the form: the areas, then the separate rights.
     *
     * @return list<array{name: string, label: string, text: string, hint: string, isRight: bool, choices: array<string, string>, value: string, mine: string, isLocked: bool}>
     */
    public function getRows()
    {
        $permissions = Cbx::get(Permissions::class);
        $held = Cbx::get(AccessCheck::class)->getSet();
        $inKey = $this->getChosen();
        $rows = [];

        foreach ($permissions->getAreas() as $area) {
            $choices = ['' => KText::_('KEY_LEVEL_NONE', 'None')];
            $value = '';
            $mine = '';

            foreach ($area->levels as $level) {
                $permission = $permissions->of($area->name, $level);
                $isIn = in_array($permission, $inKey, true);
                $value = $isIn ? $permission : $value;
                if ($held->covers($permission)) {
                    $mine = $permissions->getLevelLabel($level);
                }
                if ($held->covers($permission) || $isIn) {
                    $choices[$permission] = $permissions->getLevelLabel($level);
                }
            }

            $rows[] = ['name' => $area->name, 'label' => $area->label, 'text' => $area->covers, 'hint' => $area->hint, 'isRight' => false,
                'choices' => $choices, 'value' => $value, 'mine' => $mine, 'isLocked' => ($value !== '' && !$held->covers($value))];
        }

        foreach ($permissions->getSeparateRights() as $right) {
            $isIn = in_array($right->permission, $inKey, true);
            $mine = $held->covers($right->permission);
            $rows[] = ['name' => str_replace(':', '-', $right->permission), 'label' => $right->label, 'text' => $right->allows, 'hint' => $right->hint, 'isRight' => true,
                'choices' => ($mine || $isIn) ? [$right->permission => $right->label] : [], 'value' => $isIn ? $right->permission : '', 'mine' => $mine ? KText::_('Yes') : '', 'isLocked' => ($isIn && !$mine)];
        }

        return array_values(array_filter($rows, function ($row) {
            return $row['mine'] !== '' || $row['value'] !== '';
        }));
    }

    /**
     * What the form shows as chosen: what is in the key; for a new one the preset a link names (&preset=improve).
     *
     * @return string[]
     */
    public function getChosen()
    {
        $value = isset($this->data->{$this->propertyName}) ? (string) $this->data->{$this->propertyName} : '';

        if (empty($this->data->id)) {
            $presets = Cbx::get(ScopePresets::class)->getAll();
            $wanted = Cbx::get(Request::class)->getKeyword('preset', '');
            if (isset($presets[$wanted])) {
                return $presets[$wanted]['scopes'];
            }
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    /**
     * What is in the key and has no row: the permissions of the shop, for example. They stay in it.
     *
     * @return string[]
     */
    public function getWithoutRow()
    {
        return array_values(array_diff($this->getChosen(), Cbx::get(Permissions::class)->getAll()));
    }

    /** @return string The kind of key the form is about: KeyHolder::PERSONAL, STORE or SERVER */
    public function getKeyKind()
    {
        $kinds = ['adminmykeys' => KeyHolder::PERSONAL, 'adminserverkeys' => KeyHolder::SERVER];
        $controller = strtolower(Cbx::get(Request::class)->getKeyword('controller', ''));
        return isset($kinds[$controller]) ? $kinds[$controller] : KeyHolder::STORE;
    }

    /** @return bool Whether the key holds everything: a personal key begins so, unless a link names a preset */
    public function holdsEverything()
    {
        if (empty($this->data->id)) {
            return $this->getKeyKind() === KeyHolder::PERSONAL && Cbx::get(Request::class)->getKeyword('preset', '') === '';
        }
        return !empty($this->data->holds_everything);
    }

    /** @return bool Whether "everything" can be chosen */
    public function offersEverything()
    {
        $kind = $this->getKeyKind();
        return $kind === KeyHolder::PERSONAL
            || ($kind === KeyHolder::SERVER && !empty($this->data->id) && ($this->holdsEverything() || Cbx::get(AccessCheck::class)->isUnlimited()));
    }

    /**
     * Checkboxes send nothing at all when none are ticked, which is indistinguishable from the field
     * not being in the request - and absent must mean "unchanged" so seeding from the stored record
     * works. The template posts this marker alongside the checkboxes; marker without values is a
     * deliberate empty set (which validation then refuses on a required field).
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $data->{$this->propertyName} = Cbx::get(KeyLists::class)->fromRequest($this->propertyName, $this->getRequestMarkerName());
    }

    /**
     * Enforce `required` (via the base) and membership in the known-scope set.
     *
     * @param object $data
     * @return true
     * @throws KenedoValidationException if a scope is not a known one
     */
    public function check($data)
    {
        parent::check($data);

        $value = isset($data->{$this->propertyName}) ? (string) $data->{$this->propertyName} : '';

        if ($value === '') {
            return true;
        }

        $known = ConfigboxApiTokenHelper::getKnownScopes();

        foreach (explode(',', $value) as $scope) {
            if (!in_array(trim($scope), $known, true)) {
                throw KenedoValidationException::forProperty($this, KText::sprintf(KText::_('KEY_UNKNOWN_PERMISSION', 'There is no permission %1$s. There are: %2$s.'), trim($scope), implode(', ', $known)));
            }
        }

        return true;
    }

    /**
     * Dropdown filter options: one entry per known scope. A token carries a SET of scopes, so the
     * filter means "tokens that HAVE this scope", not "tokens whose scopes equal this".
     * @return string[]
     */
    protected function getPossibleFilterValues()
    {
        $options = [];
        $options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());

        foreach (ConfigboxApiTokenHelper::getKnownScopes() as $scope) {
            $options[$scope] = $scope;
        }

        return $options;
    }

    /**
     * Exact set membership via FIND_IN_SET, never the base LIKE '%value%' — a substring match would
     * make a hypothetical scope like `read-orders` answer the `read` filter.
     *
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        $wheres = [];

        foreach ($filters as $filterName => $value) {
            if ($this->filterNameApplies($filterName)) {
                $wheres[] = Cbx::get(FilterConditions::class)->writeHasKey($this->getTableAlias(), $this->getTableColumnName(), $value);
            }
        }

        return array_values(array_filter($wheres));
    }

    /**
     * The stored scopes, as a list: escaped text.
     *
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        return $this->getTextCellContent($record);
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $value = isset($record->{$this->propertyName}) ? (string) $record->{$this->propertyName} : '';

        return implode(', ', array_filter(array_map('trim', explode(',', $value))));
    }

    /**
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'varchar(255)';
    }
}
