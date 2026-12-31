<?php

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Access\Area;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

defined('CB_VALID_ENTRY') or die();

/**
 * One level per permission area - nothing, view or manage -, stored as a comma-separated list of permissions
 * (`catalog:manage,orders:view`). The areas are those of the roles, with the ones a store added.
 *
 * Definition keys:
 *   `withoutAreas`  names of areas that are not offered
 *
 * Nothing in any area is stored as `none`: an empty value would be written as NULL, which means "nobody decided yet"
 * and stands for the default.
 *
 * The first user: Settings › AI Backend Assistant › "What the assistant may do" (ai_admin_areas).
 */
#[LegacyName('KenedoPropertyArealevels')]
class ArealevelsProperty extends CheckboxesProperty
{
    public const NONE = 'none';

    /**
     * @param stdClass $data
     */
    public function prepareForStorage(&$data)
    {
        if (isset($data->{$this->propertyName}) && self::splitValue($data->{$this->propertyName}) === []) {
            $data->{$this->propertyName} = self::NONE;
        }

        return parent::prepareForStorage($data);
    }

    /**
     * @param object $data
     */
    public function check($data)
    {
        if (($data->{$this->propertyName} ?? null) !== self::NONE) {
            return parent::check($data);
        }

        // Not a level of any area, so the list of choices does not know it
        $empty = clone $data;
        $empty->{$this->propertyName} = '';

        return parent::check($empty);
    }

    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            'type'        => 'string',
            'description' => 'Comma-separated permissions, at most one per area, from: '.implode(', ', array_keys($this->getChoices())).'. `none` for nothing in any area. An unknown permission is refused.',
            'pattern'     => '^([A-Za-z0-9_.-]+(:[A-Za-z0-9_.-]+)?(,[A-Za-z0-9_.-]+(:[A-Za-z0-9_.-]+)?)*)?$',
        ];
    }

    /**
     * @return array<string, Area> The areas offered, by name
     */
    public function getAreas()
    {
        $without = $this->getPropertyDefinition('withoutAreas', []);
        return array_diff_key(Cbx::get(Permissions::class)->getAreas(), array_flip(is_array($without) ? array_filter($without, 'is_string') : []));
    }

    /**
     * @return array<string, string> permission => label
     */
    public function getChoices()
    {

        $permissions = Cbx::get(Permissions::class);
        $choices = [];

        foreach ($this->getAreas() as $area) {
            foreach ($area->levels as $level) {
                $permission = $permissions->of($area->name, $level);
                $choices[$permission] = $permissions->getLabel($permission);
            }
        }

        return $choices;
    }

    /**
     * @param Area $area
     * @return array<string, string> What the area's list offers: permission => label, '' for nothing
     */
    public function getLevelsOf($area)
    {

        $permissions = Cbx::get(Permissions::class);
        $levels = ['' => KText::_('AREA_LEVEL_NONE', 'Nothing')];

        foreach ($area->levels as $level) {
            $levels[$permissions->of($area->name, $level)] = $permissions->getLevelLabel($level);
        }

        return $levels;
    }
}
