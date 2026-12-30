<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminsetupassistant
 *
 * One role of a step (ConfigboxSetupAssistant::getRoleView()) as one compact row: what it is, who holds it now
 * (chips) and "Change", which opens the people picker over the step (part role_picker, configbox/setupRolePicker):
 * You / Somebody else (search every account) / (Keep as it is) / Nobody yet / Decide later. Further rows (a kind
 * of approval with people of its own) sit behind "Somebody else for one kind of request", each a list with
 * "The same as for all". Every row - main or kind - is the same compact row with its own "Change"; data-kinds names
 * what its picker offers (you, other, supervisor - other, labelled for the recommendations' supervisor - keep, same,
 * nobody, none, later).
 *
 * Posted as roles[<role>__<row>] (a choice word, a hidden input the picker sets); "You" and "Somebody else" post
 * `other` and the accounts in roles_other[<role>__<row>], comma-separated: a row with data-several="1" (the approvers,
 * the people who price quotes, a recommendations' group) takes several people, the recommendations' supervisor one.
 * data-holders carries the people the row names now (id, name, email, isYou) for the picker.
 *
 * The recommendations' role (ROLE_RECOMMENDATIONS) differs in three ways: the first row (the
 * supervisor) also offers "No supervisor", its group rows are always shown and offer "Nobody yet"
 * instead of "Same as above", and an account that cannot open the back office is marked - the
 * recommendations are worked there.
 */

$roleView = $this->roleView;
$role = $roleView['role'];
$candidates = $roleView['candidates'];
$youAccount = null;
$others = array();

foreach ($candidates as $id => $candidate) {
	if ($candidate->isYou) {
		$youAccount = $candidate;
	}
	else {
		$others[$id] = $candidate;
	}
}

$isRecommendations = ($role === ConfigboxSetupAssistant::ROLE_RECOMMENDATIONS);


$mainRows = array();
$kindRows = array();
foreach ($roleView['rows'] as $row) {
	if ($row['main']) {
		$mainRows[] = $row;
	}
	else {
		$kindRows[] = $row;
	}
}
$kindsId = 'cb-sa-role-kinds-'.$role;
// "Somebody else" and the kinds' lists search every account of the site as the owner types; where the back office has users
// of its own (Magento), those.
$searchUrl = ($isRecommendations || ConfigboxBackOfficeAccounts::areSeparate()) ? ConfigboxBackOfficeAccounts::getSearchUrl() : KLink::getRoute('index.php?option=com_configbox&controller=adminpicker&task=accounts&output_mode=view_only', false);
// Open when a kind names people of its own already, so the page does not hide what is set. The
// recommendations' groups are part of the question and always shown.
$kindsOpen = $isRecommendations;
foreach ($kindRows as $row) {
	if ($row['selected'] !== ConfigboxSetupAssistant::CHOICE_SAME) {
		$kindsOpen = true;
	}
}
$initials = function ($name) {
	$words = preg_split('/\s+/', trim((string) $name)) ?: array();
	$letters = '';
	foreach (array_slice($words, 0, 2) as $word) {
		$letters .= mb_strtoupper(mb_substr($word, 0, 1));
	}
	return $letters;
};
$choiceTexts = array(
	ConfigboxSetupAssistant::CHOICE_LATER => KText::_('SETUP_ROLE_LATER', 'Decide later'),
	ConfigboxSetupAssistant::CHOICE_NOBODY => KText::_('SETUP_ROLE_NOBODY', 'Nobody yet'),
	ConfigboxSetupAssistant::CHOICE_NONE => KText::_('SETUP_ROLE_RECOMMENDATIONS_EACH_GROUP', 'Each group gets its own'),
);
// What the picker needs to know about this role (configbox/setupRolePicker reads it)
$pickerData = array(
	'question' => $roleView['question'],
	'searchUrl' => $searchUrl,
	'you' => $youAccount ? array('id' => (string) $youAccount->id, 'name' => $youAccount->name, 'email' => $youAccount->email) : null,
	'others' => array_values(array_map(function ($candidate) { return array('id' => (string) $candidate->id, 'name' => $candidate->name, 'email' => $candidate->email, 'groups' => ConfigboxApprovalRecipients::getAccountGroupsText($candidate->id), 'note' => !empty($candidate->noBackOffice) ? KText::_('ACCOUNT_LIST_NO_BACKOFFICE', 'Cannot open the back office') : ''); }, $others)),
	'groupTitle' => $roleView['cannotGive'] === '' ? $roleView['groupTitle'] : '',
	'recommendations' => $isRecommendations,
);
?>
<fieldset class="cb-sa-role" data-role="<?php echo hsc($role);?>" data-picker="<?php echo hsc(json_encode($pickerData));?>">

	<?php foreach ($mainRows as $row) {
		$field = $role.'__'.$row['key'];
		$selected = (string) $row['selected'];
		$isAccount = !empty($row['accounts']);
		$holders = $isAccount ? $row['accounts'] : (($selected === ConfigboxSetupAssistant::CHOICE_KEEP && $row['keepLabel'] !== '') ? array_map(function ($name) { return array('name' => $name, 'isYou' => false); }, explode(', ', $row['keepLabel'])) : array());
		?>
		<div class="cb-sa-field cb-sa-role-row" data-property="<?php echo hsc('role-'.$field);?>" data-label="<?php echo hsc($roleView['rowTitle']);?>" data-field="<?php echo hsc($field);?>" data-keep-label="<?php echo hsc($row['keepLabel']);?>" data-kinds="<?php echo hsc($isRecommendations ? 'supervisor,none,later' : 'you,other,keep,nobody,later');?>" data-several="<?php echo $row['several'] ? '1' : '0';?>" data-holders="<?php echo hsc(json_encode($row['accounts']));?>">
			<div class="cb-sa-role-main">
				<legend class="cb-sa-role-title"><?php echo hsc($roleView['rowTitle']);?><?php if (count($mainRows) > 1) { ?> – <?php echo hsc($row['label']);?><?php } ?></legend>
				<?php if ($roleView['description'] !== '') { ?><p class="cb-sa-role-desc"><?php echo hsc($roleView['description']);?></p><?php } ?>
				<?php if ($role === ConfigboxSetupAssistant::ROLE_PRICERS) { $this->inRoleRow = true; $this->renderView('role_pricers_mode'); $this->inRoleRow = false; } ?>
				<div class="cb-sa-role-holders" aria-live="polite">
					<?php if ($holders) { foreach ($holders as $holder) { ?>
						<span class="cb-sa-chip"><span class="cb-sa-avatar" aria-hidden="true"><?php echo hsc($initials($holder['name']));?></span><?php echo hsc($holder['isYou'] ? sprintf(KText::_('SETUP_ROLE_YOU_NAME', 'You – %s'), $holder['name']) : $holder['name']);?></span>
					<?php } } elseif (isset($choiceTexts[$selected])) { ?>
						<span class="badge <?php echo ($selected === ConfigboxSetupAssistant::CHOICE_LATER) ? 'text-bg-warning' : 'text-bg-secondary';?> cb-sa-role-choice"><?php echo hsc($choiceTexts[$selected]);?></span>
					<?php } ?>
				</div>
			</div>
			<?php if ($this->mayAct) { ?>
				<button type="button" class="btn btn-outline-secondary cb-sa-role-change" data-field="<?php echo hsc($field);?>"><span class="fa fa-pencil-alt" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHANGE', 'Change');?><span class="visually-hidden"> – <?php echo hsc($roleView['rowTitle']);?></span></button>
			<?php } ?>
			<input type="hidden" class="cb-sa-role-value" name="<?php echo hsc('roles['.$field.']');?>" value="<?php echo hsc($isAccount ? 'other' : $selected);?>">
			<input type="hidden" class="cb-sa-role-other" name="<?php echo hsc('roles_other['.$field.']');?>" value="<?php echo hsc($isAccount ? $selected : '');?>">
			<div class="cb-sa-field-error text-danger" role="alert"></div>
		</div>
	<?php } ?>

	<?php if ($kindRows) { ?>
		<div class="cb-sa-role-kinds">
			<button type="button" class="btn btn-link cb-disclosure cb-sa-role-kinds-toggle" aria-expanded="<?php echo $kindsOpen ? 'true' : 'false';?>" aria-controls="<?php echo hsc($kindsId);?>">
				<?php echo hsc($isRecommendations ? KText::_('SETUP_ROLE_RECOMMENDATIONS_GROUPS', 'The people for each group') : sprintf(KText::_('SETUP_ROLE_KINDS_TOGGLE_SHORT', 'Somebody else for one kind of request · %d kinds'), count($kindRows)));?>
			</button>
			<div class="cb-sa-role-kinds-body" id="<?php echo hsc($kindsId);?>"<?php echo $kindsOpen ? '' : ' hidden';?>>
				<?php foreach ($kindRows as $row) {
					$field = $role.'__'.$row['key'];
					$selected = (string) $row['selected'];
					$isAccount = !empty($row['accounts']);
					$holders = $isAccount ? $row['accounts'] : (($selected === ConfigboxSetupAssistant::CHOICE_KEEP && $row['keepLabel'] !== '') ? array_map(function ($name) { return array('name' => $name, 'isYou' => false); }, explode(', ', $row['keepLabel'])) : array());
					// The recommendations' groups: somebody or nobody yet; the approvals' kinds: the same as for all, keep, somebody
					$kinds = $isRecommendations ? array('you', 'other', 'nobody') : array('same', 'you', 'other', 'keep');
					?>
					<div class="cb-sa-field cb-sa-role-row cb-sa-role-row--kind cb-sa-role-kind" data-property="<?php echo hsc('role-'.$field);?>" data-label="<?php echo hsc($row['label']);?>" data-field="<?php echo hsc($field);?>" data-keep-label="<?php echo hsc($row['keepLabel']);?>" data-kinds="<?php echo hsc(implode(',', $kinds));?>" data-question="<?php echo hsc($row['label']);?>" data-several="<?php echo $row['several'] ? '1' : '0';?>" data-holders="<?php echo hsc(json_encode($row['accounts']));?>">
						<div class="cb-sa-role-main">
							<p class="cb-sa-role-title"><?php echo hsc($row['label']);?></p>
							<div class="cb-sa-role-holders" aria-live="polite">
								<?php if ($holders) { foreach ($holders as $holder) { ?>
									<span class="cb-sa-chip"><span class="cb-sa-avatar" aria-hidden="true"><?php echo hsc($initials($holder['name']));?></span><?php echo hsc($holder['isYou'] ? sprintf(KText::_('SETUP_ROLE_YOU_NAME', 'You – %s'), $holder['name']) : $holder['name']);?></span>
								<?php } } elseif ($selected === ConfigboxSetupAssistant::CHOICE_SAME) { ?>
									<span class="badge text-bg-secondary cb-sa-role-choice"><?php echo KText::_('SETUP_ROLE_SAME_FOR_ALL', 'The same as for all');?></span>
								<?php } else { ?>
									<span class="badge text-bg-secondary cb-sa-role-choice"><?php echo KText::_('SETUP_ROLE_NOBODY', 'Nobody yet');?></span>
								<?php } ?>
							</div>
						</div>
						<?php if ($this->mayAct) { ?>
							<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-role-change" data-field="<?php echo hsc($field);?>"><span class="fa fa-pencil-alt" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHANGE', 'Change');?><span class="visually-hidden"> – <?php echo hsc($row['label']);?></span></button>
						<?php } ?>
						<input type="hidden" class="cb-sa-role-value" name="<?php echo hsc('roles['.$field.']');?>" value="<?php echo hsc($isAccount ? 'other' : $selected);?>">
						<input type="hidden" class="cb-sa-role-other" name="<?php echo hsc('roles_other['.$field.']');?>" value="<?php echo hsc($isAccount ? $selected : '');?>">
						<div class="cb-sa-field-error text-danger" role="alert"></div>
					</div>
				<?php } ?>
			</div>
		</div>
	<?php } ?>

</fieldset>
