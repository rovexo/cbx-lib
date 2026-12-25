<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A row of the finished page: whether visitors' pages have Tag Manager, whoever loads it.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
?>
<tr class="cb-google-website<?php echo $this->websiteIsProblem ? ' is-problem' : '';?>">
	<th scope="row"><?php echo hsc(KText::_('GOOGLE_SETUP_WEBSITE', 'On your website'));?></th>
	<td><?php if ($this->websiteIsProblem) { ?><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> <?php } ?><?php echo hsc($this->websiteText);?></td>
	<td><a href="<?php echo hsc($this->urlSettings);?>"><?php echo hsc(KText::_('TRACKING_BUTTON_SETTINGS', 'Settings'));?></a></td>
</tr>
