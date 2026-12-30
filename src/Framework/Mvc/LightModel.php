<?php

namespace Rovexo\CbxCore\Framework\Mvc;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\LightModel as KenedoModelLight;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * DEPRECATED - extend KenedoModel instead.
 *
 * This existed to give a model the four-method error bag (setError / setErrors / getError /
 * getErrors) without the rest of KenedoModel. That bag is gone: a refusal is now a
 * KenedoValidationException and a failure a KenedoSystemException, so the one thing this class
 * offered is no longer something anyone should want - and the copy it kept was the last place in
 * the component where the retired protocol still existed.
 *
 * It is now an empty subclass of KenedoModel rather than a separate root, so customization code that
 * still names it keeps resolving - it simply gets a KenedoModel. Nothing in the component extends it
 * any more: the six models that did (cart, cartposition, configuratorpage, cleanup, product,
 * productlist) never touched the error bag either, and are plain KenedoModels now.
 *
 * IF YOU STILL EXTEND THIS, two things changed under you. KenedoModel's constructor records the
 * component and REFUSES an empty one, where this class had no constructor at all - so an override
 * that does not call parent::__construct($component) will now throw. And the four error methods are
 * gone rather than inherited: calling them is a fatal error, which is deliberate, because a silent
 * no-op would leave your code believing it had reported something.
 *
 * @deprecated Extend KenedoModel. Kept only so existing customization code resolves.
 * @see KenedoModel
 * @see docs/migration-to-cb4/exceptions-and-validation.md
 */
#[LegacyName('KenedoModelLight')]
class LightModel extends KenedoModel {

}
