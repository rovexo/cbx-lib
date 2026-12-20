<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// One event ($this->event, an entry of ConfigboxCustomerWebhookDocs::getEvents()).
$event = $this->event;
$key = $event['key'];
$tableAnchor = ($event['resource'] === 'order') ? 'resource-order' : 'resource-quote';
?>
<article class="cbx-webhook-docs-event" id="<?php echo hsc($this->eventAnchors[$key]);?>" data-event="<?php echo hsc($key);?>">
	<h3 class="cbx-webhook-docs-event-title">
		<code><?php echo hsc($key);?></code>
		<?php if ($event['partnerOnly']) { ?><span class="cbx-webhook-docs-tag cbx-webhook-docs-tag-partner">Sales partners only</span><?php } ?>
	</h3>
	<p class="cbx-webhook-docs-event-label"><?php echo hsc($event['label']);?></p>
	<p><?php echo $this->formatText($event['when']);?></p>
	<dl class="cbx-webhook-docs-event-facts">
		<dt>resource</dt>
		<dd><?php if ($event['resource'] !== null) { ?>The <a href="#<?php echo hsc($tableAnchor);?>"><?php echo hsc($event['resource']);?></a>.<?php } else { ?><code>null</code>, like <code>resourceType</code> and <code>resourceId</code>.<?php } ?></dd>

		<dt>changes</dt>
		<dd class="cbx-webhook-docs-event-changes">
			<?php if (!$event['changes'] && $event['changesNote'] === '') { ?>
				None.
			<?php } else { ?>
				<?php if ($event['changesNote'] !== '') { ?><p><?php echo $this->formatText($event['changesNote']);?></p><?php } ?>
				<?php if ($event['changes']) { ?>
					<ul>
						<?php foreach ($event['changes'] as $field => $text) { ?>
							<li data-change="<?php echo hsc($field);?>"><code><?php echo hsc($field);?></code> - <?php echo $this->formatText($text);?></li>
						<?php } ?>
					</ul>
				<?php } ?>
			<?php } ?>
		</dd>

		<dt>context</dt>
		<dd class="cbx-webhook-docs-event-context">
			<?php if (!$event['context']) { ?>
				None.
			<?php } else { ?>
				<ul>
					<?php foreach ($event['context'] as $field => $schema) {
						$types = isset($schema['type']) ? (array) $schema['type'] : array();
						$type = implode(' or ', $types);
						?>
						<li data-context="<?php echo hsc($field);?>"><code><?php echo hsc($field);?></code> <span class="cbx-webhook-docs-type"><?php echo hsc($type);?><?php if (!empty($schema['enum'])) { ?>: <?php echo hsc(implode(', ', $schema['enum']));?><?php } ?></span> - <?php echo $this->formatText(isset($schema['description']) ? $schema['description'] : '');?></li>
					<?php } ?>
				</ul>
			<?php } ?>
		</dd>
	</dl>
	<details class="cbx-webhook-docs-example">
		<summary>Example body <span class="cbx-webhook-docs-muted">(made-up data)</span></summary>
		<pre class="cbx-webhook-docs-code" data-example="<?php echo hsc($key);?>"><code><?php echo $this->formatJson($event['example']);?></code></pre>
	</details>
</article>
