<?php
class ConfigboxQuickeditHelper {

	/**
	 * Builds the endpoint URL a quick-edit delete button calls.
	 *
	 * These used to be plain links to `task=delete&quickedit=1`, which deleted the record and then
	 * redirected back to wherever you came from. That redirect was one of the three things delete()
	 * could do instead of answering, and it is gone: delete() now always returns JSON. The button
	 * therefore does the two steps itself — call the endpoint, check the response, then reload the page
	 * — which is what getDeleteHandlerScript() wires up.
	 *
	 * output_mode=view_only is what makes the host render the component output alone, so the response
	 * is the JSON and nothing else.
	 *
	 * @param string $controller Admin controller owning the record (e.g. 'adminquestions').
	 * @param int    $recordId
	 * @return string An escaped URL, ready for an HTML attribute.
	 */
	static function getDeleteEndpointUrl($controller, $recordId) {

		$url = 'index.php?option=com_configbox'
			. '&controller=' . rawurlencode($controller)
			. '&task=delete'
			. '&ids=' . intval($recordId)
			. '&output_mode=view_only';

		return htmlspecialchars(KLink::getRoute($url, false), ENT_QUOTES, 'UTF-8');

	}

	/**
	 * The one-time click handler behind the quick-edit delete buttons.
	 *
	 * Emitted once per page, next to the first set of buttons, rather than shipped as a separate asset:
	 * the quick-edit toolbar is rendered by this helper into arbitrary frontend templates, and there is
	 * no enqueue point common to all of them. It is deliberately dependency-free — no jQuery, no
	 * RequireJS — so it works wherever the toolbar appears.
	 *
	 * Behaviour matches what the redirect used to do: delete, then show the page afresh. On failure it
	 * reports rather than silently reloading, which the redirect could not do.
	 *
	 * @return string A <script> block, or '' if it has already been emitted for this request.
	 */
	static function getDeleteHandlerScript() {

		static $emitted = false;

		if ($emitted) {
			return '';
		}

		$emitted = true;

		$failedMessage = json_encode(KText::_('The record could not be deleted.'));

		ob_start();
		?>
		<script type="text/javascript">
			(function () {
				'use strict';
				document.addEventListener('click', function (event) {

					const button = event.target.closest('.cb-quickedit-delete');

					if (!button) {
						return;
					}

					event.preventDefault();

					const url = button.getAttribute('data-cb-delete-url');

					if (!url) {
						return;
					}

					// Go through configbox/server like every other call to the backend does - it is the
					// one place that knows what an endpoint can answer, so this handler does not have to.
					// Guarded because the AMD loader may not have finished on a cold page load, and
					// calling it before it exists is an intermittent failure rather than an obvious one.
					if (typeof window.cbrequire !== 'function') {
						window.console && window.console.warn('ConfigBox quick-edit: the AMD loader is not ready yet.');
						return;
					}

					window.cbrequire(['configbox/server'], function (server) {

						server.requestUrl(url)
							.then(function (response) {
								// Step two: only once the delete actually happened do we load the new view.
								if (response.ok) {
									window.location.reload();
									return;
								}
								window.alert(response.errors.length ? response.errors.join('\n') : <?php echo $failedMessage;?>);
							})
							.catch(function (error) {
								window.console && window.console.error('ConfigBox quick-edit delete failed', error);
								window.alert(<?php echo $failedMessage;?>);
							});

					});

				});
			}());
		</script>
		<?php
		return ob_get_clean();

	}

	/**
	 * @param ConfigboxQuestion $element
	 *
	 * @return string
	 * @deprecated Use getQuestionButtons instead
	 */
	static function renderElementButtons($element) {
		return self::getQuestionEditButtons($element);
	}

	/**
	 * @param ConfigboxAnswer $option
	 * @deprecated Use ConfigboxQuickeditHelper::getAnswerEditButtons instead
	 * @return string HTML with edit buttons
	 */
	static function renderXrefButtons($option) {
		return self::getAnswerEditButtons($option);
	}

	/**
	 * @param ConfigboxQuestion $question
	 *
	 * @return string HTML with edit buttons
	 */
	static function getQuestionEditButtons(ConfigboxQuestion $question) {
		ob_start();
		?>
		<div class="quick-edit-buttons quick-edit-buttons-question">
			<?php echo self::getDeleteHandlerScript();?>
			<a class="cb-quickedit-delete" title="<?php echo KText::_('Delete Question');?>" href="#" data-cb-delete-url="<?php echo self::getDeleteEndpointUrl('adminquestions', $question->id);?>">
				<i class="fa fa-trash" aria-hidden="true"></i>
			</a>			
			<a title="<?php echo KText::_('Edit Question');?>" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminquestions&task=edit&id=' . $question->id);?>">
				<i class="fa fa-edit" aria-hidden="true"></i>
			</a>
		</div>
		<?php
		$output = ob_get_clean();
		return $output;
	}

	/**
	 * @param ConfigboxAnswer $answer
	 *
	 * @return string HTML with edit buttons
	 */
	static function getAnswerEditButtons(ConfigboxAnswer $answer) {
		ob_start();
		?>
		<div class="quick-edit-buttons quick-edit-buttons-answer">
			<?php echo self::getDeleteHandlerScript();?>
			<a class="quick-edit-button-edit cb-quickedit-delete" title="<?php echo KText::_('Delete Answer');?>" href="#" data-cb-delete-url="<?php echo self::getDeleteEndpointUrl('adminanswers', $answer->id);?>">
				<i class="fa fa-trash" aria-hidden="true"></i>
			</a>
			<a data-modal-width="1000" data-modal-height="700" title="<?php echo KText::_('Edit Answer');?>" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminanswers&task=edit&id=' . $answer->id);?>">
				<i class="fa fa-edit" aria-hidden="true"></i>
			</a>
		</div>
		<?php
		$output = ob_get_clean();
		return $output;
	}

	/**
	 * @param ConfigboxRecordPage|ConfigboxPageData $page Configurator page data (as from ConfigboxModelConfiguratorpage::getPage)
	 * @param ConfigboxProductData $product Product data (as from ConfigboxModelProduct::getProduct)
	 * @return string
	 * @see ConfigboxModelConfiguratorpage::getPage, ConfigboxModelProduct::getProduct
	 */
	static function renderConfigurationPageButtons($page, $product = NULL) {
		ob_start();
		?>
		<div class="quick-edit-buttons quick-edit-buttons-page">

			<a class="trigger-show-page-edit-buttons" title="<?php echo KText::_('Edit Configurator Page');?>">
				<i class="fa fa-edit" aria-hidden="true"></i>
			</a>
			
			<div class="page-edit-buttons">
				
				<div class="toolbarbutton">
					<a class="trigger-hide-page-edit-buttons">
						<i class="fa fa-times-circle" aria-hidden="true"></i><?php echo KText::_('Close');?>
					</a>
				</div>
				<div class="toolbarbutton">
					<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminquestions&prefill_page_id='.$page->id.'&task=edit&id=0');?>">
						<i class="fa fa-plus-square" aria-hidden="true"></i><?php echo KText::_('Add Question');?>
					</a>
					
				</div>
				<div class="toolbarbutton">
					<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminpages&task=edit&id=0&prefill_product_id='.(int)$page->product_id);?>">
						<i class="fa fa-plus-square" aria-hidden="true"></i><?php echo KText::_('Add Page');?>
					</a>
				</div>
				<div class="toolbarbutton">
					<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminpages&task=edit&id='.$page->id);?>">
						<i class="fa fa-edit" aria-hidden="true"></i><?php echo KText::_('Edit Page');?>
					</a>
				</div>
				<div class="toolbarbutton">
					<?php echo self::getDeleteHandlerScript();?>
					<a class="toolbarimage cb-quickedit-delete" href="#" data-cb-delete-url="<?php echo self::getDeleteEndpointUrl('adminpages', $page->id);?>">
						<i class="fa fa-trash" aria-hidden="true"></i><?php echo KText::_('Delete Page');?>
					</a>
				</div>
				<?php if ($product) { ?>
					<div class="toolbarbutton">
						<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts&task=edit&id='.$product->id);?>">
							<i class="fa fa-edit" aria-hidden="true"></i><?php echo KText::_('Edit Product');?>
						</a>
					</div>
				<?php } ?>

			</div>
			
		</div>
		<?php
		$output = ob_get_clean();
		return $output;
	}

	/**
	 * @param ConfigboxProductData $product Product data (as from ConfigboxModelProduct::getProduct)
	 * @return string
	 * @see ConfigboxModelProduct::getProduct
	 */
	static function renderProductPageButtons($product = NULL) {
		ob_start();
		?>
		<div class="quick-edit-buttons quick-edit-buttons-product-page">
			
			<div class="toolbarbutton">
				<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminpages&prefill_prod_id='.$product->id.'&task=edit&id=0');?>">
					<i class="fa fa-plus-square" aria-hidden="true"></i><?php echo KText::_('Add Page');?>
			 	</a>
			</div>
			
			<div class="toolbarbutton">
				<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts&task=edit&id='.$product->id);?>">
					<i class="fa fa-edit" aria-hidden="true"></i><?php echo KText::_('Edit Product');?>
				</a>
			</div>
			
			<div class="clear"></div>
		</div>
		<?php
		$output = ob_get_clean();
		return $output;
	}

	/**
	 * @param ConfigboxProductListData $listing Listing data (as from ConfigboxModelProductlist::getProductList)
	 * @return string
	 * @see ConfigboxModelProductlist::getProductList
	 */
	static function renderProductListButtons($listing) {
		ob_start();
		?>

		<div class="quick-edit-buttons quick-edit-buttons-product-list-page">
			<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts&task=edit&id=0');?>">
				<i class="fa fa-plus-square" aria-hidden="true"></i><?php echo KText::_('Add Product');?>
			</a>
			<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminlists&task=edit&id=0');?>">
				<i class="fa fa-plus-square" aria-hidden="true"></i><?php echo KText::_('Add product list');?>
			</a>
			<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminlists&id='.$listing->id.'&task=edit');?>">
				<i class="fa fa-edit" aria-hidden="true"></i><?php echo KText::_('Edit product list');?>
			</a>
		</div>

		<?php
		$output = ob_get_clean();
		return $output;
	}

	/**
	 * @param ConfigboxProductData $product Product data (as from ConfigboxModelProduct::getProduct)
	 * @return string
	 * @see ConfigboxModelProduct::getProduct
	 */
	static function renderProductButtons($product = NULL) {
		ob_start();
		?>
		<div class="quick-edit-buttons quick-edit-buttons-product">
			
			<?php echo self::getDeleteHandlerScript();?>
			<a class="cb-quickedit-delete" title="<?php echo KText::_('Delete Product');?>" href="#" data-cb-delete-url="<?php echo self::getDeleteEndpointUrl('adminproducts', $product->id);?>">
				<i class="fa fa-trash" aria-hidden="true"></i><?php echo KText::_('Delete Product');?>
			</a>
			
			<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts&task=edit&id='.$product->id);?>">
				<i class="fa fa-edit" aria-hidden="true"></i><?php echo KText::_('Edit Product');?>
			</a>
			<?php if (!$product->isConfigurable) { ?>
				<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminpages&task=edit&id=0&prefill_product_id='.$product->id);?>">
					<i class="fa fa-plus-square" aria-hidden="true"></i><?php echo KText::_('Add Page');?>
				</a>
			<?php } ?>
			
			<div class="clear"></div>
		</div>
		<?php
		$output = ob_get_clean();
		return $output;
	}
	
}