<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The error summary: a box that lists what "Place order" found missing or wrong. The stock checkout and quote request
 * do not render it any more (what is wrong is said at its field, and the first such field is brought into view); a
 * store's template that renders this part at the top of its form gets the list back. Hidden until then. Then
 * configbox/fielderrors (showSummary()) fills the list - one link per problem, in the order of the page, each moving
 * the focus to its field - writes the heading from data-text-one / data-text-many (%s = the number) and gives the
 * summary the focus, so a screen reader reads it first. Each item goes when its field is put right; the summary goes
 * with the last one.
 *
 * Hooks: [data-cb-error-summary] on the box, .cb-error-summary-title, .cb-error-summary-list. A store's own form can
 * use the same markup and module.
 */
?>
<div class="cb-error-summary commerce2-error-summary" data-cb-error-summary role="alert" tabindex="-1" hidden="hidden" aria-labelledby="commerce2-error-summary-title"
	data-text-one="<?php echo hsc(KText::_('FORM_ERROR_SUMMARY_ONE', 'Please check 1 thing'));?>"
	data-text-many="<?php echo hsc(KText::_('FORM_ERROR_SUMMARY_MANY', 'Please check %s things'));?>">
	<?php echo ConfigboxStorefrontIconHelper::get('warning');?>
	<div>
		<h2 class="cb-error-summary-title" id="commerce2-error-summary-title"></h2>
		<ul class="cb-error-summary-list"></ul>
	</div>
</div>
