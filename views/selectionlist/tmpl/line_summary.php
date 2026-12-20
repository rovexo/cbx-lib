<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSelectionlist */

// The closed state: the line's answers, comma after comma - the store's number of them (Settings, "Quote and
// order pages"), then how many more the list below holds.
$split = ConfigboxSelectionList::split($this->items);
?>
<ul class="cb-selections<?php echo ($this->listClass !== '') ? ' '.hsc($this->listClass) : '';?>">
	<?php foreach ($split['shown'] as $item) { ?>
		<li class="cb-selection"><span class="cb-selection-value"><?php echo $item['valueHtml'];?></span></li>
	<?php } ?>
	<?php if (count($split['more'])) { ?>
		<li class="cb-selection-more"><?php echo hsc(ConfigboxSelectionList::getMoreText(count($split['more'])));?></li>
	<?php } ?>
</ul>
