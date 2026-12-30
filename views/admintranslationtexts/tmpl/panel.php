<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The panel beside the shop: the text that is looked at, and all texts of the page. Part: editor.
 *
 * @var $this ConfigboxViewAdmintranslationtexts
 */
?>
<aside class="cb-translation-panel cb-assistant-in-builder" data-cb-scheme="<?php echo hsc($this->scheme);?>" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_TRANSLATIONS', 'Translations'));?>"
	data-language="<?php echo hsc($this->plan->to);?>" data-agent-translates="<?php echo ($this->plan->translator === 'agent') ? '1' : '0';?>" data-shows-original="<?php echo $this->showsOriginal ? '1' : '0';?>" data-names="<?php echo hsc(json_encode($this->getLanguageNames()));?>" data-texts="<?php echo hsc(json_encode($this->getScriptTexts()));?>">

	<div class="cb-translation-error" role="alert" hidden="hidden"></div>
	<div class="cb-translation-current" data-translation-current></div>

	<section class="cb-translation-box" data-translation-collected hidden="hidden">
		<h2 data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_N_COLLECTED', 'To be translated again on this page: %s'));?>"></h2>
		<p><?php echo hsc(KText::_('CBX_TRANSLATE_COLLECT_HINT', 'Go on checking and collect what you do not like. Then send your agent this message:'));?></p>
		<p class="cb-translation-message"></p>
		<button type="button" data-translation-copy data-done="<?php echo hsc(KText::_('CBX_TRANSLATE_COPIED', 'Copied'));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_COPY_MESSAGE', 'Copy the message'));?></button>
	</section>

	<div class="cb-translation-list-head">
		<h2><?php echo hsc(KText::_('CBX_TRANSLATE_TEXTS_ON_PAGE', 'Texts on this page'));?></h2>
		<p data-translation-count data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_N_APPROVED', '%1$s of %2$s approved'));?>"></p>
	</div>
	<ul class="cb-translation-list" data-translation-list
		data-state-approved="<?php echo hsc(KText::_('CBX_TRANSLATE_APPROVED', 'Approved'));?>"
		data-state-unapproved="<?php echo hsc(KText::_('CBX_TRANSLATE_NOT_CHECKED', 'Not checked yet'));?>"
		data-state-look="<?php echo hsc(KText::_('CBX_TRANSLATE_SHOW_LOOK', 'Worth a look'));?>"
		data-state-again="<?php echo hsc(KText::_('CBX_TRANSLATE_SHOW_AGAIN', 'To be translated again'));?>"
		data-state-missing="<?php echo hsc(KText::_('CBX_TRANSLATE_SHOW_MISSING', 'Not translated'));?>"
		data-not-visible="<?php echo hsc(KText::_('CBX_TRANSLATE_NOT_VISIBLE', 'not visible right now'));?>"></ul>
	<p class="cb-translation-elsewhere-hint"><?php echo hsc(KText::_('CBX_TRANSLATE_NOT_ON_PAGES', 'E-mails and checkout texts are on no product page.'));?> <a href="<?php echo hsc($this->urlList);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('CBX_TRANSLATE_OPEN_LIST', 'Open the list'));?></a></p>
</aside>

<template id="cb-translation-page-done">
	<section class="cb-translation-box">
		<h2><?php echo hsc(KText::_('CBX_TRANSLATE_PAGE_DONE', 'This page is done'));?></h2>
		<p data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_PRODUCTS_LEFT', '%s other products are still to be checked.'));?>"></p>
		<a class="is-main" data-translation-next-page hidden="hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_NEXT_PAGE', 'Next page of this product'));?></a>
		<a class="is-main" data-translation-next-product hidden="hidden" data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_NEXT_PRODUCT_NAME', 'Next product: %s'));?>"></a>
		<label><?php echo hsc(KText::_('CBX_TRANSLATE_CHOOSE_PRODUCT', 'Choose a product'));?>
			<select data-translation-product>
				<option value=""><?php echo hsc(KText::_('CBX_TRANSLATE_PLEASE_CHOOSE', 'Please choose'));?></option>
				<?php foreach ($this->products as $product) { ?><option value="<?php echo hsc($product['url']);?>"><?php echo hsc($product['title']);?></option><?php } ?>
			</select>
		</label>
	</section>
</template>

<template id="cb-translation-approve-page">
	<section class="cb-translation-box">
		<h2 data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_APPROVE_N', 'Approve %s texts?'));?>"></h2>
		<p data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_APPROVE_N_HINT', '%1$s of them are worth a look, and %2$s are not visible right now, such as help texts.'));?>"></p>
		<button type="button" class="is-main" data-translation-approve-all data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_APPROVE_ALL', 'Approve all %s'));?>"></button>
		<button type="button" data-translation-look-first><?php echo hsc(KText::_('CBX_TRANSLATE_LOOK_AT_THEM', 'Look at them first'));?></button>
	</section>
</template>
<?php $this->renderView('editor');?>
