<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Exception;
use Rovexo\CbxCore\Catalog\Models\ListsModel as ConfigboxModelLists;
use Rovexo\CbxCore\Catalog\Views\Admin\ListView as ConfigboxViewAdminlist;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\RecordPages;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminlist')]
class ListView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminlist';

	public $component = 'com_configbox';
	public $controllerName = 'adminlists';

	/**
	 * @return ConfigboxModelLists
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelLists');
	}

	function getPageTitle() {
		return KText::_('Product List');
	}

	/**
	 * Where the host keeps a page per record it adds the code to show the record in a text (WordPress' shortcode)
	 */
	function prepareTemplateVarsForm() {

		parent::prepareTemplateVarsForm();

		if (Cbx::container()->has(RecordPages::class)) {
			if ($this->record->id) {
				$this->contentAfterTitle = KText::_('WORDPRESS_RECORD_SHORTCODES_LISTING_HINT').'<br /><br />';
				$this->contentAfterTitle .= hsc(Cbx::get(RecordPages::class)->getEmbedCode('productlist', (int) $this->record->id));

				$this->contentAfterTitle .= '<br /><br />';
				$this->contentAfterTitle .= KText::_('WORDPRESS_PAGE_URL_HINT').'<br /><br />';
				$url = KLink::getRoute('index.php?option=com_configbox&view=productlist&list_id='.$this->record->id);
				$this->contentAfterTitle .= '<a target="_blank" href="'.hsc($url).'">'.hsc($url).'</a><br />';
			}
		}

	}

}