<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewConfiguratorpage
 */
?>
<div class="page-navigation">

	<div class="page-navigation-cart">
		<?php if ($this->showNextButton == true && $this->showFinishButton == true) { ?>
			<?php if ($this->showAddToCart) { ?><a rel="nofollow" class="btn btn-secondary <?php echo $this->finishButtonClasses;?>"><?php echo KText::_('Add to cart');?></a><?php } ?>
			<?php if ($this->showAddToQuote) { ?><a rel="nofollow" role="button" href="#" class="btn <?php echo $this->showAddToCart ? 'btn-outline-secondary' : 'btn-secondary';?> cb-page-nav-quote add-to-quote-button trigger-add-to-quote"<?php echo $this->quoteNeedsLogin ? ' data-needs-login="1"' : '';?>><?php echo KText::_('COMMERCE2_PARTNER_ADD_TO_QUOTE', 'Add to a quote');?></a><?php } ?>
		<?php } ?>
	</div>

	<div class="page-navigation-pages">

		<?php if ($this->showPrevButton == true) { ?>
			<a rel="prev"
			   class="btn btn-secondary <?php echo $this->prevButtonClasses;?>"
			   data-page-id="<?php echo intval($this->prevPage->id);?>"
			   href="<?php echo $this->prevPage->url;?>"><?php echo KText::_('Back')?></a>
		<?php } ?>

		<?php if ($this->showNextButton == true) { ?>
			<a rel="next"
			   class="btn btn-primary <?php echo $this->nextButtonClasses;?>"
			   data-page-id="<?php echo intval($this->nextPage->id);?>"
			   href="<?php echo $this->nextPage->url;?>"><?php echo KText::_('Next')?></a>
		<?php } ?>

		<?php if ($this->showFinishButton == true && $this->showNextButton == false) { ?>
			<?php if ($this->showAddToQuote) { ?><a rel="nofollow" role="button" href="#" class="btn <?php echo $this->showAddToCart ? 'btn-outline-secondary' : 'btn-primary';?> cb-page-nav-quote add-to-quote-button trigger-add-to-quote"<?php echo $this->quoteNeedsLogin ? ' data-needs-login="1"' : '';?>><?php echo KText::_('COMMERCE2_PARTNER_ADD_TO_QUOTE', 'Add to a quote');?></a><?php } ?>
			<?php if ($this->showAddToCart) { ?><a rel="nofollow" class="btn btn-primary <?php echo $this->finishButtonClasses;?>"><?php echo KText::_('Add to cart');?></a><?php } ?>
		<?php } ?>

	</div>

</div>
