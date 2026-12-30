<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One text of the list (row of a table). The script fills it again after each step.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
$text = $this->text;
$isRich = $text->isRich();
$field = 'cb-languages-text-'.str_replace(':', '-', $text->getId());
?>
<tr class="cb-languages-text" data-translation-text="<?php echo hsc(json_encode($text->toArray()));?>">
	<td>
		<?php if ($text->title !== '') { ?><strong><?php echo hsc($text->title);?></strong><br><?php } ?>
		<span class="text-muted"><?php echo hsc($text->place);?></span>
	</td>
	<td>
		<div class="cb-languages-source"><?php echo $isRich ? hsc(trim(html_entity_decode(strip_tags(str_replace('<', ' <', $text->source)), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) : nl2br(hsc($text->source));?></div>
		<?php foreach ($text->others as $tag => $other) { ?>
			<span class="text-muted"><?php echo hsc(KenedoLanguageHelper::getLabel($tag));?>: <?php echo hsc(mb_strimwidth(trim(html_entity_decode(strip_tags($other), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 160, '…'));?></span><br>
		<?php } ?>
	</td>
	<td data-translation-editor data-label="<?php echo hsc($this->language['name'].': '.$text->place);?>" data-field-id="<?php echo hsc($field);?>"></td>
	<td class="text-end" data-translation-actions></td>
</tr>
