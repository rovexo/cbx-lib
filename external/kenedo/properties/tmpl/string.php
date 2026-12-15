<?php 
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyString
 */
$value = (isset($this->data->{$this->propertyName})) ? $this->data->{$this->propertyName} : '';

$style = $this->getPropertyDefinition('style');
$maxLength = $this->getPropertyDefinition('maxLength');

$styleAttribute = ($style) ? 'style="'.$style.'"' : '';
$sizeAttribute = ($maxLength) ? 'maxlength="'.intval($maxLength).'"' : '';

$stringType = $this->getPropertyDefinition('stringType', 'string');

if ($stringType == 'number' || $stringType == 'price') {
	
	if ($value !== '') {
		$value = floatval($value);
	}
	
	if ( (empty($value) && $value !== 0) && $this->getPropertyDefinition('default')) {
		$value = $this->getPropertyDefinition('default');
	}
}
else {
	if (empty($value) && $this->getPropertyDefinition('default')) {
		$value = $this->getPropertyDefinition('default');
	}
}

// For numeric kinds of strings, replace the dot decimal symbol with the localized one
if ($stringType == 'number' or $stringType == 'price' or $stringType == 'time') {
	$value = str_replace('.', KText::_('DECIMAL_MARK', '.'), $value);
}

?>
<div class="string-type-<?php echo hsc($stringType);?><?php echo($this->getPropertyDefinition('unit')) ? ' input-group':'';?>">
	<?php
	$tags = $this->getPropertyDefinition('optionTags');
	if (isset($tags['USE_TEXTAREA'])) {
		$rowsAttribute = ($this->getPropertyDefinition('rows')) ? 'rows="'.intval($this->getPropertyDefinition('rows')).'"' : '';
		// A textarea is as wide as the text fields around it, on every form: 'style' may set its
		// height or font, but a width in it (width, max-width, min-width) is left out. Height comes
		// from 'rows' or from 'style'.
		$textareaStyle = trim(preg_replace('/(^|;)\s*(max-|min-)?width\s*:[^;]*/i', '$1', (string) $style), "; \t");
		$textareaStyleAttribute = ($textareaStyle !== '') ? 'style="'.hsc($textareaStyle).'"' : '';
		?>
		<textarea class="form-control" name="<?php echo $this->propertyName;?>" id="<?php echo $this->propertyName;?>" <?php echo $textareaStyleAttribute;?> <?php echo $rowsAttribute;?>><?php echo hsc($value);?></textarea>
		<?php
	}
	elseif(isset($tags['USE_HTMLEDITOR'])) {
		$width = ($this->getPropertyDefinition('editorWidth')) ? $this->getPropertyDefinition('editorWidth') : '100%';
		$height = ($this->getPropertyDefinition('editorHeight')) ? $this->getPropertyDefinition('editorHeight') : '400px';
		echo KenedoPlatform::p()->renderHtmlEditor( $this->propertyName,  $value , $width, $height, '40', '5' );
	}
	else {
		// inheritedValue: an empty field shows what applies instead of it.
		$inherited = $this->getInheritedValue();
		$placeholderAttribute = (isset($inherited['placeholder']) && (string) $inherited['placeholder'] !== '') ? 'placeholder="'.hsc($inherited['placeholder']).'"' : '';
		?>
		<input class="form-control"
		       type="text"
		       name="<?php echo $this->propertyName;?>"
		       id="<?php echo $this->propertyName;?>"
		       value="<?php echo hsc($value);?>" <?php echo $styleAttribute. ' '.$sizeAttribute. ' '.$placeholderAttribute;?> />
		<?php
	}

	if ($this->getPropertyDefinition('unit')) {
		?>
		<div class="input-group-text"><?php echo hsc($this->getPropertyDefinition('unit'));?></div>
		<?php
	}
	?>
</div>
