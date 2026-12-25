<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * One group of the list ($this->group): the first ones open, the others to open; of a long one the first rows
 * and "Show the other N". What somebody opened stays open while they work through the list.
 */
$group = $this->group;
$shown = array_slice($group['items'], 0, $group['preview']);
$rest = array_slice($group['items'], $group['preview']);
$restId = 'cbr-rest-'.$group['key'];
$tag = $group['open'] ? 'div' : 'summary';
?>
<<?php echo $group['open'] ? 'section' : 'details';?> class="cbr-group" data-cbr-group="<?php echo hsc($group['key']);?>">

	<<?php echo $tag;?> class="cbr-group-head">
		<?php if (!$group['open']) { ?><span class="fa fa-chevron-right cbr-chevron" aria-hidden="true"></span><?php } ?>
		<h2 class="cbr-group-title"><?php echo hsc($group['title']);?></h2>
		<span class="cbr-muted"><?php echo count($group['items']);?></span>
		<?php if ($group['hint'] !== '') { ?><span class="cbr-muted cbr-group-hint"><?php echo hsc($group['hint']);?></span><?php } ?>
	</<?php echo $tag;?>>

	<ol class="cbr-rows">
		<?php foreach ($shown as $item) {
			$this->rowItem = $item;
			$this->renderView('row');
		} ?>
	</ol>

	<?php if ($rest) { ?>
		<ol class="cbr-rows" id="<?php echo hsc($restId);?>" hidden>
			<?php foreach ($rest as $item) {
				$this->rowItem = $item;
				$this->renderView('row');
			} ?>
		</ol>
		<button type="button" class="btn btn-link cbr-button cbr-more" data-cbr-reveal="<?php echo hsc($restId);?>" aria-expanded="false" aria-controls="<?php echo hsc($restId);?>"><?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_SHOW_OTHER', 'Show the other %s'), count($rest)));?> <span class="fa fa-chevron-down" aria-hidden="true"></span></button>
	<?php } ?>

</<?php echo $group['open'] ? 'section' : 'details';?>>
