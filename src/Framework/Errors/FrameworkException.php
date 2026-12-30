<?php

namespace Rovexo\CbxCore\Framework\Errors;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;

use function array_reverse;
use function defined;
use function implode;

defined('CB_VALID_ENTRY') or die();

/**
 * Base for every exception Kenedo raises deliberately.
 *
 * The point of the hierarchy is one question a caller always has to answer and previously could not:
 * IS THIS MY FAULT OR THE SYSTEM'S? A failed save can mean "you left the title empty" or "the
 * database is gone", and those need opposite handling - one is shown on the form, the other is
 * logged and apologised for. The old protocol answered both with `false` plus a string in
 * setError(), so every layer had to guess, and by the time a controller saw it the distinction was
 * gone. Copy made that worst: it recurses into child entities, and each level caught, flattened and
 * returned false, so an operator-fixable reason arrived as "a system error occurred".
 *
 * Catch this base type to mean "something Kenedo raised on purpose"; catch the subclasses to tell
 * the two apart.
 *
 * @see KenedoValidationException the caller can fix it
 * @see KenedoSystemException     the caller cannot
 */
#[LegacyName('KenedoException')]
class FrameworkException extends Exception {

	/**
	 * @var string[] Where this travelled on its way up, innermost first
	 * @see KenedoException::addContext()
	 */
	protected $contextTrail = array();

	/**
	 * Records that this exception passed through a level, so the reason arrives saying WHERE it
	 * happened as well as what it was.
	 *
	 * Copying recurses - a product copies its pages, each page copies its questions - and "Field
	 * Title cannot be empty" is nearly useless to an operator who asked to copy a product and has no
	 * idea which of forty child records it is about. Each level adds itself on the way up, so the
	 * controller can say "copy of Product 12 -> copy of Page 44 -> copy of Question 91: Field Title
	 * cannot be empty".
	 *
	 * The MESSAGE and, for a validation failure, the ISSUES are left untouched: the trail is context
	 * about the journey, not a replacement for the reason. That is the mistake the old protocol made
	 * every time it flattened one into the other.
	 *
	 * @param string $context What this level was doing, e.g. 'copy of Adminpages ID 44'
	 * @return $this
	 */
	public function addContext($context) {

		$context = (string) $context;

		if ($context !== '') {
			$this->contextTrail[] = $context;
		}

		return $this;

	}

	/**
	 * @return string[] Every level this passed through, innermost first
	 */
	public function getContextTrail() {
		return $this->contextTrail;
	}

	/**
	 * The message with its journey in front of it, outermost first - which is the order a human reads
	 * it in ("copying the product, then its page, then its question, and there it was").
	 *
	 * @return string
	 */
	public function getContextualMessage() {

		if (!$this->contextTrail) {
			return $this->getMessage();
		}

		return implode(' -> ', array_reverse($this->contextTrail)).': '.$this->getMessage();

	}

}
