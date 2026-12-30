<?php

namespace Rovexo\CbxCore\Framework\Errors;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Throwable;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * Something went wrong that the caller cannot do anything about.
 *
 * A misconfigured model, a query that failed, a file that would not write. These get logged with a
 * diagnostic identifier and answered with 500 and an apology - deliberately WITHOUT the detail,
 * which belongs in the log rather than in a response that a shop's customer might see.
 *
 * If you are about to throw one of these because a value was unacceptable, throw a
 * KenedoValidationException instead - the difference is the whole point of having both.
 */
#[LegacyName('KenedoSystemException')]
class SystemException extends KenedoException {

	/**
	 * @var string Identifier of the log entry that holds the detail, empty when built directly
	 * @see KenedoSystemException::logged()
	 */
	protected $identifier = '';

	/**
	 * Logs the diagnostic detail and builds an exception carrying only what is safe to show.
	 *
	 * Use this rather than `new KenedoSystemException($detail)`. The detail belongs in the log: a
	 * response may be read by a shop's customer, and a failed query's text tells them nothing they
	 * can act on while telling an attacker plenty. The identifier is what ties the apology they do
	 * see to the entry an operator can look up, which is the same bargain the rest of this codebase
	 * already makes with KLog::log()'s return value.
	 *
	 * @param string $detail The full diagnostic text - goes to the log, never into a response
	 * @param string $logType Log file to write to
	 * @return self
	 */
	public static function logged($detail, $logType = 'error') {

		$identifier = KLog::log($detail, $logType);

		$exception = new self('A system error occurred. See identifier "'.$identifier.'" in the ConfigBox error log.');
		$exception->identifier = (string) $identifier;

		return $exception;

	}

	/**
	 * Wraps a raw exception that reached a layer which has to report a type.
	 *
	 * Keeps the file, line and trace in the log - the same detail KLog::logException() writes, which
	 * is what makes a 500 diagnosable at all - while the exception that travels onwards carries only
	 * the identifier. $context says what was being attempted, because a trace alone rarely does.
	 *
	 * @param Throwable $e The exception that was caught
	 * @param string $context What the code was doing when it happened
	 * @return self
	 */
	public static function fromException($e, $context = '') {

		$detail = ($context !== '') ? $context.': ' : '';
		$detail .= $e->getMessage().' in '.$e->getFile().':'.$e->getLine().".\nTrace:\n".$e->getTraceAsString();

		$wrapped = self::logged($detail);

		// The wrapping level is the INNERMOST one that knows anything, so it has to seed the trail.
		// This is a new object; the context the caller just recorded on the exception it caught would
		// otherwise be thrown away, and the reason would arrive naming every level ABOVE the one that
		// actually failed. Anything the original already collected comes across too.
		if ($e instanceof KenedoException) {
			foreach ($e->getContextTrail() as $inherited) {
				$wrapped->addContext($inherited);
			}
		}

		$wrapped->addContext($context);

		return $wrapped;

	}

	/**
	 * @return string Identifier of the log entry holding the detail, empty if there is none
	 */
	public function getIdentifier() {
		return $this->identifier;
	}

}
