<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One request of the screen Account requests: the row, and what it opens to ($this->cardTemplate).
 *
 * @var $this ConfigboxViewCompanies
 */
$card = $this->card;
$bodyId = 'cb-request-body-'.$card->key;
?>
<section class="cb-request-row" data-request-row data-request-key="<?php echo hsc($card->key);?>" data-request-type="<?php echo hsc($card->type);?>" data-count-as="<?php echo hsc($card->type);?>" aria-label="<?php echo hsc($card->title);?>"<?php echo ($card->companyFormUrl !== '') ? ' data-company-form-url="'.hsc($card->companyFormUrl).'"' : '';?>>
	<button type="button" class="cb-request-toggle" aria-expanded="false" aria-controls="<?php echo hsc($bodyId);?>">
		<span class="cb-request-who">
			<span class="cb-request-title"><?php echo hsc($card->title);?></span>
			<span class="cb-request-sub"><?php echo hsc($card->sub);?></span>
		</span>
		<span class="cb-request-kind"><?php echo hsc($card->kind);?></span>
		<span class="cb-request-ago"><?php echo hsc($card->ago);?></span>
		<svg class="cb-request-chevron" viewBox="0 0 20 20" aria-hidden="true"><path d="M5 7.5l5 5 5-5"/></svg>
	</button>
	<div class="cb-request-body" id="<?php echo hsc($bodyId);?>">
		<?php $this->renderView($this->cardTemplate);?>
	</div>
</section>
