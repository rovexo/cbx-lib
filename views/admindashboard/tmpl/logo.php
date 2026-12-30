<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The CBX logo at the right of the dashboard's blue band. Override this part to show another picture or none.
 *
 * Hook: .cb-dash-hero-logo.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
?>
<img class="cb-dash-hero-logo" src="<?php echo hsc(KenedoPlatform::p()->getUrlAssets().'/images/cbx-logo-on-dark.svg');?>" alt="CBX" width="63" height="22">
