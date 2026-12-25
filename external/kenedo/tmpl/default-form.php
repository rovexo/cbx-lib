<?php
defined('CB_VALID_ENTRY') or die();
/** @var KenedoView $this */
?>
<?php
// A read-only record (a log row - see KenedoModel::isRecordReadOnly): every stored property shows
// its value the way the list shows it, and only a layout property (an action button, a child
// list) renders as itself. The form element stays, because those actions post through it.
$readOnly = !empty($this->readOnlyRecord);
?>
<div <?php echo $this->getViewAttributes();?>>
<div>

<form data-view="<?php echo hsc($this->view);?>" class="cb-form<?php echo $readOnly ? ' cb-form-readonly' : '';?>" method="post" enctype="multipart/form-data" action="<?php echo hsc($this->formAction);?>" data-record="<?php echo hsc(json_encode($this->getRecordForClient()));?>" data-properties="<?php echo hsc(json_encode($this->properties));?>">

	<?php echo (count($this->pageTasks)) ? KenedoViewHelper::renderTaskItems($this->pageTasks) : ''; ?>
	<?php if (!empty($this->pageTitle)) { ?><h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1><?php } ?>

	<?php if ($this->contentAfterTitle) { ?>
		<div class="cb-after-title"><?php echo $this->contentAfterTitle;?></div>
	<?php } ?>

	<div class="cb-messages">
		<div class="cb-messages-error alert alert-danger"></div>
		<div class="cb-messages-notice alert alert-success"></div>
	</div>
	
	<?php
	// The fields folded under a toggle ($this->fieldsFoldLabel, e.g. a record whose summary the page shows above): the
	// title, the buttons and the messages stay outside. configbox/disclosure opens it on an invalid field or a refused save.
	$foldFields = !$readOnly && (string) $this->fieldsFoldLabel !== '';
	$foldId = 'cb-form-fields-'.$this->view.'-'.intval($this->record->id);
	if ($foldFields) { ?>
		<button type="button" class="cb-disclosure cb-form-fields-toggle" aria-expanded="false" aria-controls="<?php echo hsc($foldId);?>"><?php echo hsc($this->fieldsFoldLabel);?></button>
		<div class="cb-form-fields-panel" id="<?php echo hsc($foldId);?>" hidden="hidden">
	<?php } ?>
	<div class="cb-fields">
		<?php
		foreach($this->properties as $property) {
			$property->setData($this->record);

			// Read-only: a stored value shows as the list would show it; an id, an ordering or a
			// layout property (buttons, child lists) keeps its own rendering. Everything is shown,
			// 'invisible' included - a log row has nothing to hide from the person reading it.
			$asValue = $readOnly && !in_array($property->getStorageKind(), array('layout'), true) && !in_array($property->getType(), array('id', 'ordering', 'childentries'), true);

			// ONE FIELD the current user may see and not change (property definition `readOnly`, with
			// `readOnlyHint` saying why): its value as the list shows it, no input. The form then posts
			// nothing for it, which a store reads as "unchanged" - whoever sets `readOnly` also has to
			// refuse a request that sends the field anyway (ConfigboxCommerce2ManagerScope does).
			$lockedField = !$readOnly && $property->getPropertyDefinition('readOnly') && !in_array($property->getStorageKind(), array('layout'), true) && !in_array($property->getType(), array('id', 'ordering', 'childentries'), true);

			if ($readOnly && in_array($property->getType(), array('id', 'ordering'), true)) {
				continue;
			}

			if ($lockedField) {
				$initiallyHidden = ($property->applies($this->record) == false);
				$lockedHint = (string) $property->getPropertyDefinition('readOnlyHint', '');
				?>
				<div class="<?php echo trim(str_replace(' required ', ' ', ' '.$property->renderCssClasses().' ')).' cb-field-locked';?>"<?php echo $initiallyHidden ? ' style="display:none"' : '';?> data-property-definition="<?php echo hsc(json_encode($property->getPropertyDefinition()));?>">
					<div class="property-label"><?php echo hsc($property->getPropertyDefinition('label'));?></div>
					<div class="property-body">
						<div class="cb-locked-value"><?php $shown = trim((string) preg_replace('#<a\s[^>]*>\s*(.*?)\s*</a>#s', '$1', (string) $property->getCellContentInListingTable($this->record))); echo ($shown === '') ? '<span class="cb-locked-empty">&ndash;</span>' : $shown;?></div>
						<?php if ($lockedHint !== '') { ?><div class="form-text cb-locked-hint"><?php echo hsc($lockedHint);?></div><?php } ?>
						<?php echo $property->getInheritedHintHtml();?>
					</div>
				</div>
				<?php
			}
			elseif ($property->usesWrapper() || $asValue) {
				// Initial visibility is decided here so appliesWhen-hidden rows never flash before the
				// JS pass runs (which re-evaluates every row on init and keeps ruling from then on).
				$initiallyHidden = !$readOnly && ($property->applies($this->record) == false);
				?>
			 	<div class="<?php echo $asValue ? trim(str_replace(' required ', ' ', ' '.$property->renderCssClasses().' ')).' cb-field-readonly' : $property->renderCssClasses();?>"<?php echo $initiallyHidden ? ' style="display:none"' : '';?> data-property-definition="<?php echo hsc(json_encode($property->getPropertyDefinition()));?>">
			 		<?php if ($asValue) { ?>
			 			<?php // The plain label: a required marker or a tooltip is about editing, and nothing is edited here. ?>
			 			<div class="property-label"><?php echo hsc($property->getPropertyDefinition('label'));?></div>
			 		<?php } elseif ($property->doesShowAdminLabel()) { ?>
			 			<div class="property-label"><?php echo $property->getLabelAdmin();?></div>
			 		<?php } ?>
			 		<?php if ($asValue) { ?>
			 			<?php // The list's rendering, minus a link to the record we are on. ?>
			 			<div class="property-body cb-readonly-value"><?php $shown = trim((string) preg_replace('#<a\s[^>]*>\s*(.*?)\s*</a>#s', '$1', (string) $property->getCellContentInListingTable($this->record))); echo ($shown === '') ? '<span class="cb-readonly-empty">&ndash;</span>' : $shown;?></div>
			 		<?php } else { ?>
			 			<div class="property-body"><?php echo $property->getBodyAdmin();?><?php echo $property->getHelpTextHtml();?><?php echo $property->getInheritedHintHtml();?></div>
			 		<?php } ?>
			 	</div>
				<?php
			}
			else {
				echo $property->getBodyAdmin();
			}
		}
		?>
	</div>
	<?php if ($foldFields) { ?>
		</div>
	<?php } ?>
	
	<?php if (!empty($this->recordUsage)) { ?>
		<div class="cb-item-usage">
			<div class="cb-usage-message"><?php echo KText::_('The item is in use in the following entries:');?></div>
			<?php foreach ($this->recordUsage as $fieldName=>$items) { ?>
				<?php foreach ($items as $item) { ?>
				<div>
					<span class="cb-usage-entry-name"><?php echo hsc($fieldName);?></span> - <a class="kenedo-new-tab cb-usage-entry-link" href="<?php echo $item->link;?>" class="new-tab"><?php echo hsc($item->title);?></a>
				</div>
				<?php } ?>
			<?php } ?>
		</div>
	<?php } ?>
	
	<div class="cb-hidden-fields">
		<input type="hidden" id="option" 		name="option" 			value="<?php echo hsc($this->component);?>" />
		<input type="hidden" id="controller"	name="controller" 		value="<?php echo hsc($this->controllerName);?>" />
		<input type="hidden" id="task" 			name="task" 			value="" />
		<input type="hidden" id="id"			name="id" 				value="<?php echo intval($this->record->id); ?>" />
		<input type="hidden" id="lang"			name="lang" 			value="<?php echo hsc(KenedoPlatform::p()->getLanguageUrlCode());?>" />
		<!-- unencoded return url "<?php echo hsc($this->returnUrl);?>" -->
		<input type="hidden" id="return" 		name="return" 			value="<?php echo KLink::base64UrlEncode($this->returnUrl);?>" />
		<input type="hidden" id="form_custom_1" name="form_custom_1" 	value="<?php echo hsc(KRequest::getString('form_custom_1'));?>" />
		<input type="hidden" id="form_custom_2" name="form_custom_2" 	value="<?php echo hsc(KRequest::getString('form_custom_2'));?>" />
		<input type="hidden" id="form_custom_3" name="form_custom_3" 	value="<?php echo hsc(KRequest::getString('form_custom_3'));?>" />
		<input type="hidden" id="form_custom_4" name="form_custom_4" 	value="<?php echo hsc(KRequest::getString('form_custom_4'));?>" />

		<input type="hidden"
		       id="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
		       name="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
		       value="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenValue());?>" />
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

	</div>
</form>
</div>
</div>