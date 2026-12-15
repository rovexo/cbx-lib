<?php
defined('CB_VALID_ENTRY') or die();
/**
 * In place of a back-office screen of an add-on the licence lacks (ConfigboxLicense::CONTROLLERS):
 * "{addon} is not part of your CBX licence", Order / Try free, and the way to the licence screen.
 *
 * @var $this ConfigboxViewAdminlicense
 */
$addon = (string) $this->cardAddon;
?>
<div <?php echo $this->getViewAttributes();?> data-form-token="<?php echo hsc(ConfigboxFormTokenHelper::getToken());?>">

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc(ConfigboxLicense::getAddonName($addon));?></h1>
	</div>

	<?php echo ConfigboxLicense::renderNotLicensedCard($addon);?>

	<p class="cb-licence-card-more">
		<a class="cb-licence-screen-link" href="<?php echo hsc(ConfigboxLicense::getLicenceScreenLink());?>"><?php echo KText::_('LICENCE_SEE_LICENCE_SCREEN', 'See your licence and add-ons');?></a>
	</p>

</div>
