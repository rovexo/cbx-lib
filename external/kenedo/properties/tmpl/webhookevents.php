<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyWebhookevents
 *
 * One checkbox per event, grouped the way the store thinks - orders, customers, catalog,
 * materials - each with what it carries, because "order.status_changed" says less than "at
 * checkout and on every status change after". Each links to its data shape in the webhook reference
 * (ConfigboxWebhookEvents::getReferenceUrl()), in a new tab.
 */

$value  = isset($this->data->{$this->propertyName}) ? $this->data->{$this->propertyName} : $this->getPropertyDefinition('default', '');
$chosen = array_filter(array_map('trim', explode(',', (string) $value)));

$groups = array();
foreach (ConfigboxWebhookEvents::getEvents() as $key => $event) {
	if ($key === ConfigboxWebhookEvents::TEST) {
		continue;
	}
	$groups[$event['group']][$key] = $event;
}
?>
<input type="hidden" name="<?php echo hsc($this->propertyName);?>_submitted" value="1" />

<div class="cb-webhook-events">
	<?php foreach ($groups as $group => $events) { ?>
		<div class="cb-webhook-events-group">
			<div class="cb-webhook-events-group-title"><?php echo hsc($group);?></div>
			<?php foreach ($events as $key => $event) {
				$fieldId = $this->propertyName.'_'.str_replace('.', '_', $key); ?>
				<div class="form-check">
					<input class="form-check-input" type="checkbox" name="<?php echo hsc($this->propertyName);?>[]" value="<?php echo hsc($key);?>" id="<?php echo hsc($fieldId);?>" <?php echo in_array($key, $chosen, true) ? 'checked="checked"' : '';?> />
					<label class="form-check-label" for="<?php echo hsc($fieldId);?>">
						<?php echo hsc($event['label']);?> <code class="cb-webhook-event-key"><?php echo hsc($key);?></code>
						<a class="cb-webhook-event-docs" href="<?php echo hsc(ConfigboxWebhookEvents::getReferenceUrl($key));?>" target="_blank" rel="noopener" title="<?php echo hsc(KText::_('WEBHOOK_DATA_SHAPE_TITLE', 'What this event sends, in the webhook reference (opens in a new tab)'));?>"><?php echo KText::_('WEBHOOK_DATA_SHAPE', 'Data shape');?></a>
						<div class="form-text mt-0"><?php echo hsc($event['carries']);?></div>
					</label>
				</div>
			<?php } ?>
		</div>
	<?php } ?>
</div>
