<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A paper of the dispatch as the page of a PDF: $this->paper says which. Each part can be overridden alone.
 *
 * @var $this ConfigboxViewAdmindispatchpapers
 */
?>
<!DOCTYPE html>
<html lang="<?php echo hsc(substr((string) KText::getLanguageTag(), 0, 2));?>">
<head>
	<meta charset="UTF-8">
	<?php $this->renderView('styles');?>
</head>
<body class="<?php echo $this->isSmall ? 'small' : 'sheet';?>">
<?php
if ($this->paper === 'picklist' || $this->paper === 'handover') {
	$this->renderView($this->paper);
}
else {
	foreach ($this->parcels as $index => $parcel) {
		$this->parcel = $parcel;
		foreach (($this->paper === 'slips') ? array('slip') : ($this->withSlips ? array('label', 'slip') : array('label')) as $partIndex => $part) {
			echo '<div class="page'.(($index + $partIndex > 0) ? ' page-next' : '').'">';
			$this->renderView($part);
			echo '</div>';
		}
	}
}
?>
</body>
</html>
