<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewLegaltextpdf
 *
 * A PDF of legal texts: the shared styles and letterhead, the title, each text (part 'section'), a new page between texts.
 */
?>
<!DOCTYPE html>
<html lang="<?php echo KText::getLanguageCode();?>">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title><?php echo hsc($this->document['title']);?></title>
	<?php echo $this->pdfDocument->getViewOutput('styles');?>
	<style>
		.legal-section + .legal-section { page-break-before: always; }
		.legal-section-date { font-size: 8.5pt; color: #454C57; margin: 0 0 4mm 0; }
		.cb-withdrawal-form-blank { border-bottom: 0.2mm solid #12161C; height: 8mm; margin-bottom: 2mm; }
	</style>
</head>
<body class="body-pdf body-pdf-legal">
<?php echo $this->pdfDocument->getViewOutput('letterhead');?>
<h1 class="document-title"><?php echo hsc($this->document['title']);?></h1>
<?php foreach ($this->document['sections'] as $section) {
	$this->section = $section;
	$this->renderView('section');
} ?>
</body>
</html>
