<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\LanguageLinks;

/**
 * The present page in the site's other languages, for Joomla: the language filter plugin prints its hreflang links
 * from this and the language switcher (mod_languages) leads there. Both look for a class of this name in this file.
 *
 * A page that answers nothing here goes by Joomla's menu associations.
 */
class ConfigboxHelperAssociation {

	/**
	 * @return string[] Language tag => link (not yet routed)
	 */
	public static function getAssociations() {
		return Cbx::get(LanguageLinks::class)->getForPage();
	}

}
