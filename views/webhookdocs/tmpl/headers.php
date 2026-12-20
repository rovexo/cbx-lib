<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// Every header of a delivery, in the order they are sent.
?>
<section class="cbx-webhook-docs-section" id="headers" aria-labelledby="headers-title">
	<h2 id="headers-title">The headers</h2>
	<div class="cbx-webhook-docs-table-wrap">
		<table class="cbx-webhook-docs-table cbx-webhook-docs-headers">
			<thead><tr><th scope="col">Header</th><th scope="col">What it holds</th></tr></thead>
			<tbody>
			<?php foreach ($this->headers as $name => $text) { ?>
				<tr data-header="<?php echo hsc($name);?>"><th scope="row"><code><?php echo hsc($name);?></code></th><td><?php echo $this->formatText($text);?></td></tr>
			<?php } ?>
			</tbody>
		</table>
	</div>
</section>
