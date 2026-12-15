<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyPartnerapplicationfields
 *
 * One row per piece of company data, grouped under the headings the application form itself uses.
 * What is shown is what is in effect (a field nobody chose for shows its default); the company
 * name is locked to "Required".
 */

$modeLabels = array(
	'required' => KText::_('COMMERCE2_PARTNER_FIELD_MODE_REQUIRED', 'Required'),
	'optional' => KText::_('COMMERCE2_PARTNER_FIELD_MODE_OPTIONAL', 'Optional'),
	'hidden'   => KText::_('COMMERCE2_PARTNER_FIELD_MODE_HIDDEN', 'Not asked'),
);

$fields = ConfigboxCommerce2Partner::getApplicationFields(false);
$name = $this->propertyName;
?>
<table class="cb-application-fields">
	<thead>
		<tr>
			<th scope="col"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_FIELD', 'Company data');?></th>
			<?php foreach ($modeLabels as $label) { ?>
				<th scope="col" class="cb-application-field-mode"><?php echo hsc($label);?></th>
			<?php } ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach (ConfigboxCommerce2Partner::getApplicationSections() as $sectionKey => $sectionTitle) {

			$inSection = array();
			foreach ($fields as $field) {
				if ($field['section'] === $sectionKey) {
					$inSection[] = $field;
				}
			}

			if (!$inSection) {
				continue;
			}
			?>
			<tr class="cb-application-section"><th scope="colgroup" colspan="4"><?php echo hsc($sectionTitle);?></th></tr>

			<?php foreach ($inSection as $field) { ?>
				<tr class="cb-application-field" data-field="<?php echo hsc($field['name']);?>">
					<td><?php echo hsc($field['label']);?></td>
					<?php foreach ($modeLabels as $mode => $modeLabel) { ?>
						<td class="cb-application-field-mode">
							<input type="radio"
								name="<?php echo hsc($name.'['.$field['name'].']');?>"
								value="<?php echo hsc($mode);?>"
								aria-label="<?php echo hsc($field['label'].': '.$modeLabel);?>"
								<?php echo ($field['mode'] === $mode) ? 'checked="checked"' : '';?>
								<?php echo $field['locked'] ? 'disabled="disabled"' : '';?> />
						</td>
					<?php } ?>
				</tr>
			<?php } ?>

		<?php } ?>
	</tbody>
</table>
