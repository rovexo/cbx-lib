<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * One text's dialog (part 'legaldialogs' renders it per text, $this->legalDialog: key, title, html, date, url): the
 * title, "Version of …", the text scrolling inside, "Print or save as PDF" (the text's page, which prints itself -
 * data-cb-autoprint) and Close. Copied into the page when a link asks for it (configbox/legalpages).
 */
$d = $this->legalDialog;
$titleId = 'cb-legal-dialog-'.hsc($d['key']).'-title';
$printUrl = $d['url'].((strpos($d['url'], '?') === false) ? '?' : '&').'print=1';
?>
<template id="cb-legal-dialog-<?php echo hsc($d['key']);?>">
	<div class="cb-content cb-dialog-host">
		<div class="modal fade cb-legal-dialog" tabindex="-1" role="dialog" aria-labelledby="<?php echo $titleId;?>" aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
				<div class="modal-content">
					<div class="modal-header">
						<div class="cb-legal-dialog-head">
							<h2 class="modal-title" id="<?php echo $titleId;?>"><?php echo hsc($d['title']);?></h2>
							<?php if ($d['date'] !== '') { ?>
								<p class="cb-hint cb-legal-dialog-version"><?php echo hsc(sprintf(KText::_('LEGAL_VERSION_OF', 'Version of %s'), $d['date']));?></p>
							<?php } ?>
						</div>
						<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Close'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
					</div>
					<div class="modal-body cb-legal-text cb-legal-dialog-text">
						<?php echo $d['html'];?>
					</div>
					<div class="modal-footer">
						<a class="cb-btn cb-btn-outline cb-legal-dialog-print" href="<?php echo hsc($printUrl);?>" target="_blank" rel="noopener"><?php echo ConfigboxStorefrontIconHelper::get('print');?><?php echo hsc(KText::_('LEGAL_PRINT_OR_PDF', 'Print or save as PDF'));?></a>
						<button type="button" class="cb-btn cb-btn-primary" data-bs-dismiss="modal"><?php echo hsc(KText::_('Close'));?></button>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>
