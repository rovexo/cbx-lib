<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// The events a customer or a sales partner can choose: an index, then one section each (part `event`).
?>
<section class="cbx-webhook-docs-section" id="events" aria-labelledby="events-title">
	<h2 id="events-title">The events</h2>
	<p>A webhook gets the events chosen for it, about the quotes and orders the person sees in the account: their own, their colleagues' as their company's rules allow, and - for the people of a sales partner - those of the partner's customers. A sales partner's customer gets the partner's prices only, never what the partner earns.</p>
	<div class="cbx-webhook-docs-table-wrap">
		<table class="cbx-webhook-docs-table cbx-webhook-docs-event-index">
			<thead><tr><th scope="col">Event</th><th scope="col">When</th><th scope="col">Carries</th></tr></thead>
			<tbody>
			<?php foreach ($this->events as $key => $event) { ?>
				<tr data-event="<?php echo hsc($key);?>">
					<th scope="row"><a href="#<?php echo hsc($this->eventAnchors[$key]);?>"><code><?php echo hsc($key);?></code></a><?php if ($event['partnerOnly']) { ?> <span class="cbx-webhook-docs-tag cbx-webhook-docs-tag-partner">Sales partners only</span><?php } ?></th>
					<td><?php echo hsc($event['label']);?></td>
					<td><?php echo ($event['resource'] !== null) ? hsc($event['resource']) : '-';?></td>
				</tr>
			<?php } ?>
			</tbody>
		</table>
	</div>
	<?php foreach ($this->events as $key => $event) {
		$this->event = $event;
		$this->renderView('event');
	}
	$this->event = null;
	?>
</section>
