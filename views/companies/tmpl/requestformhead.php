<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What every request's form starts with: the token, which request it is, and where a refusal without a field stands.
 *
 * @var $this ConfigboxViewCompanies
 */
echo ConfigboxFormTokenHelper::getHiddenField();
foreach ($this->card->hiddenFields as $name => $value) { ?>
	<input type="hidden" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
<?php } ?>
<input type="hidden" name="request_type" value="<?php echo hsc($this->requestType);?>" />
<div class="alert alert-danger py-2 m-0 cb-request-refusal" role="alert" tabindex="-1" data-form-issues-summary hidden="hidden"></div>
