<?php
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
class KenedoPropertyPagelayout extends KenedoPropertyJson {

	function getJsInitCallsOnce() {
		return array('configbox/properties/pageLayout::initOnce');
	}

	function getJsInitCallsEach() {
		return array('configbox/properties/pageLayout::initEach');
	}

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/pagelayout.css');
	}

	/**
	 * @return bool
	 */
	protected function allowsStoreDefault() {
		return (bool) $this->getPropertyDefinition('allowStoreDefault', false);
	}

	public function getApiValueSchema() {

		$blockEnum = ConfigboxPageLayout::BLOCKS;
		$presets = array_keys(ConfigboxPageLayout::getPresets());
		$presets[] = ConfigboxPageLayout::PRESET_CUSTOM;
		if ($this->allowsStoreDefault()) {
			array_unshift($presets, ConfigboxPageLayout::PRESET_STORE_DEFAULT);
		}

		$columns = array(
			'type' => 'object',
			'description' => 'Desktop (from 992 px) or tablet (768-991 px): the width of the left column and where each block goes.',
			'properties' => array(
				'left' => array('type' => 'integer', 'minimum' => ConfigboxPageLayout::MIN_LEFT, 'maximum' => ConfigboxPageLayout::MAX_LEFT, 'description' => 'Width of the left column in the 12-column grid; the right column takes the rest.'),
				'blocks' => array(
					'type' => 'array',
					'description' => 'Each block once; the order is the order within its place.',
					'items' => array(
						'type' => 'object',
						'properties' => array(
							'block' => array('type' => 'string', 'enum' => $blockEnum, 'description' => 'visualization: the product picture or 3D view; overview: the selections and prices; configurator: the questions.'),
							'place' => array('type' => 'string', 'enum' => ConfigboxPageLayout::PLACES, 'description' => 'top: full width above the columns; left or right: a column.'),
							'visible' => array('type' => 'boolean', 'description' => 'Whether the block shows at this size. Always true for the configurator.'),
						),
						'required' => array('block', 'place', 'visible'),
					),
				),
			),
		);

		return array(
			'type' => 'object',
			'description' => 'A preset by name, or "custom" with the arrangement per screen size.',
			'properties' => array(
				'preset' => array('type' => 'string', 'enum' => $presets, 'description' => 'standard: picture and overview left, questions right; configurator-left: mirrored; picture-top: picture full width, questions and overview below; one-column; no-picture: questions and overview only; custom: the three screen sizes below apply.'.($this->allowsStoreDefault() ? ' default: the store\'s default layout (Settings).' : '')),
				'desktop' => $columns,
				'tablet' => $columns,
				'phone' => array(
					'type' => 'object',
					'description' => 'A phone (below 768 px) is one column: the order and what shows.',
					'properties' => array(
						'blocks' => array(
							'type' => 'array',
							'description' => 'Each block once, top to bottom.',
							'items' => array(
								'type' => 'object',
								'properties' => array(
									'block' => array('type' => 'string', 'enum' => $blockEnum, 'description' => 'visualization: the product picture or 3D view; overview: the selections and prices; configurator: the questions.'),
									'visible' => array('type' => 'boolean', 'description' => 'Whether the block shows on a phone. Always true for the configurator.'),
								),
								'required' => array('block', 'visible'),
							),
						),
					),
				),
			),
			'required' => array('preset'),
		);

	}

	/**
	 * From the form: the JSON the field's script keeps in its hidden input. From the API: the decoded
	 * object. Absent: no change. Either way normalised (ConfigboxPageLayout::normalize) - a value that
	 * makes no sense becomes the default rather than an error, as the storefront would read it.
	 *
	 * @param object $data
	 * @return bool
	 */
	function getDataFromRequest(&$data) {

		if (KRequest::getVar($this->propertyName, NULL) === NULL) {
			$data->{$this->propertyName} = null;
			return true;
		}

		$raw = KRequest::getVar($this->propertyName, '', 'METHOD');

		$data->{$this->propertyName} = ConfigboxPageLayout::encodeForStorage($raw, $this->allowsStoreDefault());

		return true;

	}

	/**
	 * A record's decoded value (a copy, a product transfer) goes into the column as JSON.
	 * @param object $data
	 * @return bool
	 */
	function prepareForStorage(&$data) {

		if (isset($data->{$this->propertyName}) && !is_string($data->{$this->propertyName})) {
			$data->{$this->propertyName} = ConfigboxPageLayout::encodeForStorage($data->{$this->propertyName}, $this->allowsStoreDefault());
		}

		return true;

	}

	function getValueForCopy($key, $data) {

		if ($key === $this->propertyName && isset($data->{$key}) && !is_string($data->{$key})) {
			return ConfigboxPageLayout::encodeForStorage($data->{$key}, $this->allowsStoreDefault());
		}

		return parent::getValueForCopy($key, $data);

	}

	function check($data) {
		// Whatever arrives is normalised in getDataFromRequest(); nothing left to refuse.
		return KenedoProperty::check($data);
	}

	public function appendDataForGetRecord(&$data) {

		if (property_exists($data, $this->propertyName)) {
			$data->{$this->propertyName} = ConfigboxPageLayout::normalize($data->{$this->propertyName}, $this->allowsStoreDefault());
		}

		parent::appendDataForGetRecord($data);

	}

	function getOutputValueFromRecordData($record) {

		$layout = ConfigboxPageLayout::normalize(isset($record->{$this->propertyName}) ? $record->{$this->propertyName} : '', $this->allowsStoreDefault());

		if ($layout['preset'] === ConfigboxPageLayout::PRESET_STORE_DEFAULT) {
			return KText::_('PAGE_LAYOUT_STORE_DEFAULT', 'Store default');
		}

		$labels = ConfigboxPageLayout::getPresetLabels();
		return isset($labels[$layout['preset']]) ? $labels[$layout['preset']] : $layout['preset'];

	}

	function getCellContentInListingTable($record) {
		return hsc($this->getOutputValueFromRecordData($record));
	}

	protected function getAdminTemplateFile() {
		$regularFolder = KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties/tmpl';
		$customFolder = KenedoPlatform::p()->getDirCustomization().'/properties/tmpl';
		foreach (array($customFolder.'/pagelayout.php', $regularFolder.'/pagelayout.php') as $file) {
			if (file_exists($file)) {
				return $file;
			}
		}
		return NULL;
	}

}
