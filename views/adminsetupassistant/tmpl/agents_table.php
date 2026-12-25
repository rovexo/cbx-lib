<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The customers' AI agents step: the three kinds of account as one table - a row each (personal accounts, company
 * accounts, sales partners), a radio button each for Always allowed / On request / Not allowed. Drawn in the place of
 * the fields agent_access_personal, agent_access_company and agent_access_partners (step fieldsInPart); posted under
 * their own names, so storing and checking them is the fields' own.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$rows = array(
	'agent_access_personal' => KText::_('SETUP_AGENTS_ROW_PERSONAL', 'Personal accounts'),
	'agent_access_company' => KText::_('SETUP_AGENTS_ROW_COMPANY', 'Company accounts'),
	'agent_access_partners' => KText::_('SETUP_AGENTS_ROW_PARTNERS', 'Sales partners'),
);
$modes = ConfigboxAgentAccess::getModes();
$shown = array();
foreach ($rows as $name => $label) {
	if (isset($this->properties[$name])) {
		$property = $this->properties[$name];
		$property->setData($this->record);
		if ($property->isVisible() && $property->applies($this->record)) {
			$shown[$name] = $label;
		}
	}
}
if (!$shown) {
	return;
}
?>
<div class="cb-sa-agents">
	<table class="table cb-sa-agents-table">
		<thead>
			<tr>
				<th scope="col"><?php echo KText::_('SETUP_AGENTS_FOR', 'AI agents for');?></th>
				<?php foreach ($modes as $mode => $modeLabel) { ?>
					<th scope="col" class="cb-sa-agents-mode"><?php echo hsc($modeLabel);?></th>
				<?php } ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($shown as $name => $label) {
				$value = isset($this->record->{$name}) && (string) $this->record->{$name} !== '' ? (string) $this->record->{$name} : (string) $this->properties[$name]->getPropertyDefinition('default', '');
				$rowId = 'cb-sa-agents-'.$name;
				?>
				<tr class="cb-sa-field cb-sa-agents-row" data-property="<?php echo hsc($name);?>" data-label="<?php echo hsc($label);?>">
					<th scope="row" id="<?php echo hsc($rowId);?>"><?php echo hsc($label);?></th>
					<?php foreach ($modes as $mode => $modeLabel) { ?>
						<td class="cb-sa-agents-mode">
							<input type="radio" class="form-check-input" name="<?php echo hsc($name);?>" value="<?php echo hsc($mode);?>"<?php echo ($value === (string) $mode) ? ' checked' : '';?> aria-label="<?php echo hsc($label.': '.$modeLabel);?>">
						</td>
					<?php } ?>
				</tr>
			<?php } ?>
		</tbody>
	</table>
	<div class="cb-sa-field-error text-danger" role="alert"></div>
</div>
