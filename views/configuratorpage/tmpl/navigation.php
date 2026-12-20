<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Back and Next under the questions; Next names the page it leads to. Add to cart and Add to a
 * quote are in the price bar (pricebar.php) - except on a phone's last step, where "Add to a quote"
 * stands here beside Back and the bar keeps the price and Add to cart on one row, as on the other
 * steps (configurator.css shows this copy below 768px only and hides the bar's then).
 *
 * @var $this ConfigboxViewConfiguratorpage
 */
?>
<div class="cb-page-nav page-navigation">

	<?php if ($this->showButtonNavigation && $this->showPrevButton) { ?>
		<a rel="prev"
		   class="cb-btn cb-btn-outline cb-btn-lg <?php echo $this->prevButtonClasses;?>"
		   data-page-id="<?php echo intval($this->prevPage->id);?>"
		   href="<?php echo $this->prevPage->url;?>"><?php echo KText::_('Back');?></a>
	<?php } ?>

	<?php if ($this->showQuoteUnderQuestions) { ?>
		<span class="cb-page-nav-phone-finish"><?php echo $this->getFinishButtonsHtml('cb-btn-primary', 'cb-btn cb-btn-lg', 'cb-btn-outline', 'quote');?></span>
	<?php } ?>

	<?php if ($this->showButtonNavigation && $this->showNextButton) { ?>
		<a rel="next"
		   class="cb-btn cb-btn-primary cb-btn-lg <?php echo $this->nextButtonClasses;?>"
		   data-page-id="<?php echo intval($this->nextPage->id);?>"
		   href="<?php echo $this->nextPage->url;?>"><?php echo hsc(sprintf(KText::_('NEXT_PAGE_NAMED', 'Next: %s'), $this->nextPage->title));?><?php echo ConfigboxStorefrontIconHelper::get('arrow-right');?></a>
	<?php } ?>

</div>
