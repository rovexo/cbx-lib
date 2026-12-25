<?php
defined('CB_VALID_ENTRY') or die();
/**
 * configbox/adminConfigurationCode fills it: the code or why there is none, then the generator's warnings.
 *
 * @var $this KenedoPropertyCodeexample
 */
if (empty($this->data->id)) { ?>
	<div class="form-text"><?php echo hsc(KText::_('CONFIGURATION_CODE_EXAMPLE_SAVE_FIRST', 'Save the product and add its questions to see an example.'));?></div>
	<?php
	return;
}
?>
<div class="cb-code-example" data-cb-code-example data-product-id="<?php echo (int) $this->data->id;?>" data-instant="<?php echo hsc(implode(',', $this->getInstantGenerators()));?>">
	<div class="cb-code-example-result" role="status" aria-live="polite">
		<code class="cb-code-example-code" hidden></code>
		<span class="cb-code-example-busy" hidden><?php echo hsc(KText::_('CONFIGURATION_CODE_EXAMPLE_BUSY', 'Making an example…'));?></span>
		<div class="alert alert-warning cb-code-example-problem" hidden></div>
	</div>
	<button type="button" class="btn btn-sm btn-outline-secondary cb-code-example-make" hidden><?php echo hsc(KText::_('CONFIGURATION_CODE_EXAMPLE_MAKE', 'Make an example'));?></button>
	<ul class="cb-code-example-warnings" hidden></ul>
	<div class="form-text cb-code-example-failed" hidden><?php echo hsc(KText::_('CONFIGURATION_CODE_EXAMPLE_FAILED', 'The example could not be made. Try again.'));?></div>
</div>
