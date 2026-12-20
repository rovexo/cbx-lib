<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminorders */

// The filters fold away behind a Filters button like any list's (KenedoViewHelper::addFilterToggle);
// ones in use always show.
$taskButtonsHtml = (count($this->pageTasks)) ? KenedoViewHelper::renderTaskItems($this->pageTasks, 'list') : '';
$taskButtonsHtml = KenedoViewHelper::addFilterToggle($taskButtonsHtml, $this->hasActiveFilter);
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="cb-list" data-view="<?php echo hsc($this->view);?>">

    <div class="cb-toolbar">
        <?php if (!empty($this->pageTitle)) { ?>
            <h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1>
        <?php } ?>

        <?php echo $taskButtonsHtml; ?>

    </div>

    <?php if ($this->contentAfterTitle) { ?>
        <div class="cb-after-title"><?php echo $this->contentAfterTitle;?></div>
    <?php } ?>


	<?php // What kind of record: a step before the filters, which narrow within it. ?>
	<?php $this->renderView('kinds');?>

	<?php $this->renderView('filters');?>


	<div class="cb-messages">
		<div class="cb-messages-error alert alert-danger">
			<?php if (KenedoViewHelper::getMessages('error')) { ?>
				<ul>
					<?php foreach ( KenedoViewHelper::getMessages('error') as $message ) { ?>
						<li><?php echo $message; ?></li>
					<?php } ?>
				</ul>
			<?php } ?>
		</div>

		<div class="cb-messages-notice alert alert-success">
			<?php if (KenedoViewHelper::getMessages('notice')) { ?>
				<ul>
					<?php foreach ( KenedoViewHelper::getMessages('notice') as $message ) { ?>
						<li><?php echo $message; ?></li>
					<?php } ?>
				</ul>
			<?php } ?>
		</div>
	</div>


	<?php $this->renderView('table');?>

	<?php if (!$this->orders) {
		echo KenedoViewHelper::getEmptyListHtml($this->hasActiveFilter);
	} ?>

	<div class="cb-pagination">
		<?php echo $this->pagination;?>
	</div>

	<div class="cb-hidden-fields">

		<?php foreach ($this->listingData as $key=>$data) { ?>
			<div class="cb-list-data cb-list-data-<?php echo $key;?>" data-key="<?php echo $key;?>" data-value="<?php echo $data;?>"></div>
		<?php } ?>
		<!-- unencoded return url: "<?php echo KLink::base64UrlDecode($this->listingData['return']);?>" -->

	</div>

</div>
</div>
