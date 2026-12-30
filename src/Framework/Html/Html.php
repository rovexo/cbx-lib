<?php

namespace Rovexo\CbxCore\Framework\Html;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Html\Html as KenedoHtml;

use function array_flip;
use function count;
use function implode;
use function is_array;
use function is_null;
use function is_object;
use function ob_get_clean;
use function ob_start;
use function rand;
use function strtolower;
use function trim;

#[LegacyName('KenedoHtml')]
class Html {
	
	static function getTooltip($triggerHtml, $contentHtml, $position = NULL, $minWidth = NULL, $maxWidth = NULL, $minHeight = NULL, $maxHeight = NULL, $popupCssClasses = NULL ) {
		$styles = array();
		if ($minWidth !== NULL) {
			$styles['min-width'] = $minWidth.'px;';
		}
		else {
			$styles['min-width'] = '300px;';
		}
		if ($maxWidth !== NULL) {
			$styles['max-width'] = $maxWidth.'px;';
		}
		else {
			$styles['max-width'] = '300px;';
		}
		if ($minHeight !== NULL) {
			$styles['min-height'] = $minHeight.'px;';
		}
		if ($maxHeight !== NULL) {
			$styles['max-height'] = $maxHeight.'px;';
		}
		
		$style = '';
		foreach ($styles as $prop=>$value) {
			$style .= $prop.':'.$value;
		}
		if (empty($triggerHtml)) {
			$triggerHtml = '<span class="fa fa-info-circle"></span>';
		}
		
		if (is_array($popupCssClasses)) {
			$popupCssClasses = implode(' ', $popupCssClasses);
		}
		if (is_null($popupCssClasses)) {
			$popupCssClasses = '';
		}
		
		ob_start();
		$id = rand(0, 1000000);
		$idTrigger = 'kenedo-popup-trigger-'.$id;
		$idPopup = 'kenedo-popup-original-'.$id;
		?>
		
		<div class="kenedo-popup-trigger" id="<?php echo hsc($idTrigger);?>">
			<?php
			/*
			 * tabindex makes the trigger reachable by keyboard, which is what lets the popup open on
			 * focus as well as on hover. Without it the popup's content - which for the calculation
			 * matrix is the whole axis picker, not just help text - can only be reached with a mouse.
			 */
			?>
			<div class="kenedo-popup-trigger-content" tabindex="0" role="button" aria-expanded="false"><?php echo $triggerHtml;?></div>
			<div id="<?php echo hsc($idPopup);?>" class="kenedo-popup cb-content <?php echo hsc($popupCssClasses);?> <?php echo ($position == 'bottom') ? 'position-prefer-bottom': 'position-prefer-top';?>"<?php echo ($style) ? ' style="min-width:'.$styles['min-width'].'max-width:'.$styles['max-width'].'"': '';?>>
				<div class="kenedo-popup-content"<?php echo ($style) ? ' style="'.$style.'"': '';?>>
					<div class="kenedo-popup-content-inner">
						<?php echo $contentHtml;?>
					</div>
				</div>
			</div>
		</div>
		
		<?php
		$tooltip = ob_get_clean();
		
		return $tooltip;
		
	}
	
	static function getListingOrderHeading($propertyName, $title, $orderingInfo) {

		foreach ($orderingInfo as $orderingInfoItem) {
			$isCurrent = ($orderingInfoItem['propertyName'] == $propertyName);
			ob_start();
			?>
			<a
				id="order-property-name-<?php echo hsc($propertyName);?>"
				class="order-property <?php echo ($isCurrent) ? 'active':'inactive';?> <?php echo (strtolower($orderingInfoItem['direction']) == 'desc') ? 'direction-desc' : 'direction-asc';?>">
				<?php echo hsc($title);?>
			</a>
			<?php
			return ob_get_clean();
		}
		return '';
	}
	
	static function getCalendar($name, $selectedValue = NULL, $defaultValue = NULL, $cssClasses = NULL, $placeholder = NULL) {
		
		if (is_array($cssClasses) && count($cssClasses)) {
			$cssClasses = implode(' ',$cssClasses);
		}
		
		$cssClasses .= ' datepicker form-control';
		
		if ($cssClasses) {
			$classAttribute = ' class="'.$cssClasses.'"';
		}
		else {
			$classAttribute = '';
		}
		
		if ($selectedValue === NULL) {
			$selectedValue = $defaultValue;
		}
		
		ob_start();
		?>
		
		<input <?php echo ($placeholder) ? 'placeholder="'.hsc($placeholder).'" ':'';?>name="<?php echo hsc($name);?>" value="<?php echo $selectedValue;?>" id="<?php echo hsc($name);?>" type="text"<?php echo $classAttribute;?> />
		
		<?php
		$calendar = ob_get_clean();
		
		return $calendar;
		
	}
	
	static function getRadioButtons($name, $options, $selectedValue = NULL, $defaultValue = NULL, $cssClasses = NULL) {
		
		if (is_array($cssClasses) && count($cssClasses)) {
			$cssClasses = implode(' ',$cssClasses);
		}
		
		if ($cssClasses) {
			$classAttribute = ' class="'.$cssClasses.'"';
		}
		else {
			$classAttribute = '';
		}
		
		if ($selectedValue === NULL) {
			$selectedValue = $defaultValue;
		}
		
		ob_start();
		?>
		
		<?php
		foreach ($options as $value=>$title) {
			$id = $name.$value.rand(0,1000);
			?>
			<input name="<?php echo hsc($name);?>" value="<?php echo $value;?>" id="<?php echo $id;?>" type="radio"<?php echo ($selectedValue == $value) ? ' checked="checked"':'';?><?php echo $classAttribute?> />
			<label class="radio-button-label" for="<?php echo $id;?>"><?php echo $title;?></label>
			<?php 
		} 
		?>
		
		<?php
		$radioButtons = ob_get_clean();
		
		return $radioButtons;
	}
	
	static function getTextField($name, $value, $cssId = NULL, $cssClasses = NULL )  {
		ob_start();
		?>
		<input type="text" name="<?php echo hsc($name);?>" id="<?php echo ($cssId) ? hsc($cssId) : hsc($name);?>" value="<?php echo hsc($value);?>"<?php echo ($cssClasses !== NULL) ? 'class="'.hsc($cssClasses).'" ': ' '?>/>
		<?php
		$field = ob_get_clean();
		
		return $field;
	}

	/**
	 * @param string 			$name			Name attribute (and ID unless $cssId is used)
	 * @param array 			$options 		Options for the <select>, can be key/value pairs or an array of objects
	 * 											with a variable 'title'. Can have a 'sub array' to make an <optgroup>
	 * @param string|string[]	$selectedValue 	The option to be preselected (or options if using multiple)
	 * @param string|string[]	$defaultValue 	Default value (for when there is no selected value) (or values if using multiple)
	 * @param bool 				$multiSelect 	If it should be a multi-select
	 * @param string|string[] 	$cssClasses 	CSS classes for the <select> tag. Can be a string or array of strings
	 * @param string|false|null 	$cssId 			CSS ID for the <select> tag (if NULL then $name is used)
	 * @param string[] 			$attributes 	Key/value pairs to add HTML attributes to the <select> tag
	 * @return string
	 */
	static function getSelectField($name, $options, $selectedValue = NULL, $defaultValue = NULL, $multiSelect = false, $cssClasses = NULL, $cssId = NULL, $attributes = array() )  {

		// Normalize the css classes to a string
		if (is_array($cssClasses) && count($cssClasses)) {
			$cssClasses = implode(' ',$cssClasses);	
		}

		// Prepare the selected value (or values for multiple)
		if ($selectedValue !== NULL) {
			if (is_array($selectedValue)) {
				$selectedValue = array_flip($selectedValue);
			}
			else {
				$selectedValue = array($selectedValue=>true);
			}
		}
		else {
			$selectedValue = array();	
		}

		// Deal with the default value
		if ($multiSelect) {
			if ($selectedValue === NULL) {
				$selectedValue = (array)$defaultValue;
			}
		}
		else {
			if ($selectedValue === NULL) {
				$selectedValue = $defaultValue;
			}
		}

		// Prepare the rest of the <select>'s HTML attributes
		$attributes['class'] = $cssClasses;

		if ($cssId === NULL && !empty($name)) {
			$cssId = $name;
		}

		if ($cssId) {
			$attributes['id'] = $cssId;
		}

		if ($name) {
			$attributes['name'] = $name;
		}

		if ($multiSelect) {
			$attributes['multiple'] = 'multiple';
		}

		// Make attribute pairs as strings..
		$attributeStrings = array();
		foreach ($attributes as $key=>$value) {
			$attributeStrings[] = hsc(trim((string)$key)) . '="'.hsc(trim((string)$value)).'"';
		}
		// .. then make one long string with all.
		$attributeString = implode(' ', $attributeStrings);

		ob_start();
		?>
		<select <?php echo $attributeString;?>>
			<?php echo self::getSelectOptionTags($options, $selectedValue);?>
		</select>
		<?php
		$selectField = ob_get_clean();

		return $selectField;
	}

	/**
	 * The <option> and <optgroup> tags of a select, for getSelectField and for property templates that
	 * write their own <select>.
	 *
	 * An item of $options is one of
	 *  - a string: the option's label, the array key is its value
	 *  - an object with `title`: the same, and it may carry `disabled` (shown but unpickable - a choice
	 *    that exists but does not apply here; browsers and Tom Select both grey it out) and `hint`
	 *    (why - becomes the option's title attribute, and data-hint for Tom Select, which does not
	 *    copy a title)
	 *  - an array: an option group labelled by the array key, its items as above
	 *  - an object with `options`: an option group labelled by its `label`. The one to use when the
	 *    labels are not unique - two groups of the same name stay two groups.
	 *
	 * A SELECTED option is never rendered disabled: a browser does not post a disabled option, so the
	 * stored value would be replaced by whatever comes first in the list on the next save.
	 *
	 * @param array $options
	 * @param array $selectedValues the selected values as array KEYS
	 * @return string
	 */
	static function getSelectOptionTags($options, $selectedValues = array()) {

		$html = '';

		foreach ($options as $key => $item) {

			if (is_array($item) || (is_object($item) && isset($item->options))) {
				$label = is_array($item) ? $key : $item->label;
				$groupItems = is_array($item) ? $item : $item->options;
				$html .= '<optgroup label="'.hsc($label).'">';
				$html .= self::getSelectOptionTags($groupItems, $selectedValues);
				$html .= '</optgroup>';
				continue;
			}

			$title = (is_object($item)) ? $item->title : $item;
			$selected = isset($selectedValues[$key]);
			$disabled = (is_object($item) && !empty($item->disabled) && !$selected);
			$hint = (is_object($item) && !empty($item->hint)) ? (string) $item->hint : '';

			$html .= '<option';
			$html .= ($selected) ? ' selected="selected"' : '';
			$html .= ($disabled) ? ' disabled="disabled"' : '';
			$html .= ($hint !== '') ? ' title="'.hsc($hint).'" data-hint="'.hsc($hint).'"' : '';
			$html .= ' value="'.hsc($key).'">'.hsc($title).'</option>';

		}

		return $html;

	}

	static function getCheckboxField($name, $options, $selectedValue = NULL, $defaultValue = NULL, $multiSelect = false, $cssClasses = NULL, $cssId = NULL )  {
	
		if (is_array($cssClasses) && count($cssClasses)) {
			$cssClasses = implode(' ',$cssClasses);
		}

		if ($selectedValue !== NULL) {
			if (is_array($selectedValue)) {
				$selectedValue = array_flip($selectedValue);
			}
			else {
				$selectedValue = array($selectedValue=>true);
			}
		}
		else {
			$selectedValue = array();
		}
	
		if ($multiSelect) {
			if ($selectedValue === NULL) {
				$selectedValue = array();
			}
		}
		else {
			if ($selectedValue === NULL) {
				$selectedValue = $defaultValue;
			}
		}
		
		ob_start();
		?>
		
		<div class="cb-checkbox-field<?php echo ($cssClasses) ? ' '.$cssClasses:''?>">
			<?php foreach ($options as $key=>$item) {

				$title = (is_object($item)) ? $item->title : $item;
				$id = $name.'-checkbox-'.rand(0,100000);
				?>
				<div class="cb-checkbox-item">
					<input type="checkbox" id="<?php echo hsc($id);?>" name="<?php echo hsc($name);?>[]" value="<?php echo hsc($key);?>"<?php echo (isset($selectedValue[$key])) ? ' checked="checked"':''?> />
					<label class="cb-checkbox-label" for="<?php echo hsc($id);?>"><?php echo hsc($title);?></label>
				</div>
			<?php } ?>
		</div>
		
		<?php
		$selectField = ob_get_clean();
		
		return $selectField;
	}
	
}


