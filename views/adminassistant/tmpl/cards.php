<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the script builds in the conversation and on the page, as <template>s: override this part to change a card's
 * markup or words. The script fills the elements named in each template's comment and keeps the rest as it is.
 *
 * @var ConfigboxViewAdminassistant $this
 */
$icon = function ($name) {
	return ConfigboxViewAdminassistant::getIcon($name);
};
?>
<?php // A turn's steps. While it works: ONE line for now (dot, sentence, running time) over a small timeline of what is
      // done; the follow-along line with Stop is moved in while it runs (default.php). When it is done: the pill ("7 steps · 18 s") that opens the timeline.
      // Filled: .cb-assistant-now, .cb-assistant-timer, .cb-assistant-steps-count, .cb-assistant-steps-list ?>
<template class="cb-assistant-tpl-steps">
	<div class="cb-assistant-steps cb-assistant-steps-running">
		<div class="cb-assistant-live-head">
			<span class="cb-assistant-dot" aria-hidden="true"></span>
			<span class="cb-assistant-now"><?php echo hsc(KText::_('Working…'));?></span>
			<span class="cb-assistant-timer" aria-hidden="true">0:00</span>
		</div>
		<button type="button" class="cb-assistant-steps-summary" aria-expanded="false">
			<?php echo $icon('check');?>
			<span class="cb-assistant-steps-count"></span>
			<?php echo $icon('chevron');?>
		</button>
		<ol class="cb-assistant-steps-list"></ol>
	</div>
</template>

<?php // Under every answer of the assistant ?>
<template class="cb-assistant-tpl-meta">
	<p class="cb-assistant-meta"><?php echo $icon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_BEST_EFFORT', 'Best effort – check what matters'));?></span></p>
</template>

<?php // A long answer is folded after about 14 lines ?>
<template class="cb-assistant-tpl-unfold">
	<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-unfold"><?php echo $icon('down');?> <span><?php echo hsc(KText::_('ASSISTANT_SHOW_WHOLE', 'Show the whole answer'));?></span></button>
</template>

<?php // After an answer: the other suggestions of the screen. Filled: .cb-assistant-suggestions ?>
<template class="cb-assistant-tpl-next">
	<div class="cb-assistant-next">
		<p class="cb-assistant-label"><?php echo hsc(KText::_('ASSISTANT_NEXT', 'Next'));?></p>
		<div class="cb-assistant-suggestions"></div>
	</div>
</template>

<?php // "What I changed": one row per record (.cb-assistant-change), Undo all writes the old values back (undoTurn).
      // Filled: .cb-assistant-changes-list, .cb-assistant-changes-result ?>
<template class="cb-assistant-tpl-changes">
	<div class="cb-assistant-changes">
		<div class="cb-assistant-changes-head">
			<span class="cb-assistant-changes-title"><?php echo $icon('pencil');?> <?php echo hsc(KText::_('ASSISTANT_WHAT_CHANGED', 'What I changed'));?></span>
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-sm cb-assistant-undo-all">
				<?php echo $icon('undo');?> <span class="cb-assistant-idle"><?php echo hsc(KText::_('ASSISTANT_UNDO_ALL', 'Undo all'));?></span>
				<span class="cb-assistant-busy-label"><?php echo hsc(KText::_('ASSISTANT_UNDOING', 'Undoing…'));?></span>
			</button>
		</div>
		<ul class="cb-assistant-changes-list"></ul>
		<p class="cb-assistant-changes-result" role="status" hidden></p>
	</div>
</template>
<template class="cb-assistant-tpl-change">
	<li class="cb-assistant-change">
		<span class="cb-assistant-change-text">
			<span class="cb-assistant-change-what"></span>
			<span class="cb-assistant-change-values"><del class="cb-assistant-change-before"></del> → <span class="cb-assistant-change-after"></span></span>
		</span>
		<a class="cb-assistant-change-show" href="#"><?php echo hsc(KText::_('Show me'));?></a>
	</li>
</template>

<?php // Proposals on the form, in the panel: accept or undo all ?>
<template class="cb-assistant-tpl-proposals">
	<div class="cb-assistant-proposals">
		<button type="button" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-btn-sm cb-assistant-accept-all"></button>
		<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-sm cb-assistant-undo-proposals"><?php echo hsc(KText::_('ASSISTANT_UNDO_ALL', 'Undo all'));?></button>
	</div>
</template>

<?php // Around a field on the form: proposed (violet) or accepted (green, not saved yet). Filled: .cb-assistant-proposal-was ?>
<template class="cb-assistant-tpl-frame">
	<div class="cb-assistant-proposal-head">
		<span class="cb-assistant-proposal-state cb-assistant-proposal-proposed"><?php echo $icon('sparkle');?> <span class="cb-assistant-proposal-by"><?php echo hsc(KText::_('ASSISTANT_PROPOSED', 'Proposed by the assistant'));?></span></span>
		<span class="cb-assistant-proposal-state cb-assistant-proposal-accepted"><?php echo $icon('check');?> <?php echo hsc(KText::_('ASSISTANT_ACCEPTED', 'Accepted – not saved yet'));?></span>
		<span class="cb-assistant-proposal-buttons">
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-xs cb-assistant-proposal-undo"><?php echo $icon('undo');?> <span><?php echo hsc(KText::_('ASSISTANT_UNDO', 'Undo'));?></span></button>
			<button type="button" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-btn-xs cb-assistant-proposal-accept"><?php echo hsc(KText::_('ASSISTANT_ACCEPT', 'Accept'));?></button>
		</span>
	</div>
</template>
<template class="cb-assistant-tpl-was">
	<p class="cb-assistant-proposal-was" data-label-was="<?php echo hsc(KText::_('ASSISTANT_WAS', 'Was: %s'));?>" data-label-from="<?php echo hsc(KText::_('ASSISTANT_FROM', 'from %s'));?>" data-label-empty="<?php echo hsc(KText::_('ASSISTANT_EMPTY', 'empty'));?>"></p>
</template>
<template class="cb-assistant-tpl-pending">
	<span class="cb-assistant-pending" role="status"></span>
</template>

<?php // On the page, beside an outlined part ?>
<template class="cb-assistant-tpl-pointed">
	<span class="cb-assistant-pointed-label"><?php echo $icon('target');?> <?php echo hsc(KText::_('ASSISTANT_SHOWN', 'Shown by the assistant'));?></span>
</template>

<?php // A draft of a legal text: what it is built from, its gaps, Preview and Insert into the editor.
      // Filled: .cb-assistant-draft-title, -lang, -sources, -gaps-title, -gaps ?>
<template class="cb-assistant-tpl-draft">
	<div class="cb-assistant-draft">
		<div class="cb-assistant-draft-head">
			<span class="cb-assistant-draft-title" data-label="<?php echo hsc(KText::_('ASSISTANT_DRAFT_TITLE', '%s – draft'));?>"></span>
			<span class="cb-assistant-draft-lang" data-label="<?php echo hsc(KText::_('ASSISTANT_DRAFT_LANG', '%1$s · %2$s sections'));?>"></span>
		</div>
		<p class="cb-assistant-label-sm"><?php echo hsc(KText::_('ASSISTANT_BUILT_FROM', 'Built from'));?></p>
		<div class="cb-assistant-draft-sources"></div>
		<p class="cb-assistant-draft-gaps-title" data-label="<?php echo hsc(KText::_('ASSISTANT_GAPS', '%s gaps to fill – marked in the text'));?>"></p>
		<ul class="cb-assistant-draft-gaps"></ul>
		<div class="cb-assistant-card-actions">
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-sm cb-assistant-draft-preview"><?php echo $icon('eye');?> <span><?php echo hsc(KText::_('ASSISTANT_PREVIEW', 'Preview'));?></span></button>
			<button type="button" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-btn-sm cb-assistant-draft-insert"><span><?php echo hsc(KText::_('ASSISTANT_INSERT', 'Insert into the editor'));?></span> <?php echo $icon('arrow');?></button>
		</div>
	</div>
</template>

<?php // The draft's preview: sources marked, gaps highlighted. Filled: .cb-assistant-preview-title, -heading, -sub, -text ?>
<template class="cb-assistant-tpl-preview">
	<dialog class="cb-assistant-preview" aria-labelledby="cb-assistant-preview-title">
		<div class="cb-assistant-preview-head">
			<h2 class="cb-assistant-preview-title" id="cb-assistant-preview-title" data-label="<?php echo hsc(KText::_('ASSISTANT_PREVIEW_TITLE', '%s – draft preview'));?>"></h2>
			<button type="button" class="cb-assistant-icon-button cb-assistant-preview-close" aria-label="<?php echo hsc(KText::_('Close'));?>"><?php echo $icon('close');?></button>
		</div>
		<div class="cb-assistant-preview-body">
			<article class="cb-assistant-preview-page">
				<h3 class="cb-assistant-preview-heading"></h3>
				<p class="cb-assistant-preview-sub" data-label="<?php echo hsc(KText::_('ASSISTANT_PREVIEW_SUB', '%1$s · draft of %2$s'));?>"></p>
				<div class="cb-assistant-preview-text"></div>
			</article>
		</div>
		<p class="cb-assistant-preview-note"><?php echo $icon('info');?> <span><?php echo hsc(KText::_('ASSISTANT_NOT_ADVICE', 'Best effort, not legal advice. Please have it checked by your adviser before you publish it.'));?></span></p>
		<div class="cb-assistant-preview-foot">
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-preview-close"><?php echo hsc(KText::_('ASSISTANT_BACK_TO_CHAT', 'Back to the chat'));?></button>
			<button type="button" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-draft-insert"><span><?php echo hsc(KText::_('ASSISTANT_INSERT', 'Insert into the editor'));?></span> <?php echo $icon('arrow');?></button>
		</div>
	</dialog>
</template>

<?php // In the legal text editor, over the inserted draft. Filled: .cb-assistant-legal-banner-text, .cb-assistant-legal-other ?>
<template class="cb-assistant-tpl-legal-banner">
	<div class="cb-assistant-legal-banner" role="status">
		<p class="cb-assistant-legal-banner-text" data-label="<?php echo hsc(KText::_('ASSISTANT_INSERTED', 'Inserted by the assistant. Read it, fill the %s marked gaps, then save.'));?>" data-label-none="<?php echo hsc(KText::_('ASSISTANT_INSERTED_NO_GAPS', 'Inserted by the assistant. Read it, then save.'));?>"></p>
		<div class="cb-assistant-card-actions">
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-sm cb-assistant-legal-remove"><?php echo $icon('undo');?> <span><?php echo hsc(KText::_('ASSISTANT_TAKE_OUT', 'Take it out again'));?></span></button>
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-sm cb-assistant-legal-other" data-label="<?php echo hsc(KText::_('ASSISTANT_ALSO_DRAFT', 'Also draft %s'));?>"><?php echo $icon('sparkle');?> <span></span></button>
		</div>
	</div>
</template>

<?php // The provider did not answer. Filled: .cb-assistant-error-title, .cb-assistant-error-other, .cb-assistant-error-details ?>
<template class="cb-assistant-tpl-down">
	<div class="cb-assistant-card cb-assistant-card-danger cb-assistant-error-down" role="alert">
		<p class="cb-assistant-card-title"><?php echo $icon('alert');?> <span class="cb-assistant-error-title" data-label="<?php echo hsc(KText::_('ASSISTANT_DOWN_TITLE', '%s is not answering right now'));?>"></span></p>
		<p><?php echo hsc(KText::_('ASSISTANT_DOWN_TEXT', 'Their service is overloaded or out of reach. Your message is kept – nothing was changed.'));?></p>
		<div class="cb-assistant-card-actions">
			<button type="button" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-btn-sm cb-assistant-retry"><?php echo $icon('retry');?> <span><?php echo hsc(KText::_('ASSISTANT_TRY_AGAIN', 'Try again'));?></span></button>
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-sm cb-assistant-error-other" data-label="<?php echo hsc(KText::_('ASSISTANT_ASK_OTHER', 'Ask %s instead'));?>" hidden></button>
		</div>
		<details class="cb-assistant-error-more"><summary><?php echo hsc(KText::_('ASSISTANT_DETAILS', 'Details'));?></summary><p class="cb-assistant-error-details"></p></details>
	</div>
</template>

<?php // The provider refused the key. Filled: .cb-assistant-error-text, .cb-assistant-key-label ?>
<template class="cb-assistant-tpl-key">
	<div class="cb-assistant-card cb-assistant-card-danger cb-assistant-error-key" role="alert">
		<p class="cb-assistant-card-title"><?php echo $icon('key');?> <span><?php echo hsc(KText::_('ASSISTANT_KEY_TITLE', 'The key was refused'));?></span></p>
		<p class="cb-assistant-error-text" data-label="<?php echo hsc(KText::_('ASSISTANT_KEY_TEXT', '%s says the key is not valid any more – it may have been deleted in their console.'));?>"></p>
		<form class="cb-assistant-key-form" novalidate>
			<label class="cb-assistant-field-label cb-assistant-key-label" data-label="<?php echo hsc(KText::_('ASSISTANT_KEY_NEW', 'New %s key'));?>"></label>
			<input type="password" class="cb-assistant-field cb-assistant-key-input" autocomplete="off" spellcheck="false" placeholder="sk-…">
			<p class="cb-assistant-connect-result" role="alert" hidden></p>
			<button type="submit" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-btn-sm cb-assistant-key-save">
				<span class="cb-assistant-idle"><?php echo hsc(KText::_('ASSISTANT_CHECK_SAVE', 'Check and save'));?></span>
				<span class="cb-assistant-busy-label"><?php echo hsc(KText::_('SETUP_ASSISTANT_CHECKING', 'Checking…'));?></span>
			</button>
		</form>
		<p class="cb-assistant-key-ask"><?php echo hsc(KText::_('ASSISTANT_KEY_ASK', 'Somebody who may change the settings can enter a new key in Settings › AI.'));?></p>
	</div>
</template>

<?php // The round limit: what is done is kept, Continue carries on. Filled: .cb-assistant-paused-text ?>
<template class="cb-assistant-tpl-paused">
	<div class="cb-assistant-card cb-assistant-card-warning cb-assistant-paused" role="status">
		<p class="cb-assistant-card-title"><?php echo $icon('clock');?> <span><?php echo hsc(KText::_('Paused after a long run'));?></span></p>
		<div class="cb-assistant-paused-text"></div>
		<div class="cb-assistant-card-actions">
			<button type="button" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-btn-sm cb-assistant-continue"><span><?php echo hsc(KText::_('ASSISTANT_CONTINUE', 'Continue'));?></span> <?php echo $icon('arrow');?></button>
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-sm cb-assistant-show-done"><?php echo hsc(KText::_('ASSISTANT_SHOW_DONE', 'Show what is done'));?></button>
		</div>
	</div>
</template>
