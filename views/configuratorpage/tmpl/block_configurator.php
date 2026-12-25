<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The page layout's configurator block: the page heading, its steps, the questions, the page
 * navigation and the skeleton a page switch shows (configbox/pageloader). Always rendered: no layout
 * hides the questions.
 *
 * @var $this ConfigboxViewConfiguratorpage
 */
?>
<div class="cb-configurator-main"<?php echo ($this->pageAnnouncement) ? ' data-page-announcement="'.hsc($this->pageAnnouncement).'"' : '';?>>

	<div class="cb-configurator-head">

		<h1 class="cb-configurator-title page-title page-title-configurator-page"><?php echo hsc($this->pageHeading);?></h1>

		<?php if ($this->showTabNavigation) { ?>
			<?php echo $this->tabNavigationHtml;?>
		<?php } ?>

		<?php if ($this->showButtonNavigation) { ?>
			<div class="cb-configurator-progress">
				<span class="cb-hint"><?php echo hsc(sprintf(KText::_('CONFIGURATOR_STEP_X_OF_Y', 'Step %s of %s'), $this->pageNumber, count($this->pageSequence)));?></span>
				<ol class="cb-progress" aria-hidden="true">
					<?php foreach ($this->pageSequence as $index => $pageId) { ?>
						<li<?php echo ($index < $this->pageNumber) ? ' class="is-done"' : '';?>></li>
					<?php } ?>
				</ol>
			</div>
		<?php } ?>

	</div>

	<?php if (!empty($this->page->description)) { ?>
		<div class="configurator-page-description"><?php echo $this->page->description; ?></div>
	<?php } ?>

	<?php if (empty($this->questionsHtml)) { ?>
		<p class="cb-hint configurator-page-no-elements-note"><?php echo KText::_('There are no questions on this page.');?></p>
	<?php } else { ?>
		<div class="configurator-page-questions">
			<?php echo implode('', $this->questionsHtml); ?>
		</div>
	<?php } ?>

	<?php if ($this->showButtonNavigation || $this->showQuoteUnderQuestions) { ?>
		<?php echo $this->getViewOutput('navigation');?>
	<?php } ?>

	<?php echo $this->overviewHasConfigurationLinks() ? '' : $this->getConfigurationLinksHtml();?>

	<?php // What a page switch shows here while the next page loads (configbox/pageloader) ?>
	<div class="cb-page-skeleton" aria-hidden="true">
		<?php for ($i = 0; $i < 3; $i++) { ?>
			<div class="cb-skeleton-question"><span class="cb-skeleton-title"></span><span class="cb-skeleton-tiles"><span></span><span></span><span></span></span></div>
		<?php } ?>
		<p class="cb-hint cb-page-skeleton-slow"><?php echo hsc(KText::_('PAGE_STILL_LOADING', 'Still loading…'));?></p>
	</div>

</div>
