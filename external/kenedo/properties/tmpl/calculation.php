<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Calculations\CalculationNames;

/**
 * @var $this KenedoPropertyCalculation
 */

// The product whose calculations the picker offers is the MODEL's to say - a question's page, an
// answer's question, a materials row's product. Without one the filter would drop and the picker
// would offer EVERY product's calculations. @see KenedoModel::getRuleScopeProductId
$productId = $this->model->getRuleScopeProductId($this->data);

// Prepare the dropdown filters. Without a product: every calculation
$options = array($this->getPropertyDefinition('defaultlabel', KText::_('No calculation'))) + Cbx::get(CalculationNames::class)->get((int) $productId);

// Convenience var for the currently selected calculation
$selectedId = $this->data->{$this->propertyName};

$dropdownClasses = 'calculation-select make-me-chosen';
$showLinks = $this->getPropertyDefinition('showLinks');
if ($showLinks) {
    $dropdownClasses .= ' join-select';
}

?>
<div class="select-and-links">

	<?php echo KenedoHtml::getSelectField($this->propertyName, $options, $selectedId, 0, false, $dropdownClasses);?>

    <?php if ($showLinks) { ?>

		<span class="join-link">
			<a class="trigger-open-join-link-modal btn btn-sm btn-outline-secondary"
			   data-controller="admincalculations"
			   data-task="edit"
			   data-selected-id="<?php echo intval($selectedId);?>"
			   data-name-form-control="<?php echo hsc($this->propertyName);?>"
			   data-link-text-new="<?php echo KText::_('New');?>"
			   data-link-text-open="<?php echo KText::_('Open');?>"
			   data-request-data="<?php echo hsc(json_encode(['prefill_product_id'=>intval($productId)]));?>">
					<?php echo (empty($selectedId)) ? KText::_('New') : KText::_('Open');?>
				</a>
		</span>

		<div class="modal join-link-modal" tabindex="-1" role="dialog">
			<div class="modal-dialog" role="document">
				<div class="modal-content"></div>
			</div>
		</div>

    <?php } ?>

</div>

