<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One field of the company form: its label, its input (the property's own, as on the company's record), its
 * explanation. $this->field is the property.
 *
 * @var $this ConfigboxViewCompanyrequestform
 */
$property = $this->field;
$property->setData($this->record);
$name = $property->propertyName;
$tooltip = trim((string) $property->getPropertyDefinition('tooltip', ''));

if ($property->usesWrapper() == false) {
	echo $property->getBodyAdmin();
	return;
}

$classes = trim(str_replace(' required ', ' ', ' '.$property->renderCssClasses().' '));
?>
<div class="<?php echo hsc($classes);?> cb-company-request-field<?php echo $this->isWide($property) ? ' is-wide' : '';?><?php echo $this->isRequired($property) ? ' is-required' : '';?>" data-field="<?php echo hsc($name);?>" data-property-definition="<?php echo hsc(json_encode($property->getPropertyDefinition()));?>"<?php echo $property->applies($this->record) ? '' : ' style="display:none"';?>>
	<div class="cb-company-request-label">
		<span class="cb-company-request-label-text"><?php echo hsc($property->getPropertyDefinition('label', ''));?></span>
		<?php if ($this->isRequired($property)) { ?><span class="cb-company-request-required"><?php echo KText::_('COMPANY_REQUEST_FORM_REQUIRED', 'needed');?></span><?php } ?>
		<?php if ($tooltip !== '') { ?>
			<button type="button" class="cb-company-request-why" aria-expanded="false" aria-label="<?php echo hsc(sprintf(KText::_('COMPANY_REQUEST_FORM_EXPLAIN', 'What is %s?'), $property->getPropertyDefinition('label', '')));?>">?</button>
		<?php } ?>
	</div>
	<?php if ($tooltip !== '') { ?><div class="cb-company-request-hint" hidden="hidden"><?php echo $tooltip;?></div><?php } ?>
	<div class="property-body">
		<?php if ($this->isLocked($property)) {
			$shown = $this->getLockedText($property); ?>
			<div class="cb-company-request-locked"><?php echo ($shown === '') ? '&ndash;' : hsc($shown);?></div>
		<?php } else {
			echo $property->getBodyAdmin();
			echo $property->getHelpTextHtml();
		}
		echo $property->getInheritedHintHtml(); ?>
	</div>
</div>
