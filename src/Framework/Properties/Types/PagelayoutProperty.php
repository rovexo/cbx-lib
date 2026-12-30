<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxPageLayout;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Forms\FieldTemplates;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Types\JsonProperty as KenedoPropertyJson;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_keys;
use function array_unshift;
use function defined;
use function is_string;
use function property_exists;

defined('CB_VALID_ENTRY') or die();

/**
 * The configurator page's layout - a preset, or a custom arrangement per screen size (desktop, tablet,
 * phone). One TEXT column holding JSON; ConfigboxPageLayout says what the JSON means and normalises it,
 * on the way in and on the way out.
 *
 * On the record (and over the API) the value is the decoded, normalised layout: `{"preset":"standard"}`,
 * a custom layout with all three screen sizes, or - on a product - `{"preset":"default"}` for "the
 * store's default". The column holds '' for the latter: an empty string, not NULL, because a NULL
 * is skipped on an update and could never switch a product back to the default.
 *
 * Property definition keys:
 *   - allowStoreDefault (bool): the value may say "use the store's default" (a product: yes; Settings: no)
 *
 * @see ConfigboxPageLayout
 * @see external/kenedo/properties/tmpl/pagelayout.php
 * @see assets/javascript/properties/pageLayout.js
 */
#[LegacyName('KenedoPropertyPagelayout')]
class PagelayoutProperty extends KenedoPropertyJson
{
    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/pageLayout::initOnce'];
    }

    public function getJsInitCallsEach()
    {
        return ['configbox/properties/pageLayout::initEach'];
    }

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets() . '/css/properties/pagelayout.css'];
    }

    /**
     * @return bool
     */
    protected function allowsStoreDefault()
    {
        return (bool) $this->getPropertyDefinition('allowStoreDefault', false);
    }

    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        $blockEnum = ConfigboxPageLayout::BLOCKS;
        $presets = array_keys(ConfigboxPageLayout::getPresets());
        $presets[] = ConfigboxPageLayout::PRESET_CUSTOM;
        if ($this->allowsStoreDefault()) {
            array_unshift($presets, ConfigboxPageLayout::PRESET_STORE_DEFAULT);
        }

        $columns = [
            'type' => 'object',
            'description' => 'Desktop (from 992 px) or tablet (768-991 px): the width of the left column and where each block goes.',
            'properties' => [
                'left' => ['type' => 'integer', 'minimum' => ConfigboxPageLayout::MIN_LEFT, 'maximum' => ConfigboxPageLayout::MAX_LEFT, 'description' => 'Width of the left column in the 12-column grid; the right column takes the rest.'],
                'blocks' => [
                    'type' => 'array',
                    'description' => 'Each block once; the order is the order within its place.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'block' => ['type' => 'string', 'enum' => $blockEnum, 'description' => 'visualization: the product picture; overview: the selections and prices; configurator: the questions.'],
                            'place' => ['type' => 'string', 'enum' => ConfigboxPageLayout::PLACES, 'description' => 'top: full width above the columns; left or right: a column.'],
                            'visible' => ['type' => 'boolean', 'description' => 'Whether the block shows at this size. Always true for the configurator.'],
                        ],
                        'required' => ['block', 'place', 'visible'],
                    ],
                ],
            ],
        ];

        return [
            'type' => 'object',
            'description' => 'A preset by name, or "custom" with the arrangement per screen size.',
            'properties' => [
                'preset' => ['type' => 'string', 'enum' => $presets, 'description' => 'standard: picture and overview left, questions right; configurator-left: mirrored; picture-top: picture full width, questions and overview below; one-column; no-picture: questions and overview only; custom: the three screen sizes below apply.'.($this->allowsStoreDefault() ? ' default: the store\'s default layout (Settings).' : '')],
                'desktop' => $columns,
                'tablet' => $columns,
                'phone' => [
                    'type' => 'object',
                    'description' => 'A phone (below 768 px) is one column: the order and what shows.',
                    'properties' => [
                        'blocks' => [
                            'type' => 'array',
                            'description' => 'Each block once, top to bottom.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'block' => ['type' => 'string', 'enum' => $blockEnum, 'description' => 'visualization: the product picture; overview: the selections and prices; configurator: the questions.'],
                                    'visible' => ['type' => 'boolean', 'description' => 'Whether the block shows on a phone. Always true for the configurator.'],
                                ],
                                'required' => ['block', 'visible'],
                            ],
                        ],
                    ],
                ],
            ],
            'required' => ['preset'],
        ];
    }

    /**
     * From the form: the JSON the field's script keeps in its hidden input. From the API: the decoded
     * object. Absent: no change. Either way normalised (ConfigboxPageLayout::normalize) - a value that
     * makes no sense becomes the default rather than an error, as the storefront would read it.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $isSent = KRequest::getVar($this->propertyName, null) !== null;

        $data->{$this->propertyName} = $isSent ? $this->encode(KRequest::getVar($this->propertyName, '', 'METHOD')) : null;
    }

    /**
     * @param mixed $layout
     * @return string What the column holds
     */
    protected function encode($layout)
    {
        return ConfigboxPageLayout::encodeForStorage($layout, $this->allowsStoreDefault());
    }

    /**
     * A record's decoded value (a copy, a product transfer) goes into the column as JSON.
     * @param stdClass $data
     * @return void
     */
    public function prepareForStorage(&$data)
    {
        $layout = $data->{$this->propertyName} ?? null;

        if ($layout !== null && !is_string($layout)) {
            $data->{$this->propertyName} = $this->encode($layout);
        }
    }

    public function getValueForCopy($key, $data)
    {
        $value = parent::getValueForCopy($key, $data);

        return ($key === $this->propertyName && $value !== null && !is_string($value)) ? $this->encode($value) : $value;
    }

    /**
     * Whatever arrives is normalised in getDataFromRequest(); nothing left to refuse but an empty required field.
     */
    public function check($data)
    {
        return KenedoProperty::check($data);
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        if (property_exists($data, $this->propertyName)) {
            $data->{$this->propertyName} = ConfigboxPageLayout::normalize($data->{$this->propertyName}, $this->allowsStoreDefault());
        }

        parent::appendDataForGetRecord($data);
    }

    public function getOutputValueFromRecordData($record)
    {
        $preset = ConfigboxPageLayout::normalize($record->{$this->propertyName} ?? '', $this->allowsStoreDefault())['preset'];
        $preset = is_string($preset) ? $preset : '';

        if ($preset === ConfigboxPageLayout::PRESET_STORE_DEFAULT) {
            return KText::_('PAGE_LAYOUT_STORE_DEFAULT', 'Store default');
        }

        return ConfigboxPageLayout::getPresetLabels()[$preset] ?? $preset;
    }

    public function getCellContentInListingTable($record)
    {
        return hsc($this->getOutputValueFromRecordData($record));
    }

    protected function getAdminTemplateFile()
    {
        return Cbx::get(FieldTemplates::class)->find('pagelayout');
    }
}
