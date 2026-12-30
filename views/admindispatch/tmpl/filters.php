<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Search, and the filters that have something to choose from.
 *
 * @var $this ConfigboxViewAdmindispatch
 */
?>
<form method="get" action="<?php echo hsc(KLink::getRoute('index.php', false));?>" class="cb-dispatch-filters" data-cb-dispatch-filters>
	<input type="hidden" name="option" value="com_configbox">
	<input type="hidden" name="controller" value="admindispatch">
	<?php if ($this->criteria->old) { ?><input type="hidden" name="older" value="1"><?php } ?>
	<div>
		<label class="form-label" for="cb-dispatch-search"><?php echo hsc(KText::_('Search'));?></label>
		<input class="form-control" type="search" id="cb-dispatch-search" name="search" value="<?php echo hsc($this->criteria->search);?>" placeholder="<?php echo hsc(KText::_('CBX_DISPATCH_SEARCH', 'Order, customer or SKU'));?>">
	</div>
	<?php if (count($this->page->carriers) > 1 || $this->criteria->carrier !== '') { ?>
		<div>
			<label class="form-label" for="cb-dispatch-carrier"><?php echo hsc(KText::_('CBX_DISPATCH_CARRIER', 'Carrier'));?></label>
			<select class="form-select" id="cb-dispatch-carrier" name="carrier" data-cb-dispatch-filter>
				<option value=""><?php echo hsc(KText::_('CBX_DISPATCH_EVERY_CARRIER', 'Every carrier'));?></option>
				<?php foreach ($this->page->carriers as $carrier) { ?><option value="<?php echo hsc($carrier);?>"<?php echo ($carrier === $this->criteria->carrier) ? ' selected' : '';?>><?php echo hsc($carrier);?></option><?php } ?>
			</select>
		</div>
	<?php } ?>
	<?php if (count($this->page->countries) > 1 || $this->criteria->country !== '') { ?>
		<div>
			<label class="form-label" for="cb-dispatch-country"><?php echo hsc(KText::_('CBX_DISPATCH_COUNTRY', 'Country'));?></label>
			<select class="form-select" id="cb-dispatch-country" name="country" data-cb-dispatch-filter>
				<option value=""><?php echo hsc(KText::_('CBX_DISPATCH_EVERY_COUNTRY', 'Every country'));?></option>
				<?php foreach ($this->page->countries as $code => $name) { ?><option value="<?php echo hsc($code);?>"<?php echo ((string) $code === $this->criteria->country) ? ' selected' : '';?>><?php echo hsc($name);?></option><?php } ?>
			</select>
		</div>
	<?php } ?>
	<button type="submit" class="btn btn-outline-secondary"><?php echo hsc(KText::_('CBX_DISPATCH_SHOW', 'Show'));?></button>
</form>
