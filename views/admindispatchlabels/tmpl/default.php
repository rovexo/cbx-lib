<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Labels of several orders: their prices (part `prices`), or the labels that are ready (part `ready`).
 *
 * @var $this ConfigboxViewAdmindispatchlabels
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<a class="cb-dispatch-back" href="<?php echo hsc($this->getUrl());?>"><?php echo hsc(KText::_('CBX_DISPATCH_BACK', 'All orders to ship'));?></a>
	<div class="cb-toolbar"><h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1></div>
	<?php $this->renderView($this->plans ? 'prices' : 'ready');?>
</div>
