<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCustomerform */
?>
<div class="recurring-customer-login">

	<div class="wrapper-show-login-box form-check">
		<input class="form-check-input" type="checkbox" value="1" id="show-login"><label class="form-check-label" for="show-login"><?php echo KText::_('I have an account');?></label>
	</div>

	<div class="row">

		<div class="login-wrapper col-sm-6">

			<div class="login-box" data-text-send-failed="<?php echo hsc(KText::_('CUSTOMER_LOGIN_SEND_FAILED', 'The sign-in could not be sent. Please check your connection and try again.'));?>">

				<div class="form-floating">
					<input type="text" autocomplete="username" class="form-control input-username" id="login-username" name="username" placeholder="<?php echo KText::_('Email');?>" />
					<label for="login-username"><?php echo KText::_('Email');?></label>
				</div>
				<div class="form-floating">
					<input type="password" autocomplete="current-password" class="form-control input-password" id="login-password" name="password" placeholder="<?php echo KText::_('Password');?>" />
					<label for="login-password"><?php echo KText::_('Password');?></label>
				</div>

				<div class="feedback alert alert-danger"></div>

				<a class="btn btn-outline-secondary button-recover-password trigger-recover-password"><?php echo KText::_('Recover Password');?></a>
				<a class="btn btn-primary button-login trigger-login"><?php echo KText::_('Login');?></a>

			</div>

			<div class="recover-box">

				<div class="info-text"><?php echo KText::_('Please enter your email address.');?></div>

				<div class="form-floating">
					<input type="text" autocomplete="username" class="form-control input-username" id="recover-username" name="username" placeholder="<?php echo KText::_('Email');?>" />
					<label for="recover-username"><?php echo KText::_('Email');?></label>
				</div>

				<div class="feedback alert alert-danger"></div>

				<a class="btn btn-outline-secondary button-cancel trigger-cancel-recovery"><?php echo KText::_('Cancel');?></a>
				<a class="btn btn-primary button-recover-password trigger-request-verification-code"><?php echo KText::_('Recover Password');?></a>

			</div>

			<div class="change-password-box">

				<div class="info-text"><?php echo KText::_('We have sent a verification code to your email address. Please enter the code and pick a new password.');?></div>

				<div class="form-floating">
					<input class="form-control input-verification" autocomplete="one-time-code" type="text" id="verification_code" name="verification_code" value="" placeholder="<?php echo KText::_('Verification Code');?>" />
					<label for="verification_code"><?php echo KText::_('Verification Code');?></label>
				</div>
				<div class="form-floating">
					<input class="form-control input-new-password" autocomplete="new-password" type="password" id="new_password" name="new_password" value="" placeholder="<?php echo KText::_('New Password');?>" />
					<label for="new_password"><?php echo KText::_('New Password');?></label>
				</div>

				<div class="feedback alert alert-danger"></div>

				<a class="btn btn-outline-secondary button-cancel trigger-cancel-recovery"><?php echo KText::_('Cancel');?></a>
				<a class="btn btn-primary button-cancel trigger-change-password"><?php echo KText::_('Change Password');?></a>

			</div>

		</div>
	</div>
</div>
