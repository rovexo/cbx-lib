<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminproducttransfer */

$modes = $this->getModes();

// The filters fold away behind a Filters button like any list's (KenedoViewHelper::addFilterToggle).
$hasActiveFilter = ((string) $this->filters['search'] !== '' || !in_array((string) $this->filters['published'], array('', 'all'), true) || !empty($this->filters['list']));
?>

<div <?php echo $this->getViewAttributes();?>>

	<?php
	/*
	 * THE CHROME IS THE STANDARD LIST CHROME, on purpose. Every other CBX list screen is
	 * `.cb-toolbar` (title, then `.cb-task-buttons` on the right), then `.cb-filters`, then the table -
	 * see external/kenedo/tmpl/default-table.php, which is what Kenedo generates for a plain model.
	 * This screen cannot use that template (it is two jobs, not one CRUD list), but it has no business
	 * LOOKING different: an operator who can use the Questions screen should recognise this instantly.
	 *
	 * What that replaced, and why. The first version was two stacked `<section>` cards, each with its
	 * own big `<h2>`, the export button UNDER the table, and the entire import block beneath THAT - so
	 * the main reason to open the screen sat below the fold behind a full product list, and neither
	 * action was where a CBX screen keeps its actions. Both are in the toolbar now, and import opens
	 * as a panel at the top instead of being appended to the bottom of the page.
	 */
	?>
	<div class="cb-toolbar">

		<h1 class="cb-title"><?php echo KText::_('Product Transfer');?></h1>

		<?php
		ob_start();
		?><div class="cb-task-buttons"><button type="button" class="btn btn-primary trigger-pt-export" disabled><?php echo KText::_('Export selected');?></button><button type="button" class="btn btn-outline-secondary trigger-pt-import-open"><?php echo KText::_('Import a package');?></button></div><?php
		echo KenedoViewHelper::addFilterToggle(ob_get_clean(), $hasActiveFilter);
		?>

	</div>

	<div class="cb-after-title cb-pt-intro">
		<?php echo KText::_('Tick products to export them as a package, or import a package from another ConfigBox site. A package carries each product with its pages, questions, answers, calculations, rules and images.');?>
	</div>

	<!-- ============================ IMPORT ============================ -->
	<?php
	/*
	 * Opened from the toolbar rather than shown permanently: the body of the page is the product list,
	 * and a form standing above it competes with the thing the operator came to read. The client drops
	 * `hidden` when the toolbar button is pressed - and also whenever a check or import is already in
	 * flight, so landing on the screen mid-import shows the progress rather than hiding it.
	 */
	?>
	<?php
	/*
	 * BOOTSTRAP 5 CLASSES, not bespoke ones. The Joomla admin this renders into ships BS5 and other CBX
	 * screens already use it (`alert alert-danger` in admincalculation, `form-control` in adminlicense).
	 * The first version of this panel used almost none of it - a bare <input type="file">, a <fieldset>
	 * with a <legend> for the radios, a paragraph of help - so every control fell back to the browser's
	 * unstyled default inside a hand-rolled box, which is exactly why it looked out of place. Anything
	 * added here should reach for a BS5 class before a `.cb-pt-*` one.
	 */
	?>
	<section class="cb-pt-import card mb-4" hidden
			 data-endpoint-check="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminproducttransfer&task=checkPackage'));?>">

		<?php
		/*
		 * A LABELLED CLOSE BUTTON, not Bootstrap's `.btn-close`. That one is drawn with a dark SVG
		 * background-image and needs `.btn-close-white` on a dark surface - so on this admin's dark
		 * scheme it rendered as an invisible hit area in the corner and the panel had, as far as the
		 * operator could tell, no way to close at all. A bordered button with a word in it is visible
		 * in both schemes, is a bigger target, and does not need a tooltip to be understood.
		 */
		?>
		<div class="card-header d-flex justify-content-between align-items-center">
			<h2 class="h5 mb-0 cb-pt-panel-title" data-title-import="<?php echo hsc(KText::_('Import a package'));?>" data-title-export="<?php echo hsc(KText::_('PT_EXPORT_PANEL_TITLE'));?>"><?php echo KText::_('Import a package');?></h2>
			<button type="button" class="btn btn-sm btn-outline-secondary trigger-pt-import-close">
				<?php echo KText::_('Close');?>
			</button>
		</div>

		<div class="card-body">

			<div class="cb-pt-step cb-pt-step-upload">

				<div class="row g-3">

					<div class="col-lg-5">
						<label class="form-label" for="cb-pt-file"><?php echo KText::_('Package file');?></label>
						<input type="file" id="cb-pt-file" class="form-control cb-pt-file-input" accept=".zip" />
						<div class="form-text"><?php echo KText::_('A .zip written by Export selected, here or on another site.');?></div>
					</div>

					<?php
					/*
					 * PLAIN RADIOS, NOT `.form-check-input`. Bootstrap's version draws the control with
					 * `appearance: none` plus a background image and its own CSS variables, and in this
					 * admin theme those resolve to nothing - the labels rendered and the circles were
					 * invisible, which is a worse failure than being unstyled because it looks like a
					 * layout with no control in it at all. (Found by screenshotting it; Playwright had
					 * already been telling me the radio "is not visible" and I read that as a timing
					 * problem.) Kenedo's own admin forms use selects and offer no radio to copy, so
					 * these are ordinary inputs laid out by hand.
					 *
					 * Radios rather than a select on purpose: there are two choices, one of them
					 * overwrites and deletes, and each needs a sentence of explanation. That belongs on
					 * screen, not behind a dropdown.
					 */
					?>
					<div class="col-lg-7">
						<span class="form-label d-block"><?php echo KText::_('How should the products be created?');?></span>
						<?php $first = true; foreach ($modes as $value => $label) { ?>
							<label class="cb-pt-mode<?php echo ($first ? '' : ' cb-pt-mode-destructive');?>">
								<input type="radio" name="cb-pt-mode" value="<?php echo hsc($value);?>"<?php echo ($first ? ' checked' : '');?> />
								<span class="cb-pt-mode-title"><?php echo hsc($label);?></span>
								<span class="cb-pt-mode-help">
									<?php echo ($first
										? KText::_('Every record gets a new ID, so the package is added alongside what is already here.')
										: KText::_('Overwrites the products the package came from and removes records this site has that the package does not. Use it to push from staging to live.'));?>
								</span>
							</label>
						<?php $first = false; } ?>
					</div>

				</div>

				<?php if ($this->canKeepHidden) { ?>
					<label class="cb-pt-mode cb-pt-hidden-choice mt-3">
						<input type="checkbox" class="cb-pt-is-hidden" value="1" />
						<span class="cb-pt-mode-title"><?php echo hsc(KText::_('PT_KEEP_HIDDEN', 'Keep them hidden until I release them in the builder'));?></span>
						<span class="cb-pt-mode-help"><?php echo hsc(KText::_('PT_KEEP_HIDDEN_HINT', 'Visitors see nothing of it yet. A product that is public here stays as it is, and the package becomes its working copy.'));?></span>
					</label>
				<?php } ?>

				<div class="mt-3">
					<button type="button" class="btn btn-primary trigger-pt-check" disabled>
						<?php echo KText::_('Check package');?>
					</button>
					<span class="form-text ms-2"><?php echo KText::_('Nothing is written until you confirm.');?></span>
				</div>

			</div>

			<!-- Findings from the check, revealed by JS -->
			<div class="cb-pt-step cb-pt-step-review" hidden>

				<h3 class="h6 text-uppercase text-muted mb-3"><?php echo KText::_('What this import would do');?></h3>

				<div class="cb-pt-package-summary"></div>
				<div class="cb-pt-findings"></div>
				<?php /* The ID choice sits between the findings and the acknowledgements, because it changes
				         what the findings say - it is the decision they follow from, not another tick. */ ?>
				<div class="cb-pt-id-choice"></div>
				<div class="cb-pt-acknowledgements" data-text-ack-language="<?php echo hsc(KText::_('PT_ACK_LANGUAGE', 'I understand texts in languages this site does not have are not imported.'));?>"></div>

				<div class="cb-pt-actions d-flex gap-2 mt-3">
					<button type="button" class="btn btn-primary trigger-pt-start" disabled>
						<?php echo KText::_('Import now');?>
					</button>
					<button type="button" class="btn btn-outline-secondary trigger-pt-cancel">
						<?php echo KText::_('Cancel');?>
					</button>
				</div>

			</div>

			<!-- Progress, revealed by JS while importing -->
			<div class="cb-pt-step cb-pt-step-progress" hidden>

				<h3 class="h6 text-uppercase text-muted mb-3 cb-pt-progress-title" data-title-import="<?php echo hsc(KText::_('Importing'));?>" data-title-export="<?php echo hsc(KText::_('PT_EXPORTING'));?>"><?php echo KText::_('Importing');?></h3>

				<div class="progress mb-2" role="progressbar" aria-label="<?php echo hsc(KText::_('Import progress'));?>" style="height:1.25rem">
					<div class="progress-bar progress-bar-striped progress-bar-animated cb-pt-progress-bar" style="width:0%"></div>
				</div>

				<div class="cb-pt-progress-text" data-text-export-done="<?php echo hsc(KText::_('PT_EXPORT_DONE_DOWNLOADING'));?>"></div>
				<ol data-text-open-builder="<?php echo hsc(KText::_('BUILDER_OPEN'));?>" class="cb-pt-steps list-unstyled small text-muted mt-2 mb-0"></ol>

			</div>

			<div class="cb-pt-error alert alert-danger mt-3 mb-0" hidden></div>

		</div>

	</section>

	<!-- ============================ EXPORT (the page body) ============================ -->
	<form class="cb-filters cb-pt-filters cb-filters--collapsible<?php echo $hasActiveFilter ? ' cb-filters--active' : '';?>" method="get" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducttransfer');?>">

		<input type="hidden" name="option" value="com_configbox" />
		<input type="hidden" name="controller" value="adminproducttransfer" />

		<?php
		/*
		 * `cb-list-filter form-control` / `form-select` are exactly what Kenedo puts on a generated
		 * list's filters (KenedoProperty::getFilterInput), so these end up as the same controls the
		 * operator sees on Questions or Orders. They were bare <input>/<select> at first, which is why
		 * they came out as raw browser widgets sitting next to properly styled ones.
		 */
		?>
		<div class="cb-filter input-group">
			<input type="search" class="cb-list-filter form-control" name="filter_search"
				   value="<?php echo hsc($this->filters['search']);?>"
				   placeholder="<?php echo hsc(KText::_('Filter by title or SKU'));?>" />
		</div>

		<div class="cb-filter input-group">
			<select class="cb-list-filter form-select" name="filter_published">
				<option value="all"><?php echo KText::_('No Status filter');?></option>
				<option value="1"<?php echo ($this->filters['published'] === '1' ? ' selected' : '');?>><?php echo KText::_('Published');?></option>
				<option value="0"<?php echo ($this->filters['published'] === '0' ? ' selected' : '');?>><?php echo KText::_('Unpublished');?></option>
			</select>
		</div>

		<?php if ($this->productLists) { ?>
			<div class="cb-filter input-group">
				<select class="cb-list-filter form-select" name="filter_list">
					<option value="0"><?php echo hsc(KenedoProperty::getFilterAllOptionLabel(KText::_('Product list')));?></option>
					<?php foreach ($this->productLists as $listId => $listTitle) { ?>
						<option value="<?php echo (int)$listId;?>"<?php echo ($this->filters['list'] === (int)$listId ? ' selected' : '');?>><?php echo hsc($listTitle);?></option>
					<?php } ?>
				</select>
			</div>
		<?php } ?>

		<div class="cb-filter input-group">
			<button type="submit" class="btn btn-outline-secondary"><?php echo KText::_('Apply filters');?></button>
		</div>

	</form>

	<div class="cb-messages"></div>

	<?php if (!$this->products) { ?>

		<p class="cb-pt-empty"><?php echo KText::_('No products match these filters.');?></p>

	<?php } else { ?>

		<table class="cb-pt-table">
			<thead>
				<tr>
					<th class="cb-pt-check">
						<input type="checkbox" class="trigger-pt-check-all" aria-label="<?php echo hsc(KText::_('Select all'));?>" />
					</th>
					<th><?php echo KText::_('ID');?></th>
					<th><?php echo KText::_('Title');?></th>
					<th><?php echo KText::_('SKU');?></th>
					<th><?php echo KText::_('Status');?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->products as $product) { ?>
					<tr>
						<td class="cb-pt-check">
							<input type="checkbox" class="cb-pt-product" value="<?php echo (int)$product->id;?>"
								   aria-label="<?php echo hsc(KText::sprintf('Select %s', ConfigboxProductTransferHelper::getRecordTitle($product)));?>" />
						</td>
						<td class="cb-pt-id"><?php echo (int)$product->id;?></td>
						<td><?php echo hsc(ConfigboxProductTransferHelper::getRecordTitle($product));?></td>
						<td><?php echo hsc($product->sku ?? '');?></td>
						<td>
							<?php if ($product->published) { ?>
								<span class="cb-pt-badge cb-pt-badge-on"><?php echo KText::_('Published');?></span>
							<?php } else { ?>
								<span class="cb-pt-badge cb-pt-badge-off"><?php echo KText::_('Unpublished');?></span>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>

		<div class="cb-pt-listbar">
			<span class="cb-pt-count"><?php echo KText::sprintf('Showing %s of %s products.', count($this->products), $this->totalProducts);?></span>
			<span class="cb-pt-selected-count"></span>
		</div>

	<?php } ?>

</div>
