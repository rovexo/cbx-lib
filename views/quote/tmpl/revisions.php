<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The earlier versions of a quote, folded.
 *
 * Uses $this->detail['revisions'].
 *
 * @var $this ConfigboxViewQuote
 */
?>
<details class="card mt-3 cb-fold cb-quote-revisions">
	<summary class="card-header fw-semibold cb-fold-summary" aria-expanded="false"><span class="cb-fold-chevron" aria-hidden="true"></span><span><?php echo hsc(sprintf(KText::_('QUOTE_REVISIONS', 'Earlier versions %s'), '('.count($this->detail['revisions']).')'));?></span></summary>
	<div class="card-body">
	<?php foreach ($this->detail['revisions'] as $revision) { ?>
		<div class="cb-doc-box mb-2 cb-quote-revision-entry">
			<div class="fw-semibold"><?php echo hsc(KText::_('QUOTE_REVISION', 'Revision').' '.(int) $revision['revision']);?>
				<?php if (!empty($revision['requestedAt'])) { ?>· <span class="fw-normal"><?php echo hsc(KText::_('QUOTE_DATE_REQUESTED', 'Prices requested').' '.KenedoTimeHelper::getFormatted((string) $revision['requestedAt']));?></span><?php } ?>
				<?php if (!empty($revision['declinedAt'])) { ?>· <span class="fw-normal"><?php echo hsc((ConfigboxCommerceEnums::quoteStatus()[$revision['status']] ?? $revision['status']).' '.KenedoTimeHelper::getFormatted((string) $revision['declinedAt']).($revision['declinedBy'] !== '' ? ' · '.$revision['declinedBy'] : ''));?></span><?php } ?>
			</div>
			<?php if ($revision['storeMessage'] !== null) { ?>
				<div class="text-body-secondary mt-1"><?php echo nl2br(hsc($revision['storeMessage']));?></div>
			<?php } ?>
			<?php if (is_array($revision['lines'])) { ?>
				<ul class="mb-0 mt-1">
					<?php foreach ($revision['lines'] as $line) { ?>
						<li><?php echo (int) ($line['quantity'] ?? 0);?> × <?php echo hsc((string) ($line['title'] ?? ''));?><?php if (!empty($line['configurationCode'])) { ?> <span class="text-body-secondary">(<?php echo hsc((string) $line['configurationCode']);?>)</span><?php } ?></li>
					<?php } ?>
				</ul>
			<?php } ?>
		</div>
	<?php } ?>
	</div>
</details>
