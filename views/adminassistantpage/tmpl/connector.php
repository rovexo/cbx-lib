<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The first two steps in the Claude app: its window "Add custom connector" and what goes in it ($this->connector).
 *
 * @var ConfigboxViewAdminassistantpage $this
 */
$rows = array(
	array(KText::_('ASSISTANT_APP_FIELD_URL', 'Server URL'), $this->connector['url'], ''),
	array(KText::_('ASSISTANT_APP_FIELD_NAME', 'Name'), $this->connector['name'], ''),
	array(KText::_('ASSISTANT_APP_FIELD_SIGN_IN', 'Sign-in method'), '', 'OAuth. '.$this->connector['signIn']),
	array(KText::_('ASSISTANT_APP_FIELD_CLIENT', 'OAuth client'), '', KText::_('ASSISTANT_APP_FIELD_CLIENT_TEXT', 'Leave it as it is. Claude registers itself with your store.')),
	array(KText::_('ASSISTANT_APP_FIELD_OTHER', 'Other options'), '', KText::_('ASSISTANT_APP_FIELD_OTHER_TEXT', 'Leave them empty.')),
);
?>
<li>
	<strong><?php echo hsc(KText::_('ASSISTANT_APP_CONNECTOR_OPEN', 'Open “Add custom connector” in Claude'));?></strong>
	<p><?php echo hsc(KText::_('ASSISTANT_APP_CONNECTOR_OPEN_TEXT', 'In the Claude app or on claude.ai: Plugins › Add › custom connector. In a company account an owner may have to add it first.'));?></p>
</li>
<li>
	<strong><?php echo hsc(KText::_('ASSISTANT_APP_CONNECTOR_ENTER', 'Enter these values'));?></strong>
	<table class="cb-assistant-app-fields">
		<?php foreach ($rows as list($label, $value, $text)) { ?>
		<tr>
			<th scope="row"><?php echo hsc($label);?></th>
			<td>
				<?php if ($value !== '') { ?>
				<div class="cb-assistant-app-copy">
					<code><?php echo hsc($value);?></code>
					<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-copy-button"><?php echo ConfigboxViewAdminassistant::getIcon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_COPY', 'Copy'));?></span></button>
				</div>
				<?php } else { echo hsc($text); } ?>
			</td>
		</tr>
		<?php } ?>
	</table>
	<p><?php echo hsc(KText::_('ASSISTANT_APP_CONNECTOR_ADD', 'Press “Add”, and then “Connect” if Claude shows it.'));?></p>
</li>
