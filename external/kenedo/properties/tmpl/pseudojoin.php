<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A pseudo join renders exactly like a real join - a picker over the records the declared
 * modelMethod returns - so this delegates rather than duplicating that template.
 *
 * It has to exist as its own file: getAdminTemplateFile() resolves the template from the property
 * TYPE name, so without it a pseudojoin field renders as nothing at all. That failure is quiet and
 * expensive - the field simply does not appear in the form, nothing is submitted for it, and the
 * insert then fails on a NOT NULL column (or silently stores a null) far away from the cause.
 *
 * Keeping it as a file also preserves the shadow mechanism: a site can override pseudojoin.php in
 * its customization folder independently of join.php.
 *
 * @var $this KenedoPropertyPseudojoin
 */

require(KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties/tmpl/join.php');
