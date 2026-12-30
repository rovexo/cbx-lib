<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Names that stay as they are and terms with a fixed translation, one column per language.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
$tags = array_filter(array_map(function($language) { return $language['isMain'] ? '' : $language['name']; }, $this->languages));
?>
<div class="cb-toolbar">
	<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
	<div class="cb-task-buttons"><button type="button" class="btn btn-primary" data-languages-add-word><?php echo hsc(KText::_('CBX_TRANSLATE_ADD_WORD', 'Add a word'));?></button></div>
</div>
<?php $this->renderView('tabs');?>
<p class="cb-languages-intro"><?php echo hsc(KText::_('CBX_TRANSLATE_WORDS_INTRO', 'Names that stay as they are, and terms you always want translated the same way.'));?></p>

<form method="post" action="#" class="cb-languages-words">
	<div class="table-responsive">
		<table class="table align-middle">
			<thead><tr>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_WORD', 'Word'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_STAYS', 'Stays as it is'));?></th>
				<?php foreach ($tags as $name) { ?><th scope="col"><?php echo hsc($name);?></th><?php } ?>
				<th scope="col"><span class="visually-hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_REMOVE', 'Remove'));?></span></th>
			</tr></thead>
			<tbody>
				<?php
				$rows = array();
				foreach ($this->words as $word => $entry) {
					$rows[] = array((string) $word, $entry['stays'], $entry['translations']);
				}
				if (count($rows) === 0) {
					$rows[] = array('', false, array());
				}
				// The last one is the pattern for new rows
				$rows[] = array('', false, array());
				foreach ($rows as $index => $row) {
					$isPattern = ($index === count($rows) - 1);
					if ($isPattern) { echo '</tbody></table></div><template data-languages-word-pattern><table><tbody>'; }
					?>
					<tr data-languages-word>
						<td><input type="text" class="form-control" maxlength="190" data-word value="<?php echo hsc($row[0]);?>" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_WORD', 'Word'));?>"></td>
						<td><input type="checkbox" class="form-check-input" data-stays aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_STAYS', 'Stays as it is'));?>"<?php echo $row[1] ? ' checked' : '';?>></td>
						<?php foreach ($tags as $tag => $name) { ?>
							<td><input type="text" class="form-control" data-tag="<?php echo hsc($tag);?>" value="<?php echo hsc($row[2][$tag] ?? '');?>" placeholder="<?php echo hsc(KText::_('CBX_TRANSLATE_AI_DECIDES', 'AI decides'));?>" aria-label="<?php echo hsc($name);?>"<?php echo $row[1] ? ' disabled' : '';?>></td>
						<?php } ?>
						<td class="text-end"><button type="button" class="btn btn-link btn-sm" data-languages-remove-word><?php echo hsc(KText::_('CBX_TRANSLATE_REMOVE', 'Remove'));?></button></td>
					</tr>
					<?php if ($isPattern) { echo '</tbody></table></template>'; }
				} ?>
	<div class="d-flex flex-wrap align-items-center gap-3">
		<button type="submit" class="btn btn-primary" data-languages-once-ready disabled="disabled"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span><?php echo hsc(KText::_('CBX_TRANSLATE_SAVE', 'Save'));?></button>
		<span class="text-muted" data-languages-words-status role="status"><?php echo hsc(KText::_('CBX_TRANSLATE_WORDS_LATER', 'Texts that are already translated stay as they are.'));?></span>
	</div>
	<ul class="cb-languages-changed-words" data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_WORD_ELSEWHERE', '“%1$s” is saved for “%2$s”. Texts that use another word can be translated again.'));?>" data-action="<?php echo hsc(KText::_('CBX_TRANSLATE_WORD_AGAIN', 'Translate them again'));?>" data-done="<?php echo hsc(KText::_('CBX_TRANSLATE_WORD_SENT', '%s texts will be translated again.'));?>"></ul>
</form>
