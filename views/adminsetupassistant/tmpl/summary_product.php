<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Next: your first product", three ways: start from a sample product (while the catalog is empty - it adds the
 * shipped sample, task addSampleProduct, then opens it), let the assistant build one (where the back office has the
 * assistant), or start empty in Products. See body_summary.
 *
 * Hooks: .cb-sa-next-steps, .cb-sa-add-sample, .cb-sa-ask, .cb-sa-next-products.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<section class="cb-sa-next-steps" aria-labelledby="cb-sa-next-title">
	<h3 class="cb-sa-completion-list-title" id="cb-sa-next-title"><?php echo KText::_('SETUP_ASSISTANT_NEXT_TITLE', 'Next: your first product');?></h3>
	<div class="cb-sa-next-cards">
		<?php if ($this->catalogEmpty && $this->mayAct) { ?>
			<div class="cb-sa-next-card" data-next="sample">
				<span class="cb-sa-ico" aria-hidden="true"><span class="fa fa-cube"></span></span>
				<p class="cb-sa-next-card-title"><?php echo KText::_('SETUP_NEXT_SAMPLE_TITLE', 'Start from a sample product');?></p>
				<p class="cb-sa-next-card-text"><?php echo KText::_('SETUP_NEXT_SAMPLE_CABINET', 'A configurable tool cabinet with pages, questions and prices – change it into yours.');?></p>
				<button type="button" class="btn btn-primary btn-sm cb-sa-add-sample">
					<span class="cb-sa-idle"><?php echo KText::_('SETUP_NEXT_SAMPLE_ADD', 'Add the sample');?></span>
					<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_NEXT_SAMPLE_ADDING', 'Adding the sample…');?></span>
				</button>
				<p class="cb-sa-next-card-error text-danger" role="alert" hidden></p>
			</div>
		<?php } ?>
		<?php if ($this->hasAssistantTab) { ?>
			<div class="cb-sa-next-card" data-next="assistant">
				<span class="cb-sa-ico" aria-hidden="true"><span class="fa fa-magic"></span></span>
				<p class="cb-sa-next-card-title"><?php echo KText::_('SETUP_NEXT_ASSISTANT_TITLE', 'Let the assistant build one');?></p>
				<p class="cb-sa-next-card-text"><?php echo KText::_('SETUP_NEXT_ASSISTANT_TEXT', 'Describe your product in a few lines; the assistant drafts the pages and questions.');?></p>
				<button type="button" class="btn btn-outline-secondary btn-sm cb-sa-ask" data-ask="<?php echo hsc(KText::_('SETUP_NEXT_DESCRIBE_ASK', 'Build my first product with me.'));?>"><?php echo KText::_('SETUP_NEXT_DESCRIBE', 'Describe your product');?></button>
			</div>
		<?php } ?>
		<div class="cb-sa-next-card" data-next="empty">
			<span class="cb-sa-ico" aria-hidden="true"><span class="fa fa-plus"></span></span>
			<p class="cb-sa-next-card-title"><?php echo KText::_('SETUP_NEXT_EMPTY_TITLE', 'Start empty');?></p>
			<p class="cb-sa-next-card-text"><?php echo KText::_('SETUP_NEXT_EMPTY_TEXT', 'Open Products and add your first product step by step.');?></p>
			<a class="btn btn-outline-secondary btn-sm cb-sa-next-products cb-sa-finish" href="<?php echo hsc($this->nextSteps['urlProducts']);?>"><?php echo KText::_('SETUP_NEXT_PRODUCTS', 'Go to Products');?></a>
		</div>
	</div>
	<?php // The two guides open in the help panel beside the page: drawn as buttons, not as links that seem to leave ?>
	<p class="cb-sa-next-help">
		<?php echo str_replace('class="cb-help-article-link"', 'class="btn btn-sm btn-outline-secondary cb-help-article-link"', $this->nextSteps['productsHelpHtml']);?>
		<?php echo str_replace('class="cb-help-article-link"', 'class="btn btn-sm btn-outline-secondary cb-help-article-link"', $this->nextSteps['addProductHelpHtml']);?>
	</p>
</section>
