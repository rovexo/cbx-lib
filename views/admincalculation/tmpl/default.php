<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdmincalculation */
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="<?php $this->renderViewCssClasses();?>" data-view-id="<?php echo hsc($this->view);?>">

<form class="cb-form" method="post" enctype="multipart/form-data" action="<?php echo hsc($this->formAction);?>" data-view="<?php echo hsc($this->view);?>" data-record="<?php echo hsc(json_encode($this->getRecordForClient()));?>" data-properties="<?php echo hsc(json_encode($this->properties));?>">
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

	<?php echo (count($this->pageTasks)) ? KenedoViewHelper::renderTaskItems($this->pageTasks) : ''; ?>

	<?php if (!empty($this->pageTitle)) { ?><h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1><?php } ?>

	<div class="cb-messages">
		<div class="cb-messages-error alert alert-danger"></div>
		<div class="cb-messages-notice alert alert-success"></div>
	</div>
	
	<div class="cb-fields cb-calc-name-type">

		<?php
		// Name prop
		$this->properties['name']->setData($this->record);
		if ($this->properties['name']->usesWrapper()) {
			?>
			<div class="<?php echo $this->properties['name']->renderCssClasses();?>">
				<?php if ($this->properties['name']->doesShowAdminLabel()) { ?>
					<div class="property-label"><?php echo $this->properties['name']->getLabelAdmin();?></div>
				<?php } ?>
				<div class="property-body"><?php echo $this->properties['name']->getBodyAdmin();?></div>
			</div>
			<?php
		}
		else {
			echo $this->properties['product_id']->getBodyAdmin();
		}
		?>

		<?php
		// Product_id prop
		$this->properties['product_id']->setData($this->record);
		if ($this->properties['product_id']->usesWrapper()) {
			?>
			<div class="<?php echo $this->properties['product_id']->renderCssClasses();?>">
				<?php if ($this->properties['product_id']->doesShowAdminLabel()) { ?>
					<div class="property-label"><?php echo $this->properties['product_id']->getLabelAdmin();?></div>
				<?php } ?>
				<div class="property-body"><?php echo $this->properties['product_id']->getBodyAdmin();?></div>
			</div>
			<?php
		}
		else {
			echo $this->properties['product_id']->getBodyAdmin();
		}
		?>

		<?php
		// Type prop
		$this->properties['type']->setData($this->record);
		if ($this->properties['type']->usesWrapper()) {
			?>
			<div style="display:<?php echo ($this->record->product_id) ? 'block':'none';?>" class="<?php echo $this->properties['type']->renderCssClasses();?>">
				<?php if ($this->properties['type']->doesShowAdminLabel()) { ?>
					<div class="property-label"><?php echo $this->properties['type']->getLabelAdmin();?></div>
				<?php } ?>
				<div class="property-body"><?php echo $this->properties['type']->getBodyAdmin();?></div>
			</div>
			<?php
		}
		else {
			echo $this->properties['product_id']->getBodyAdmin();
		}
		?>

	</div>

	<div class="cb-calc-subview"
	     data-controller-matrix="admincalcmatrices"
	     data-controller-formula="admincalcformulas"
	     data-controller-code="admincalccodes">
		<?php
		if ($this->record->product_id && $this->record->type) {
			switch ($this->record->type) {
				case 'matrix':
					KenedoView::getView('ConfigboxViewAdmincalcmatrix')->setProductId($this->record->product_id)->display();
					break;

				case 'formula':
					KenedoView::getView('ConfigboxViewAdmincalcformula')->setProductId($this->record->product_id)->display();
					break;

				case 'code':
					KenedoView::getView('ConfigboxViewAdmincalccode')->setProductId($this->record->product_id)->display();
					break;
			}
		}
		?>
	</div>

	<?php if (!empty($this->recordUsage)) { ?>
		<div class="cb-item-usage">
			<div class="cb-usage-message"><?php echo KText::_('The item is in use in the following entries:');?></div>
			<?php foreach ($this->recordUsage as $fieldName=>$items) { ?>
				<?php foreach ($items as $item) { ?>
				<div>
					<span class="cb-usage-entry-name"><?php echo hsc($fieldName);?></span> - <a class="kenedo-new-tab cb-usage-entry-link" href="<?php echo $item->link;?>"><?php echo hsc($item->title);?></a>
				</div>
				<?php } ?>
			<?php } ?>
		</div>
	<?php } ?>
	
	<div class="cb-hidden-fields">
		<input type="hidden" id="option" 		name="option" 				value="<?php echo hsc($this->component);?>" />
		<input type="hidden" id="controller"	name="controller" 			value="<?php echo hsc($this->controllerName);?>" />
		<input type="hidden" id="task" 			name="task" 				value="" />
		<input type="hidden" id="id"			name="id" 					value="<?php echo !empty($this->record->id) ? intval($this->record->id) : 0; ?>" />
		<input type="hidden" id="lang"			name="lang" 				value="<?php echo hsc(KenedoPlatform::p()->getLanguageUrlCode());?>" />
		<input type="hidden" id="return" 		name="return" 				value="<?php echo KLink::base64UrlEncode($this->returnUrl);?>" />
		<input type="hidden" id="form_custom_1" name="form_custom_1" 		value="<?php echo hsc(KRequest::getString('form_custom_1'));?>" />
		<input type="hidden" id="form_custom_2" name="form_custom_2" 		value="<?php echo hsc(KRequest::getString('form_custom_2'));?>" />
		<input type="hidden" id="form_custom_3" name="form_custom_3" 		value="<?php echo hsc(KRequest::getString('form_custom_3'));?>" />
		<input type="hidden" id="form_custom_4" name="form_custom_4" 		value="<?php echo hsc(KRequest::getString('form_custom_4'));?>" />

		<input type="hidden"
		       id="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
		       name="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
		       value="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenValue());?>" />
	</div>
	
</form>
</div>
</div>
