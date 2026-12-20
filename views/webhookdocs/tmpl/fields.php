<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// One field table ($this->fieldTable: name, title, anchor, intro, rows of ConfigboxCustomerWebhookDocs::getFieldRows()).
$table = $this->fieldTable;
?>
<div class="cbx-webhook-docs-shape" id="<?php echo hsc($table['anchor']);?>" data-schema="<?php echo hsc($table['name']);?>">
	<h3><?php echo hsc($table['title']);?></h3>
	<p><?php echo $this->formatText($table['intro']);?></p>
	<div class="cbx-webhook-docs-table-wrap">
		<table class="cbx-webhook-docs-table cbx-webhook-docs-fields">
			<thead><tr><th scope="col">Field</th><th scope="col">Type</th><th scope="col">What it holds</th></tr></thead>
			<tbody>
			<?php foreach ($table['rows'] as $row) {
				$depth = substr_count($row['path'], '.');
				?>
				<tr data-field="<?php echo hsc($row['path']);?>" class="cbx-webhook-docs-depth-<?php echo min(3, $depth);?>">
					<th scope="row"><code><?php echo hsc($row['path']);?></code></th>
					<td class="cbx-webhook-docs-type">
						<?php if ($row['ref'] !== '' && isset($this->tableAnchors[$row['ref']])) { ?>
							<a href="#<?php echo hsc($this->tableAnchors[$row['ref']]);?>"><?php echo hsc($row['type']);?></a>
						<?php } else { ?>
							<?php echo hsc($row['type']);?>
						<?php } ?>
					</td>
					<td>
						<?php if ($row['partnerOnly']) { ?><span class="cbx-webhook-docs-tag cbx-webhook-docs-tag-partner">Sales partners only</span><?php } ?>
						<?php if ($row['unreleased']) { ?><span class="cbx-webhook-docs-tag cbx-webhook-docs-tag-prices">Missing until priced</span><?php } ?>
						<?php if ($row['nullable']) { ?><span class="cbx-webhook-docs-tag">can be null</span><?php } ?>
						<?php echo $this->formatText($row['description']);?>
					</td>
				</tr>
			<?php } ?>
			</tbody>
		</table>
	</div>
</div>
