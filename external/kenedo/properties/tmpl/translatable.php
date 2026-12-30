<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A text with its translations. The store's default language comes first and is the only one that has to be filled in;
 * up to three more languages show, the others are folded (`is-folded`, shown while .cb-translatable has `is-open`).
 *
 * The parts are files of their own, each can be overridden alone: translatable_fold.php (the line that unfolds),
 * translatable_translate.php (the button that fills in the translations with AI) and translatable_billed.php (which
 * model does it). Folding and translating: configbox/translateField.
 *
 * The language switchers name each language in itself ("English", "Deutsch"), with its lang attribute, as a language
 * picker does; the field labels for screen readers name it in the reader's language.
 *
 * @var $this KenedoPropertyTranslatable
 */
$languages = KenedoLanguageHelper::getFormLanguages();
$required = $this->isRequired() ? $this->getRequiredLanguages() : array();
$mainTag = (string) array_key_first($languages);
$hasSeveral = count($languages) > 1;
$optionTags = $this->getPropertyDefinition('optionTags');
$isLong = isset($optionTags['USE_TEXTAREA']) || isset($optionTags['USE_HTMLEDITOR']);

$fields = array();
foreach ($languages as $tag => $language) {
	$key = KenedoLanguageHelper::getTranslationKey($this->propertyName, $tag);
	$text = (string) ($this->data->$key ?? '');
	$fields[$tag] = array(
		'key' => $key,
		'text' => $text,
		'classes' => ($tag === $mainTag ? ' is-default' : '').(isset($required[$tag]) ? ' is-required' : '').(count($fields) >= $this::LANGUAGES_SHOWN ? ' is-folded' : ''),
		'isEmpty' => trim($text) === '',
	);
}

$id = 'cb-translatable-'.$this->model->getModelName().'-'.$this->propertyName;
?>
<div class="cb-translatable<?php echo $isLong ? ' cb-translatable-textarea' : '';?>" id="<?php echo hsc($id);?>">
	<?php if ($isLong) { ?>

		<?php if ($hasSeveral) { ?>
			<div class="cb-lang-switchers">
				<?php foreach ($languages as $tag => $language) { ?>
					<button type="button" class="cb-lang-switcher<?php echo $fields[$tag]['classes'].($tag === $mainTag ? ' active' : '');?>" data-target="<?php echo hsc($fields[$tag]['key']);?>" aria-pressed="<?php echo ($tag === $mainTag) ? 'true' : 'false';?>">
						<span class="cb-lang-switcher-name" lang="<?php echo hsc($tag);?>"><?php echo hsc(KenedoLanguageHelper::getLabel($language, $tag));?></span>
						<?php if ($tag !== $mainTag) { ?>
							<span class="cb-translation-empty"<?php echo $fields[$tag]['isEmpty'] ? '' : ' hidden';?>><?php echo hsc(KText::_('CBX_TRANSLATED_EMPTY', 'empty'));?></span>
							<span class="cb-translation-tag cb-translation-new" hidden><?php echo hsc(KText::_('CBX_TRANSLATED_NEW_SHORT', 'AI'));?></span>
						<?php } ?>
					</button>
				<?php } ?>
			</div>
		<?php } ?>

		<div class="cb-translations cb-translations--textarea">
			<?php foreach ($languages as $tag => $language) { ?>
				<div class="cb-translation<?php echo $fields[$tag]['classes'];?>" id="translation-<?php echo hsc($fields[$tag]['key']);?>" data-language="<?php echo hsc($tag);?>" style="display:<?php echo ($tag === $mainTag) ? 'block' : 'none';?>">
					<?php
					if (isset($optionTags['USE_TEXTAREA'])) {
						?>
						<textarea class="form-control text_area" name="<?php echo hsc($fields[$tag]['key']);?>" id="<?php echo hsc($fields[$tag]['key']);?>"><?php echo hsc($fields[$tag]['text']);?></textarea>
						<?php
					}
					else {
						$width = ($this->getPropertyDefinition('editorWidth')) ? $this->getPropertyDefinition('editorWidth') : '100%';
						$height = ($this->getPropertyDefinition('editorHeight')) ? $this->getPropertyDefinition('editorHeight') : '400px';
						echo KenedoPlatform::p()->renderHtmlEditor($fields[$tag]['key'], $fields[$tag]['text'], $width, $height, '40', '5');
					}
					?>
					<div class="clear-left"></div>
				</div>
			<?php } ?>
		</div>

	<?php } else { ?>

		<div class="cb-translations row">
			<?php
			foreach ($languages as $tag => $language) {
				$label = $this->getPropertyDefinition('label').($hasSeveral ? ' - '.KenedoLanguageHelper::getLabel($language) : '');
				?>
				<div class="cb-translation col-md-6<?php echo $fields[$tag]['classes'];?>" id="translation-<?php echo hsc($fields[$tag]['key']);?>" data-language="<?php echo hsc($tag);?>">
					<div class="cb-translation-head">
						<label class="cb-translation-label" for="<?php echo hsc($fields[$tag]['key']);?>"><?php echo $this->getPropertyDefinition('tooltip') ? KenedoHtml::getTooltip(hsc($label), $this->getPropertyDefinition('tooltip')) : hsc($label);?></label>
						<?php if ($hasSeveral && $tag === $mainTag) { ?>
							<span class="cb-translation-tag"><?php echo hsc(KText::_('CBX_TRANSLATED_DEFAULT', 'Default'));?></span>
						<?php } elseif ($hasSeveral) { ?>
							<span class="cb-translation-tag cb-translation-new" hidden><?php echo hsc(KText::_('CBX_TRANSLATED_NEW', 'AI, not saved'));?></span>
						<?php } ?>
					</div>
					<input class="form-control" type="text" name="<?php echo hsc($fields[$tag]['key']);?>" id="<?php echo hsc($fields[$tag]['key']);?>" value="<?php echo hsc($fields[$tag]['text']);?>" />
				</div>
				<?php
			}
			?>
		</div>

	<?php } ?>

	<?php
	$isOffered = $this->isTranslationOffered();
	$folded = array_slice($fields, $this::LANGUAGES_SHOWN);
	if ($folded || $isOffered) {
		?>
		<div class="cb-translations-tools">
			<?php
			if ($folded) {
				echo $this->renderPart('fold', array('id' => $id, 'count' => count($folded), 'empty' => count(array_filter(array_column($folded, 'isEmpty')))));
			}
			if ($isOffered) {
				echo $this->renderPart('translate', array(
					'langType' => (int) $this->getPropertyDefinition('langType'),
					'titleField' => KenedoLanguageHelper::getTranslationKey('title', $mainTag),
					'mainLanguage' => KenedoLanguageHelper::getLabel($languages[$mainTag]),
					'isMainEmpty' => $fields[$mainTag]['isEmpty'],
				));
			}
			?>
		</div>
		<?php
	}
	?>
</div>
