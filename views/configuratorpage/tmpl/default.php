<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewConfiguratorpage */
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if ($this->canQuickEdit) { ?>
		<?php echo $this->pageEditButtonsHtml;?>
	<?php } ?>

	<?php if ($this->structuredData) { ?>
		<script type="application/ld+json"><?php echo $this->structuredData;?></script>
	<?php } ?>

	<?php if ($this->agentHandoff) { ?>
		<div class="alert alert-info configurator-agent-handoff" role="status">
			<strong class="configurator-agent-handoff-title"><?php echo hsc(sprintf(KText::_('AGENT_HANDOFF_PREPARED_BY', 'Prepared by your agent %s'), $this->agentHandoff['name']));?></strong>
			<span class="configurator-agent-handoff-text"><?php echo ($this->agentHandoff['mode'] === 'edit')
				? KText::_('AGENT_HANDOFF_TEXT_EDIT', 'This is a line of your cart. Change what you like and save it - that updates the line in your cart.')
				: KText::_('AGENT_HANDOFF_TEXT_CONFIGURE', 'Look at it, change what you like and add it to your cart when it suits you.');?></span>
		</div>
	<?php } ?>

	<div class="row">
		<div class="col-md-6 top-part">
			<?php if ($this->showPageHeading) { ?>
				<h1 class="page-title page-title-configurator-page"><?php echo hsc($this->pageHeading);?></h1>
			<?php } ?>

			<?php if ($this->showTabNavigation) { ?>
				<?php echo $this->tabNavigationHtml;?>
			<?php } ?>

			<?php if (!empty($this->page->description)) { ?>
				<div class="configurator-page-description"><?php echo $this->page->description; ?></div>
			<?php } ?>

			<?php if (empty($this->questionsHtml)) { ?>
				<div class="configurator-page-no-elements-note">
					<p><?php echo KText::_('There are no questions on this page.');?></p>
				</div>
			<?php } else { ?>
				<div class="configurator-page-questions">
					<?php echo implode('', $this->questionsHtml); ?>
				</div>
			<?php } ?>

			<?php if ($this->showButtonNavigation) { ?>
				<?php echo $this->getViewOutput('navigation');?>
			<?php } ?>

			<?php if ($this->showButtonNavigation == false && $this->showFinishButton) { ?>
				<?php if ($this->showAddToQuote) { ?><a rel="nofollow" role="button" href="#" class="btn <?php echo $this->showAddToCart ? 'btn-outline-secondary' : 'btn-primary';?> cb-page-nav-quote add-to-quote-button trigger-add-to-quote"<?php echo $this->quoteNeedsLogin ? ' data-needs-login="1"' : '';?>><?php echo KText::_('COMMERCE2_PARTNER_ADD_TO_QUOTE', 'Add to a quote');?></a><?php } ?>
				<?php if ($this->showAddToCart) { ?><a rel="nofollow" class="btn btn-primary <?php echo $this->finishButtonClasses;?>"><?php echo KText::_('Add to cart');?></a><?php } ?>
			<?php } ?>
		</div>

		<div class="col-md-6 bottom-part">
			<div class="overviews sticky-block show-visualization">
				<div class="wrapper-visualization">
					<div class="visualization">
						<?php if ($this->showVisualization) { ?>
							<?php echo $this->visualizationHtml; ?>
						<?php } else { ?>
							<img src="<?php echo $this->product->prod_image_href;?>" alt="<?php echo hsc($this->product->title);?>" />
						<?php } ?>
					</div>
				</div>

				<div class="wrapper-selections">
					<h2 class="selections-title"><?php // A key of its own: "SELECTIONS" is also a back-office text, and a page that loads the back-office texts (a SEF page's first load) showed the back office's wording here. ?>
					<?php echo KText::_('CONFIGURATOR_SELECTIONS_TITLE', 'Selections');?></h2>
					<?php echo $this->selectionsHtml;?>
				</div>

				<div class="view-picker">
					<a class="trigger-show-visualization"><?php echo KText::_('See product');?></a>
					<a class="trigger-show-selections"><?php echo KText::_('See selections');?></a>
				</div>
			</div>
		</div>
	</div>

	<?php if ($this->showProductDetailPanes) { ?>
		<div class="product-detail-panes-wrapper"><?php echo $this->productDetailPanes; ?></div>
	<?php } ?>

	<div id="configurator-data" data-json="<?php echo hsc($this->configuratorDataJson);?>"></div>

	<?php if ($this->useGaEnhancedTracking) $this->renderView('metadata'); ?>

</div>


