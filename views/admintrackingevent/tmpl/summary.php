<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What happened, who, consent.
 *
 * @var $this ConfigboxViewAdmintrackingevent
 */
$event = $this->event;
$roles = ConfigboxModelTrackingevents::getRoleLabels();
$channels = ConfigboxModelTrackingevents::getChannelLabels();
$types = array('private' => KText::_('TRACKING_TYPE_PRIVATE', 'Private person'), 'company' => KText::_('TRACKING_TYPE_COMPANY', 'Company'));
$name = function(array $labels, $value) { return isset($labels[$value]) ? $labels[$value] : (string) $value; };
$row = function($label, $value, $url = '', $newTab = false) {
	if ((string) $value === '') {
		return;
	} ?>
	<dt><?php echo hsc($label);?></dt>
	<dd><?php echo ($url !== '') ? '<a href="'.hsc($url).'"'.($newTab ? ' target="_blank" rel="noopener"' : '').'>'.hsc($value).'</a>' : hsc($value);?></dd>
<?php };
$subject = function($label, $record) {
	if (!$record) {
		return;
	} ?>
	<dt><?php echo hsc($label);?></dt>
	<dd><?php echo hsc($record['title']);?><?php $this->links = $record; $this->renderView('links');?></dd>
<?php };
$given = KText::_('TRACKING_CONSENT_GIVEN', 'Given');
$refused = KText::_('TRACKING_CONSENT_NOT_GIVEN', 'Not given');
?>
<div class="cb-tracking-boxes">
	<section class="card"><div class="card-body">
		<h2 class="h6"><?php echo hsc(KText::_('TRACKING_BOX_WHAT', 'What happened'));?></h2>
		<dl class="cb-tracking-facts">
			<?php
			$row(KText::_('TRACKING_LABEL_WHEN', 'When'), KenedoTimeHelper::getFormatted($event->created_at));
			$subject(KText::_('Product'), $this->product);
			$subject(KText::_('TRACKING_LABEL_LIST', 'Product list'), $this->list);
			$row(KText::_('TRACKING_LABEL_DOCUMENT', 'Order or quote'), ConfigboxModelTrackingevents::getDocumentNumber($event->document_type, $event->document_id, $event->transaction_id), $this->documentUrl);
			$row(KText::_('TRACKING_LABEL_VALUE', 'Net value'), ($event->value !== null) ? ConfigboxModelTrackingevents::formatValue($event->value, $event->currency) : '');
			$row(KText::_('TRACKING_LABEL_ORIGIN', 'Noticed by'), ($event->origin === 'server') ? KText::_('TRACKING_ORIGIN_SERVER', 'Your store\'s server') : KText::_('TRACKING_ORIGIN_BROWSER', 'The visitor\'s browser'));
			$row(KText::_('TRACKING_LABEL_PAGE', 'Page'), $event->page_url, preg_match('~^https?://~i', (string) $event->page_url) ? $event->page_url : '', true);
			?>
		</dl>
	</div></section>
	<section class="card"><div class="card-body">
		<h2 class="h6"><?php echo hsc(KText::_('TRACKING_LABEL_WHO', 'Who'));?></h2>
		<dl class="cb-tracking-facts">
			<?php
			$row(KText::_('TRACKING_ROLE_DIRECT', 'Customer'), $event->user_id, $this->customerUrl);
			$row(KText::_('GOOGLE_SETUP_DIM_BUYER_ROLE', 'Buyer role'), $name($roles, $event->buyer_role));
			$row(KText::_('GOOGLE_SETUP_DIM_CUSTOMER_GROUP', 'Customer group'), $event->customer_group);
			$row(KText::_('GOOGLE_SETUP_DIM_BUYER_TYPE', 'Buyer type'), $name($types, $event->buyer_type));
			$row(KText::_('GOOGLE_SETUP_DIM_SALES_CHANNEL', 'Sold by'), $name($channels, $event->sales_channel));
			?>
		</dl>
	</div></section>
	<section class="card"><div class="card-body">
		<h2 class="h6"><?php echo hsc(KText::_('TRACKING_BOX_CONSENT', 'Consent'));?></h2>
		<dl class="cb-tracking-facts">
			<?php
			$row(KText::_('TRACKING_CONSENT_STATISTICS', 'Statistics'), $event->consent_statistics ? $given : $refused);
			$row(KText::_('TRACKING_CONSENT_MARKETING', 'Marketing'), $event->consent_marketing ? $given : $refused);
			?>
		</dl>
	</div></section>
</div>
