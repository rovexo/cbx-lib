<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The company form in the dialog of "A new company" (configbox/companyRequestForm puts it there: the heading
 * becomes the dialog's title, .cb-company-request-foot its foot). Each field is tmpl/field.php.
 *
 * Hooks: form.cb-company-request-form, [data-company-form-title], [data-company-form-close].
 *
 * @var $this ConfigboxViewCompanyrequestform
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<form method="post" action="<?php echo hsc($this->urlSubmit);?>" enctype="multipart/form-data" class="cb-company-request-form" novalidate="novalidate" data-record="<?php echo hsc(json_encode($this->getRecordForClient()));?>"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?> data-msg-failed="<?php echo hsc(KText::_('XHRFORM_FAILED', 'That did not work. Please try again.'));?>">

		<?php foreach ($this->hiddenFields as $name => $value) { ?>
			<input type="hidden" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
		<?php } ?>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

		<header class="cb-company-request-head">
			<div>
				<h2 class="cb-company-request-title" data-company-form-title><?php echo KText::_('COMPANY_REQUEST_FORM_TITLE', 'New company');?></h2>
				<p class="cb-company-request-lede"><?php echo hsc(sprintf(KText::_('COMPANY_REQUEST_FORM_LEDE', 'Filled in from what %s told you. Check it and add what is missing.'), $this->request->display_name));?></p>
			</div>
			<button type="button" class="cb-company-request-close" data-company-form-close aria-label="<?php echo hsc(KText::_('Close'));?>">
				<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg>
			</button>
		</header>

		<div class="cb-company-request-body">

			<div class="cb-company-request-refusal" role="alert" tabindex="-1" data-form-issues-summary hidden="hidden"></div>

			<?php foreach ($this->groups as $key => $group) { ?>
				<section class="cb-company-request-group" data-group="<?php echo hsc($key);?>">
					<?php if ($group['title'] !== '') { ?><h3 class="cb-company-request-group-title"><?php echo hsc($group['title']);?></h3><?php } ?>
					<?php if ($group['notes'] !== '') { ?><p class="cb-company-request-group-notes"><?php echo $group['notes'];?></p><?php } ?>
					<div class="cb-company-request-fields">
						<?php foreach ($group['fields'] as $property) {
							$this->field = $property;
							$this->renderView('field');
						} ?>
					</div>
				</section>
			<?php } ?>
		</div>

		<footer class="cb-company-request-foot">
			<button type="submit" class="btn btn-primary cb-btn cb-btn-primary cb-company-request-submit">
				<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
				<?php echo KText::_('COMPANY_REQUEST_FORM_SUBMIT', 'Create the company and approve');?>
			</button>
			<button type="button" class="btn btn-outline-secondary cb-btn cb-btn-outline cb-company-request-cancel" data-company-form-close><?php echo KText::_('Cancel');?></button>
			<span class="cb-company-request-told"><?php echo hsc(sprintf(KText::_('ACCOUNT_REQUEST_DECISION_MAILED', '%s gets your decision by e-mail.'), $this->request->display_name));?></span>
		</footer>
	</form>
</div>
