<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What configbox/translationTexts makes the field and the buttons of one text from. Used in the shop's panel and in
 * the back office's list, where $this is ConfigboxViewAdminlanguages: plan, modelName, modelIsUsable, urlModel.
 *
 * @var $this ConfigboxViewAdmintranslationtexts
 */
?>
<template id="cb-translation-rich">
	<div class="cb-translation-rich">
		<div role="toolbar" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_FORMAT', 'Format'));?>">
			<button type="button" data-format="bold" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_BOLD', 'Bold'));?>"><strong>B</strong></button>
			<button type="button" data-format="italic" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_ITALIC', 'Italic'));?>"><em>I</em></button>
			<button type="button" data-format="html" aria-pressed="false">HTML</button>
		</div>
		<div contenteditable="true" role="textbox" aria-multiline="true" data-translation-rich></div>
		<textarea rows="6" hidden="hidden" data-translation-html spellcheck="false"></textarea>
	</div>
</template>

<template id="cb-translation-actions">
	<div class="cb-translation-actions">
		<button type="button" class="btn btn-outline-secondary btn-sm is-main" data-translation-do="approve"><?php echo hsc(KText::_('CBX_TRANSLATE_APPROVE', 'Approve'));?></button>
		<button type="button" class="btn btn-primary btn-sm is-main" data-translation-do="write" hidden="hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_SAVE_AND_APPROVE', 'Save and approve'));?></button>
		<button type="button" class="btn btn-link btn-sm" data-translation-do="undo" hidden="hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_UNDO', 'Undo'));?></button>
		<button type="button" class="btn btn-link btn-sm" data-translation-do="again"><?php echo hsc(KText::_('CBX_TRANSLATE_AGAIN', 'Translate again'));?></button>
		<button type="button" class="btn btn-link btn-sm" data-translation-do="keep" hidden="hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_KEEP', 'Leave it as it is'));?></button>
		<button type="button" class="btn btn-link btn-sm" data-translation-do="skip" hidden="hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_SKIP', 'Skip'));?></button>
		<span class="cb-translation-state" role="status"
			data-approved="<?php echo hsc(KText::_('CBX_TRANSLATE_APPROVED', 'Approved'));?>"
			data-own="<?php echo hsc(KText::_('CBX_TRANSLATE_YOURS', 'Your text. It is never translated over.'));?>"
			data-again="<?php echo hsc(KText::_('CBX_TRANSLATE_SHOW_AGAIN', 'To be translated again'));?>"
			data-busy="<?php echo hsc(KText::_('CBX_TRANSLATE_BUSY', 'One moment…'));?>"></span>
	</div>
</template>

<template id="cb-translation-again">
	<div class="cb-translation-again">
		<label><?php echo hsc(KText::_('CBX_TRANSLATE_WISH', 'What should be different? (optional)'));?>
			<textarea class="form-control" rows="2" maxlength="500" data-translation-wish></textarea>
		</label>
		<?php if ($this->plan->translator === 'agent') { ?>
			<button type="button" class="btn btn-primary btn-sm is-main" data-translation-do="sendBack"><?php echo hsc(KText::_('CBX_TRANSLATE_COLLECT', 'Collect it for my agent'));?></button>
			<p class="cb-translation-hint"><?php echo hsc(KText::_('CBX_TRANSLATE_COLLECT_PAYS', 'Your agent does it on your subscription, after you send it one message for all you collected.'));?></p>
		<?php } ?>
		<?php if ($this->modelIsUsable) { ?>
			<button type="button" class="btn btn-sm <?php echo ($this->plan->translator === 'agent') ? 'btn-outline-secondary' : 'btn-primary is-main';?>" data-translation-do="translateNow"><?php echo hsc(KText::_('CBX_TRANSLATE_NOW', 'Translate it now'));?></button>
			<p class="cb-translation-hint"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_WITH_MODEL', 'With %s, on the AI key of your store.'), $this->modelName));?> <?php echo hsc(KText::_('CBX_TRANSLATE_NOW_BILLED', 'This is billed by tokens. It does not run on a subscription.'));?> <a href="<?php echo hsc($this->urlModel);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('CBX_TRANSLATE_CHANGE_MODEL', 'Change the model'));?></a></p>
		<?php } else { ?>
			<p class="cb-translation-hint"><?php echo hsc(KText::_('CBX_TRANSLATE_NOW_NEEDS_KEY', 'To translate it at once, your store needs a key from an AI provider, which bills by tokens.'));?> <a href="<?php echo hsc($this->urlModel);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('CBX_TRANSLATE_CONNECT_PROVIDER', 'Connect an AI provider'));?></a></p>
		<?php } ?>
		<button type="button" class="btn btn-link btn-sm" data-translation-do="cancel"><?php echo hsc(KText::_('CBX_TRANSLATE_CANCEL', 'Cancel'));?></button>
	</div>
</template>

<template id="cb-translation-before">
	<p class="cb-translation-before"><span data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_BEFORE', 'Before: %s'));?>"></span> <button type="button" class="btn btn-link btn-sm" data-translation-do="takeBack"><?php echo hsc(KText::_('CBX_TRANSLATE_TAKE_BACK', 'Take it back'));?></button></p>
</template>

<template id="cb-translation-elsewhere">
	<div class="cb-translation-elsewhere">
		<p data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_ELSEWHERE', '“%1$s” is still “%2$s” at %3$s other places.'));?>"></p>
		<label><input type="checkbox" class="form-check-input" checked data-translation-remember> <?php echo hsc(KText::_('CBX_TRANSLATE_REMEMBER', 'Always translate it like this (Your words)'));?></label>
		<div>
			<button type="button" class="btn btn-primary btn-sm is-main" data-translation-do="writeElsewhere"><?php echo hsc(KText::_('CBX_TRANSLATE_CHANGE_THEM', 'Change them, too'));?></button>
			<button type="button" class="btn btn-link btn-sm" data-translation-do="onlyHere"><?php echo hsc(KText::_('CBX_TRANSLATE_ONLY_HERE', 'Only here'));?></button>
		</div>
	</div>
</template>
