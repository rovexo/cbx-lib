<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminnotification */
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="<?php $this->renderViewCssClasses();?>" data-view-id="<?php echo hsc($this->view);?>">

	<form data-view="<?php echo hsc($this->view);?>" class="cb-form" method="post" enctype="multipart/form-data" action="<?php echo hsc($this->formAction);?>" data-record="<?php echo hsc(json_encode($this->getRecordForClient()));?>" data-properties="<?php echo hsc(json_encode($this->properties));?>">

		<?php echo (count($this->pageTasks)) ? KenedoViewHelper::renderTaskItems($this->pageTasks) : ''; ?>
		<?php if (!empty($this->pageTitle)) { ?><h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1><?php } ?>

		<div class="cb-messages">
			<div class="cb-messages-error alert alert-danger"></div>
			<div class="cb-messages-notice alert alert-success"></div>
		</div>

		<div class="cb-fields">
			<?php
			foreach($this->properties as $property) {
				echo $property->getPropertyFormOutput($this->record);
			}
			?>
			<div class="clear"></div>
		</div>

		<?php $this->renderView('placeholders');?>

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
			<input type="hidden" id="option" 		name="option" 			value="<?php echo hsc($this->component);?>" />
			<input type="hidden" id="controller"	name="controller" 		value="<?php echo hsc($this->controllerName);?>" />
			<input type="hidden" id="task" 			name="task" 			value="" />
			<input type="hidden" id="id"			name="id" 				value="<?php echo intval($this->record->id); ?>" />
			<input type="hidden" id="lang"			name="lang" 			value="<?php echo hsc(KenedoPlatform::p()->getLanguageUrlCode());?>" />
			<!-- unencoded return url "<?php echo $this->returnUrl;?>" -->
			<input type="hidden" id="return" 		name="return" 			value="<?php echo KLink::base64UrlEncode($this->returnUrl);?>" />
			<input type="hidden" id="form_custom_1" name="form_custom_1" 	value="<?php echo hsc(KRequest::getString('form_custom_1'));?>" />
			<input type="hidden" id="form_custom_2" name="form_custom_2" 	value="<?php echo hsc(KRequest::getString('form_custom_2'));?>" />
			<input type="hidden" id="form_custom_3" name="form_custom_3" 	value="<?php echo hsc(KRequest::getString('form_custom_3'));?>" />
			<input type="hidden" id="form_custom_4" name="form_custom_4" 	value="<?php echo hsc(KRequest::getString('form_custom_4'));?>" />

			<input type="hidden"
			       id="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
			       name="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
			       value="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenValue());?>" />

		</div>

		<div class="clear"></div>

	</form>
</div>
</div>