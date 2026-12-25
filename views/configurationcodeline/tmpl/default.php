<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewConfigurationcodeline */
$code = $this->getCode();
$problem = $this->getProblem();
?>
<div class="cb-line-code small" data-cb-line-code data-line-id="<?php echo (int) $this->line->id;?>">
	<?php if ($code !== '') { ?>
		<?php echo hsc(KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code'));?>: <code class="cb-line-code-value"><?php echo hsc($code);?></code>
		<?php if ($this->isJustMade) { ?>
			<span class="cb-line-code-done" role="status" tabindex="-1"><?php echo hsc(KText::_('CONFIGURATION_CODE_GENERATED', 'Code generated'));?></span>
		<?php } ?>
	<?php } elseif ($problem !== '') { ?>
		<div class="alert alert-warning cb-line-code-missing">
			<div class="fw-semibold"><?php echo hsc(KText::_('CONFIGURATION_CODE_MISSING', 'No configuration code'));?></div>
			<div class="cb-line-code-problem"><?php echo hsc($problem);?><?php if ($this->getProblemTime() !== '') { ?> <span class="text-nowrap cb-line-code-time">(<?php echo hsc($this->getProblemTime());?>)</span><?php } ?></div>
			<?php if ($this->mayGenerate) { ?>
				<button type="button" class="btn btn-sm btn-outline-secondary cb-line-code-again" data-cb-code-again
				        data-controller="<?php echo hsc($this->getGenerateController());?>"
				        data-document-id="<?php echo (int) $this->getDocumentId();?>"
				        data-line-id="<?php echo (int) $this->line->id;?>">
					<span class="cb-idle"><?php echo hsc(KText::_('CONFIGURATION_CODE_GENERATE_AGAIN', 'Generate the code again'));?></span>
					<span class="cb-busy-label"><?php echo hsc(KText::_('CONFIGURATION_CODE_GENERATING', 'Generating…'));?></span>
				</button>
				<div class="cb-line-code-failed" role="alert" hidden><?php echo hsc(KText::_('CONFIGURATION_CODE_GENERATE_FAILED', 'That did not work. Reload the page and try again.'));?></div>
			<?php } ?>
		</div>
	<?php } ?>
</div>
