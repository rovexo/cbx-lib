<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The summary of what stopped the save, at the top of the step: "1 thing to fix before saving", each linking to its
 * field. Filled by configbox/setupAssistant from the answer's validation issues; the message also stands under the
 * field.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<div class="alert alert-danger cb-sa-validation" role="alert" tabindex="-1" hidden>
	<p class="cb-sa-validation-title"><span class="fa fa-exclamation-circle" aria-hidden="true"></span> <span class="cb-sa-validation-count"></span></p>
	<ul class="cb-sa-validation-list"></ul>
</div>
