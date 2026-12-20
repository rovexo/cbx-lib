<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// The reference of customer webhooks as a document of its own. Each section is a part (see the view).
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title><?php echo hsc($this->pageTitle);?></title>
	<?php foreach ($this->stylesheets as $stylesheet) { ?>
	<link rel="stylesheet" href="<?php echo hsc($stylesheet);?>">
	<?php } ?>
</head>
<body class="cbx-api-docs cbx-webhook-docs">
	<?php $this->renderView('header');?>
	<div class="cbx-webhook-docs-body">
		<?php $this->renderView('toc');?>
		<main class="cbx-webhook-docs-main">
			<?php $this->renderView('answering');?>
			<?php $this->renderView('headers');?>
			<?php $this->renderView('signature');?>
			<?php $this->renderView('payload');?>
			<?php $this->renderView('events');?>
			<?php $this->renderView('resources');?>
			<?php $this->renderView('api');?>
		</main>
	</div>
</body>
</html>
