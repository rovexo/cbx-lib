<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuote */

// What is quoted, above the record's form. Each part is a template of its own, so a store can override one
// alone: docs/customization/com_configbox_back_office_documents.md.
if ($this->quote) { ?>
	<div class="card mb-3 cb-quote-summary<?php echo $this->awaitsRelease ? ' cb-quote-awaits-release' : '';?>">
		<div class="card-body">
			<?php
			$this->renderView('head');
			$this->renderView('facts');
			$this->renderView('buyertype');
			$this->renderView('notes');
			$this->renderView('prices');
			// The quote's delivery, added by the person who prices it
			$this->renderView('delivery');
			if ($this->awaitsRelease) {
				$this->renderView('answer');
			}
			$this->renderView('totals');
			$this->renderView('vatidcheck');
			if ($this->detail) {
				$this->renderView('internalnote');
			}
			if (!empty($this->detail['revisions'])) {
				$this->renderView('revisions');
			}
			?>
		</div>
	</div>
<?php }

require(KPATH_DETAILS_TMPL);
