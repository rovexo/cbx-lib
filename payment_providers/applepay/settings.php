<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings partial for Apple Pay: who charges the payments, and the fields of each processor. Which processor's fields
 * are seen follows the choice (admin.css); all of them are saved, so changing back and forth loses nothing.
 *
 * @var object $settings
 */
$provider = Commerce2PaymentProviderRegistry::getProvider('applepay');
$chosen = $provider->getProcessorKey($settings);
?>
<div class="commerce2-provider-settings commerce2-provider-applepay">
	<p class="cb-provider-settings-hint"><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_HINT', 'Apple Pay needs a payment provider that charges the card. You need an account there, but no Apple Developer account.');?></p>

	<div class="cb-field property-type-string property-name-processor">
		<div class="property-label" id="ps_applepay_processor"><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_PROCESSOR', 'Charged by');?></div>
		<div class="property-body" role="radiogroup" aria-labelledby="ps_applepay_processor">
			<?php foreach ($provider->getProcessors() as $key => $processor) { ?>
				<div class="commerce2-applepay-processor" data-processor="<?php echo hsc($key);?>">
					<div class="form-check">
						<input class="form-check-input" type="radio" id="ps_applepay_processor_<?php echo hsc($key);?>" name="processor" value="<?php echo hsc($key);?>"<?php echo ($key === $chosen) ? ' checked="checked"' : '';?> />
						<label class="form-check-label" for="ps_applepay_processor_<?php echo hsc($key);?>"><?php echo hsc($processor->getTitle());?></label>
					</div>
					<div class="commerce2-applepay-processor-fields">
						<?php echo method_exists($processor, 'renderSettings') ? $processor->renderSettings($settings) : '';?>
					</div>
				</div>
			<?php } ?>
		</div>
	</div>
</div>
