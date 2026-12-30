<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What can be translated, with how much of it is open. Exchanged when the language or the source is changed.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
?>
<div class="table-responsive" data-languages-kinds>
	<table class="table align-middle cb-languages-kinds">
		<thead>
			<tr>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_WHAT', 'What'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_WHICH_TEXTS', 'Which texts'));?></th>
				<th scope="col" class="text-end"><?php echo hsc(KText::_('CBX_TRANSLATE_TEXTS', 'Texts'));?></th>
				<th scope="col" class="text-end"><?php echo hsc(KText::_('CBX_TRANSLATE_CHARACTERS', 'Characters'));?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($this->kinds as $kind) { ?>
				<tr>
					<th scope="row">
						<div class="form-check mb-0">
							<input class="form-check-input" type="checkbox" name="groups" id="cb-languages-kind-<?php echo hsc($kind['group']);?>" value="<?php echo hsc($kind['group']);?>" data-count="<?php echo (int) $kind['count'];?>" data-characters="<?php echo (int) $kind['characters'];?>"<?php echo $kind['isChosen'] ? ' checked' : '';?>>
							<label class="form-check-label" for="cb-languages-kind-<?php echo hsc($kind['group']);?>"><?php echo hsc($kind['title']);?></label>
						</div>
					</th>
					<td><?php echo hsc($kind['about']);?></td>
					<?php if ($kind['group'] === 'addresses') { ?>
						<td class="text-end" colspan="2"><span class="text-muted"><?php echo hsc(KText::_('CBX_TRANSLATE_NO_AI_NEEDED', 'no AI needed'));?></span></td>
					<?php } else { ?>
						<td class="text-end"><?php echo hsc($this->formatNumber($kind['count']));?></td>
						<td class="text-end"><?php echo hsc($this->formatNumber($kind['characters']));?></td>
					<?php } ?>
				</tr>
			<?php } ?>
		</tbody>
	</table>
</div>
