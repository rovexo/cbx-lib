<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One request: the row, and what it opens to - the template its kind names ($item->template: account, quote or
 * request). Hooks: article.cb-approval-item[data-approval][data-kind][data-approval-id].
 *
 * @var $this ConfigboxViewApprovals
 */
$item = $this->item;
$bodyId = 'approval-body-'.$item->key;
?>
<article class="cb-approval-item" id="approval-<?php echo hsc($item->key);?>" data-request-row data-approval="<?php echo hsc($item->key);?>" data-kind="<?php echo hsc($item->type);?>" data-approval-id="<?php echo (int) $item->id;?>" data-count-as="<?php echo hsc($item->tab);?>" aria-label="<?php echo hsc($item->title);?>"<?php echo ($this->open === $item->key) ? ' data-start-open' : '';?><?php echo ($item->companyFormUrl !== '') ? ' data-company-form-url="'.hsc($item->companyFormUrl).'"' : '';?>>
	<button type="button" class="cb-request-toggle cb-approval-item-head<?php echo ($item->amount === '') ? ' has-no-amount' : '';?>" aria-expanded="false" aria-controls="<?php echo hsc($bodyId);?>">
		<span class="cb-request-who">
			<span class="cb-request-title cb-approval-item-title"><?php echo hsc($item->title);?></span>
			<span class="cb-request-sub cb-approval-item-subtitle"><?php echo hsc($item->sub);?></span>
		</span>
		<span class="cb-request-amount cb-approval-item-amount"><?php echo hsc($item->amount);?></span>
		<span class="cb-request-ago"><?php echo hsc($item->ago);?></span>
		<svg class="cb-request-chevron" viewBox="0 0 20 20" aria-hidden="true"><path d="M5 7.5l5 5 5-5"/></svg>
	</button>
	<div class="cb-request-body" id="<?php echo hsc($bodyId);?>">
		<form method="post" action="<?php echo hsc($this->urlPage);?>" class="cb-approval-decide" data-request-form<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?> data-msg-failed="<?php echo hsc(KText::_('XHRFORM_FAILED', 'That did not work. Please try again.'));?>">
			<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="act" value="decide" />
			<input type="hidden" name="approval_type" value="<?php echo hsc($item->type);?>" />
			<input type="hidden" name="approval_id" value="<?php echo (int) $item->id;?>" />
			<?php $this->renderView($item->template);?>
			<?php $this->renderView('decision');?>
		</form>
	</div>
</article>
