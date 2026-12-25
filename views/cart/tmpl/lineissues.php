<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * What of a cart line cannot be ordered any more ($this->lineIssues, ConfigboxCheckoutIssues), such as a date that
 * lies before the earliest one by now, and the way to the question. The checkout refuses the cart until it is changed.
 */
?>
<div class="cb-notice cb-notice-danger cb-cart-line-issues" role="note">
	<?php foreach ($this->lineIssues as $issue) { ?>
		<p class="cb-cart-line-issue" data-question-id="<?php echo intval($issue['questionId']);?>">
			<?php echo hsc(ConfigboxCheckoutIssues::describe($issue));?>
			<?php if ($issue['urlChange'] !== '') { ?>
				<a rel="nofollow" class="cb-link cb-cart-line-issue-change" href="<?php echo hsc($issue['urlChange']);?>"><?php echo hsc(KText::_('CHECKOUT_ISSUE_CHANGE', 'Change this answer so that you can order'));?></a>
			<?php } ?>
		</p>
	<?php } ?>
</div>
