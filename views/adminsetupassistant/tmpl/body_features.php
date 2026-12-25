<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What will you use? One tile per feature, with what it brings: the steps that follow when it is ticked. A feature
 * the licence does not include shows "Not in your licence" ("Needs a licence" while no key is checked -
 * ConfigboxLicense::getAddonMissingNote()) and the free trial where there is one.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$brings = 0;
?>
<fieldset class="cb-sa-features">
	<legend class="visually-hidden"><?php echo hsc($this->step['title']);?></legend>
	<?php foreach ($this->features as $featureKey => $feature) { ?>
		<?php $missingAddon = ConfigboxSetupAssistant::getUnlicensedAddon($featureKey); ?>
		<?php if ($missingAddon !== '') { ?>
			<div class="cb-sa-feature cb-sa-feature-unlicensed" data-addon="<?php echo hsc($missingAddon);?>" data-feature="<?php echo hsc($featureKey);?>">
				<div class="cb-sa-feature-head">
					<span class="cb-sa-feature-title"><?php echo hsc($feature['title']);?></span>
					<span class="badge rounded-pill cb-sa-feature-tag"><?php echo hsc(ConfigboxLicense::getAddonMissingNote());?></span>
				</div>
				<span class="cb-sa-feature-text"><?php echo hsc($feature['text']);?></span>
				<span class="cb-sa-feature-links">
					<?php if (ConfigboxLicense::canPreview($missingAddon) && ConfigboxLicense::getOrderUrl($missingAddon, 'preview') !== '') { ?>
						<a class="btn btn-outline-primary btn-sm cb-licence-try-free" href="<?php echo hsc(ConfigboxLicense::getOrderUrl($missingAddon, 'preview'));?>" target="_blank" rel="noopener"><?php echo KText::_('LICENCE_BUTTON_TRY_FREE', 'Try free for 4 weeks');?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a>
					<?php } ?>
				</span>
			</div>
			<?php continue; ?>
		<?php } ?>
		<?php if ($feature['chosen']) { $brings += count($feature['brings']); } ?>
		<div class="cb-sa-feature form-check" data-feature="<?php echo hsc($featureKey);?>" data-brings="<?php echo count($feature['brings']);?>">
			<input class="form-check-input" type="checkbox" name="features[]" value="<?php echo hsc($featureKey);?>" id="cb-sa-feature-<?php echo hsc($featureKey);?>"<?php echo $feature['chosen'] ? ' checked' : '';?><?php echo $this->mayAct ? '' : ' disabled';?>>
			<label class="form-check-label" for="cb-sa-feature-<?php echo hsc($featureKey);?>">
				<span class="cb-sa-feature-title"><?php echo hsc($feature['title']);?></span>
				<span class="cb-sa-feature-text"><?php echo hsc($feature['text']);?></span>
				<?php if ($feature['brings']) { ?>
					<span class="cb-sa-feature-brings">+ <?php echo hsc(implode(', ', $feature['brings']));?></span>
				<?php } ?>
			</label>
		</div>
	<?php } ?>
</fieldset>

<?php if ($this->commerceOff) { ?>
	<p class="form-text cb-sa-note"><?php echo KText::_('SETUP_ASSISTANT_COMMERCE_NOTE_CART', 'Quotes, sales partners, company accounts and AI agents work with Commerce, which is off. Ticking one of them switches Commerce on for evaluation: the cart then offers Commerce’s checkout and quote request in place of the present ones. Orders placed before stay as they are.');?></p>
<?php } ?>
