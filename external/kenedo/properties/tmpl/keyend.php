<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this \Rovexo\CbxCore\Framework\Properties\Types\KeyendProperty */
if (!empty($this->data->id)) { ?>
	<div class="cb-key-end"><?php echo hsc($this->getEndText());?></div>
<?php } else {
	echo KenedoHtml::getSelectField($this->propertyName, $this->getSpans(), $this->isForPersonalKey() ? '+365 days' : '', NULL, false, 'form-select');
	if ($this->isForPersonalKey()) { ?>
		<div class="form-text"><?php echo hsc(KText::_('KEY_ENDS_ONE_YEAR_HELP', 'One year at most.'));?></div>
	<?php }
}
