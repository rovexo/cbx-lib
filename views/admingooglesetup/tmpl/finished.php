<?php
defined('CB_VALID_ENTRY') or die();
/**
 * In place of the steps: all is set up. What is connected, and how to see that it works.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
?>
<div class="cb-google-finished">
	<div class="cb-google-finished-head">
		<span class="cb-google-finished-mark" aria-hidden="true"><i class="fa fa-check"></i></span>
		<div>
			<h2 class="h5"><?php echo hsc(KText::_('GOOGLE_SETUP_FINISHED_TITLE', 'Google is set up'));?></h2>
			<p><?php echo hsc(KText::_('GOOGLE_SETUP_FINISHED_TEXT', 'Google Analytics can report on customer groups, sales partners and quotes.'));?></p>
		</div>
	</div>
	<?php if (!$this->isTracking) { ?>
		<p class="alert alert-warning"><?php echo hsc(KText::_('GOOGLE_SETUP_TRACKING_OFF', 'Conversion tracking is switched off, so no events reach Google.'));?> <a class="alert-link" href="<?php echo hsc($this->urlSettings);?>"><?php echo hsc(KText::_('TRACKING_OFF_LINK', 'Switch it on in the settings'));?></a></p>
	<?php } ?>
	<table class="table cb-google-facts"><tbody>
		<tr>
			<th scope="row"><?php echo hsc(KText::_('GOOGLE_SETUP_PROPERTY', 'Analytics property'));?></th>
			<td><?php echo hsc($this->connection->property_name);?></td>
			<td><a class="cb-google-cloud-link" href="<?php echo hsc($this->urlRealtime);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('GOOGLE_SETUP_OPEN_REALTIME', 'Open Realtime'));?></a></td>
		</tr>
		<tr>
			<th scope="row"><?php echo hsc(KText::_('GOOGLE_SETUP_CONTAINER', 'Tag Manager container'));?></th>
			<td><?php echo hsc($this->connection->container_name);?></td>
			<td><a class="cb-google-cloud-link cb-google-open" href="<?php echo hsc($this->urlTagManager);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('GOOGLE_SETUP_OPEN_GTM', 'Open in Tag Manager'));?></a></td>
		</tr>
		<?php $this->renderView('website');?>
		<tr>
			<th scope="row"><?php echo hsc(KText::_('GOOGLE_SETUP_ENTRIES', 'Entries at Google'));?></th>
			<td class="cb-google-complete"><?php echo hsc(KText::_('GOOGLE_SETUP_COMPLETE', 'Everything is there.'));?></td>
			<td><button type="button" class="btn btn-sm btn-outline-secondary trigger-google-check"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span><?php echo hsc(KText::_('GOOGLE_SETUP_CHECK_AGAIN', 'Check again'));?></button></td>
		</tr>
		<tr>
			<th scope="row"><?php echo hsc(KText::_('GOOGLE_SETUP_ACCOUNT', 'Google account'));?></th>
			<td><?php echo hsc(sprintf(KText::_('GOOGLE_SETUP_CONNECTED_SINCE', 'Connected since %s'), $this->connectedSince));?></td>
			<td><button type="button" class="btn btn-sm btn-outline-secondary trigger-google-disconnect"><?php echo hsc(KText::_('GOOGLE_SETUP_DISCONNECT', 'Disconnect'));?></button></td>
		</tr>
	</tbody></table>
	<?php $this->renderView('entrylist');?>
	<div class="cb-google-try">
		<p><strong><?php echo hsc(KText::_('GOOGLE_SETUP_TRY_TITLE', 'See for yourself:'));?></strong> <?php echo hsc(sprintf(KText::_('GOOGLE_SETUP_TRY_TEXT', 'open a product in your store and agree to statistics if you are asked. %s appears in Realtime within a minute. If it does not, your website may not load Tag Manager yet: see the settings.'), 'view_item'));?></p>
		<?php if ($this->urlProduct !== '') { ?>
			<a class="btn btn-outline-secondary" href="<?php echo hsc($this->urlProduct);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('GOOGLE_SETUP_TRY_PRODUCT', 'Open a product'));?></a>
		<?php } ?>
	</div>
	<p><a class="cb-google-change" href="<?php echo hsc($this->urlChange);?>"><?php echo hsc(KText::_('GOOGLE_SETUP_CHANGE', 'Use another property or container'));?></a></p>
</div>
