<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The line that shows the folded languages of a translatable field and folds them again. configbox/translateField
 * writes it anew when the number of empty ones changes, with the texts in data-texts.
 *
 * @var $this KenedoPropertyTranslatable
 * @var array $values id (of the field's element), count (of the folded languages), empty (how many of them are)
 */
$texts = array(
	'one' => KText::_('CBX_TRANSLATED_ONE_MORE', '1 more language'),
	'oneEmpty' => KText::_('CBX_TRANSLATED_ONE_MORE_EMPTY', '1 more language, empty'),
	'more' => KText::_('CBX_TRANSLATED_MORE', '%s more languages'),
	'allEmpty' => KText::_('CBX_TRANSLATED_MORE_ALL_EMPTY', '%s more languages, all empty'),
	'someEmpty' => KText::_('CBX_TRANSLATED_MORE_SOME_EMPTY', '%1$s more languages, %2$s empty'),
	'fewer' => KText::_('CBX_TRANSLATED_FEWER', 'Show fewer languages'),
);

if ($values['count'] === 1) {
	$which = $values['empty'] ? 'oneEmpty' : 'one';
}
else {
	$which = ($values['empty'] === 0) ? 'more' : (($values['empty'] === $values['count']) ? 'allEmpty' : 'someEmpty');
}
?>
<button type="button" class="cb-translations-fold" aria-expanded="false" aria-controls="<?php echo hsc($values['id']);?>" data-texts="<?php echo hsc(json_encode($texts));?>">
	<span class="cb-translations-fold-text"><?php echo hsc(sprintf($texts[$which], $values['count'], $values['empty']));?></span>
</button>
