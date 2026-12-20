<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The company tab: the company's details and its change request (commerce2customer/company_change.php), the
 * conditions and territories, the colleagues (colleagues.php), time zone and currency (commerce2customer/timezone_card.php,
 * currency_card.php).
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
?>

<div class="c2p-columns">

	<div class="commerce2-partner-company-column">
	<section class="cb-card c2p-card c2p-company-facts commerce2-partner-company-profile">
		<div class="c2p-card-head">
			<h2><?php echo KText::_('COMMERCE2_PARTNER_GROUP_COMPANY', 'The company');?></h2>
			<?php $this->changePart = 'button'; $this->renderPartOf('commerce2customer', 'company_change'); ?>
		</div>
		<?php
		// The contact person's fields stand under a heading of their own, so "First name"
		// says enough; everything else is about the company and needs none.
		foreach ($this->sections as $sectionKey => $sectionTitle) {
			if (empty($this->fieldsBySection[$sectionKey])) { continue; }
			if ($sectionKey === 'contact') { ?>
				<h3 class="c2p-facts-heading"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_CONTACT', 'Contact person');?></h3>
			<?php } ?>
			<dl class="c2p-facts c2p-facts-<?php echo hsc($sectionKey);?>">
				<?php foreach ($this->fieldsBySection[$sectionKey] as $field) { ?>
					<dt><?php echo hsc(($sectionKey === 'contact') ? $field['formLabel'] : $field['label']);?></dt>
					<dd class="commerce2-partner-fact-<?php echo hsc($field['name']);?>"><?php echo hsc(isset($this->factValues[$field['name']]) ? $this->factValues[$field['name']] : $this->values[$field['name']]);?></dd>
				<?php } ?>
			</dl>
		<?php } ?>
		<p class="c2p-muted"><?php echo KText::_('COMPANY_CHANGE_HINT_DIALOG', 'Something changed? Edit the company details - we check your request and update them.');?></p>
	</section>

	<?php
	// The last change request: waiting (with Withdraw), or what became of it.
	$this->changePart = 'status';
	$this->renderPartOf('commerce2customer', 'company_change');
	?>
	</div>

	<div>
		<section class="cb-card c2p-card c2p-company-facts commerce2-partner-conditions">
			<h2><?php echo KText::_('COMMERCE2_PARTNER_YOUR_CONDITIONS', 'Your conditions');?></h2>
			<dl class="c2p-facts">
				<dt><?php echo KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission');?></dt>
				<dd class="commerce2-partner-commission-rate"><?php echo hsc($this->formatPercent($this->rates['commissionPercent']));?></dd>
				<dt><?php echo KText::_('COMMERCE2_PARTNER_LABEL_OVERAGE', 'Share of the overage');?></dt>
				<dd class="commerce2-partner-overage-rate"><?php echo hsc($this->formatPercent($this->rates['overagePercent']));?></dd>
				<?php foreach ($this->conditions as $label => $value) { ?>
					<dt><?php echo hsc($label);?></dt>
					<dd><?php echo hsc($value);?></dd>
				<?php } ?>
			</dl>
			<p class="c2p-muted"><?php echo KText::_('COMMERCE2_PARTNER_RATES_HINT', 'Single products can carry other percentages - each quote shows what applies to it.');?></p>
		</section>

		<?php if ($this->territoriesEnabled) { ?>
			<section class="cb-card c2p-card c2p-company-facts commerce2-partner-territories">
				<h2><?php echo KText::_('COMMERCE2_PARTNER_TERRITORIES_TITLE', 'Your sales territories');?></h2>
				<?php if ($this->territories) { ?>
					<ul class="c2p-territories commerce2-partner-territory-list">
						<?php foreach ($this->territories as $place) { ?>
							<li class="commerce2-partner-territory"><?php echo hsc($place);?></li>
						<?php } ?>
					</ul>
					<p class="c2p-muted"><?php echo KText::_('COMMERCE2_PARTNER_TERRITORIES_HINT', 'Assigned by us. Write to us if something should change.');?></p>
				<?php } else { ?>
					<p class="c2p-muted commerce2-partner-territories-empty"><?php echo hsc(sprintf(KText::_('COMMERCE2_PARTNER_TERRITORIES_NONE', 'No sales territories assigned yet - ask %s.'), $this->storeName));?></p>
				<?php } ?>
			</section>
		<?php } ?>
	</div>

</div>

<?php // Who works for the company, their roles - and a supervisor's tools (ConfigboxCommerce2PartnerTeam). ?>
<?php $this->renderView('colleagues'); ?>

<?php $this->renderPartOf('commerce2customer', 'timezone_card'); ?>
<?php $this->renderPartOf('commerce2customer', 'currency_card'); ?>

<?php $this->changePart = 'dialog'; $this->renderPartOf('commerce2customer', 'company_change'); ?>
