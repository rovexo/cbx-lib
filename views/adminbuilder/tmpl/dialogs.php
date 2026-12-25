<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What configbox/builder copies into the page: the dialog before deleting, the chip for what was pointed at, the tag
 * on what is new, and the texts it shows.
 *
 * @var $this ConfigboxViewAdminbuilder
 */
?>
<template id="cb-dialog-builder-delete">
	<div class="cb-content cb-dialog-host">
		<div class="modal fade" tabindex="-1" aria-labelledby="cb-dialog-builder-delete-title" aria-describedby="cb-dialog-builder-delete-text" aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered">
				<div class="modal-content">
					<div class="modal-header">
						<h2 class="modal-title" id="cb-dialog-builder-delete-title"><?php echo hsc(KText::_('BUILDER_DELETE_TITLE', 'Delete it?'));?></h2>
					</div>
					<div class="modal-body">
						<p class="cb-dialog-text" id="cb-dialog-builder-delete-text"></p>
					</div>
					<div class="modal-footer">
						<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo hsc(KText::_('Keep'));?></button>
						<button type="button" class="cb-btn cb-btn-primary cb-dialog-confirm"><?php echo hsc(KText::_('Delete'));?></button>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>

<template id="cb-dialog-builder-discard">
	<div class="cb-content cb-dialog-host">
		<div class="modal fade" tabindex="-1" aria-labelledby="cb-dialog-builder-discard-title" aria-describedby="cb-dialog-builder-discard-text" aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered">
				<div class="modal-content">
					<div class="modal-header">
						<h2 class="modal-title" id="cb-dialog-builder-discard-title"><?php echo hsc(KText::_('BUILDER_DISCARD_TITLE', 'Discard the working copy?'));?></h2>
					</div>
					<div class="modal-body">
						<p class="cb-dialog-text" id="cb-dialog-builder-discard-text"></p>
					</div>
					<div class="modal-footer">
						<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo hsc(KText::_('Keep'));?></button>
						<button type="button" class="cb-btn cb-btn-primary cb-dialog-confirm"><?php echo hsc(KText::_('BUILDER_DISCARD_COPY', 'Discard'));?></button>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>

<?php // In the panel, so it looks like the panel's own chip (.cb-assistant-context-chip), not like the shop ?>
<template id="cb-builder-chip">
	<div class="cb-builder-chip cb-assistant-context-chip">
		<span class="cb-builder-chip-text cb-assistant-context-text"></span>
		<button type="button" class="cb-builder-chip-remove cb-assistant-context-remove" aria-label="<?php echo hsc(KText::_('BUILDER_CHIP_REMOVE', 'Do not refer to it'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
	</div>
</template>

<template id="cb-builder-new">
	<span class="cb-builder-new"><?php echo hsc(KText::_('BUILDER_NEW', 'New'));?></span>
</template>

<template id="cb-builder-hidden">
	<span class="cb-builder-new cb-builder-hidden"><?php echo hsc(KText::_('BUILDER_HIDDEN', 'Hidden'));?></span>
</template>

<template id="cb-builder-unreleased-note">
	<span class="cb-builder-unreleased-note"><?php echo hsc(KText::_('BUILDER_BUY_LATER', 'Can be bought once released'));?></span>
</template>

<template id="cb-builder-texts">
	<span data-key="translate"><?php echo hsc(KText::_('BUILDER_TRANSLATE_REQUEST', 'Some texts of this product are missing in these languages: %s. Please translate them.'));?></span>
	<span data-key="placeholder"><?php echo hsc(KText::_('BUILDER_POINTED_PLACEHOLDER', 'What should change here?'));?></span>
</template>
