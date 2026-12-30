<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Dispatch: the tabs and what is in the open one (parts `toship`, `packed`, `moving`).
 *
 * @var $this ConfigboxViewAdmindispatch
 */
$intros = array(
	'toship' => KText::_('CBX_DISPATCH_INTRO', 'Orders that are paid or on account and still have something to ship. The ones waiting longest come first.'),
	'packed' => KText::_('CBX_DISPATCH_INTRO_PACKED', 'Parcels that are packed and have not left yet.'),
	'moving' => KText::_('CBX_DISPATCH_INTRO_MOVING', 'Parcels of the last 60 days that have not arrived yet.'),
	'attention' => KText::_('CBX_DISPATCH_INTRO_ATTENTION', 'Parcels the carrier could not deliver, or that come back.'),
);
$parts = array('toship' => 'toship', 'packed' => 'packed', 'moving' => 'moving', 'attention' => 'moving');
?>
<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-toolbar"><h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1></div>
	<p class="cb-dispatch-intro"><?php echo hsc($intros[$this->tab]);?></p>
	<nav class="cb-dispatch-tabs" aria-label="<?php echo hsc($this->getPageTitle());?>">
		<?php foreach ($this->tabs as $key => $tab) { ?>
			<a class="cb-dispatch-tab" href="<?php echo hsc($this->getUrl('', ($key === 'toship') ? array() : array('tab' => $key)));?>" data-cb-dispatch-tab="<?php echo hsc($key);?>"<?php echo ($key === $this->tab) ? ' aria-current="page"' : '';?>><?php echo hsc($tab['title']);?> <span class="badge rounded-pill bg-body-secondary text-body border"><?php echo (int) $tab['count'];?></span></a>
		<?php } ?>
	</nav>
	<?php $this->renderView($parts[$this->tab]);?>
</div>
