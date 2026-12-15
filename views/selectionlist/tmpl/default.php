<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSelectionlist */

// The first few selections, the rest folded away (in the page, hidden by a class) behind one button.
$split = ConfigboxSelectionList::split($this->items);
$folded = count($split['more']) > 0;
$this->targetId = $folded ? ConfigboxSelectionList::newId() : '';
$this->total = $split['total'];
?>
<div <?php echo $this->getViewAttributes();?>>
	<ul class="cb-selections<?php echo $folded ? ' '.ConfigboxSelectionList::collapsedClass() : '';?><?php echo ($this->listClass !== '') ? ' '.hsc($this->listClass) : '';?>"<?php echo $folded ? ' id="'.hsc($this->targetId).'"' : '';?>>
		<?php foreach (array_merge($split['shown'], $split['more']) as $index => $item) {
			$classes = array('cb-selection');
			if ($this->itemClass !== '') { $classes[] = $this->itemClass; }
			if ($index >= count($split['shown'])) { $classes[] = ConfigboxSelectionList::extraClass(); } ?>
			<li class="<?php echo hsc(implode(' ', $classes));?>"><?php if (isset($item['label']) && $item['label'] !== '') { ?><span class="cb-selection-label"><?php echo hsc($item['label']);?>:</span> <?php } ?><span class="cb-selection-value"><?php echo $item['valueHtml'];?></span></li>
		<?php } ?>
	</ul>
	<?php if ($folded) { $this->renderView('toggle_button'); } ?>
</div>
