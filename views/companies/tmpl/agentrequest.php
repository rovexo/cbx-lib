<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Account requests: what the request of a customer who wants to use an AI agent opens to.
 *
 * @var $this ConfigboxViewCompanies
 */
?>
<form method="post" action="<?php echo hsc($this->card->action);?>" class="cb-request-form" data-request-form<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?> data-msg-failed="<?php echo hsc(KText::_('XHRFORM_FAILED', 'That did not work. Please try again.'));?>">
	<?php $this->renderView('requestformhead');?>
	<?php $this->renderView('requestfacts');?>
	<?php $this->renderView('requestdecision');?>
</form>
