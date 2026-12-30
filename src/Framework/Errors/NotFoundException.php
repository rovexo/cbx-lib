<?php

namespace Rovexo\CbxCore\Framework\Errors;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The thing being addressed does not exist.
 *
 * The third member of the typed set, and the one the other two cannot express. A missing record is
 * not a refusal of the caller's DATA (KenedoValidationException, 422) - the data may be perfectly
 * well-formed - and it is not a failure of ours (KenedoSystemException, 500) - nothing is broken.
 * It is an ordinary, expected answer that a caller must be able to tell apart from both, because
 * the three demand different reactions: fix the input, retry later, or stop looking.
 *
 * Controllers answer these with 404. Like a validation failure and unlike a system failure, it is
 * NOT logged as an error: asking for a record that has been deleted is normal traffic.
 *
 * ON "EXISTS BUT IS NOT YOURS". Use this for that case too, rather than a 403, wherever the
 * resource belongs to someone else - see the API contract's note on foreign cart positions. A 403
 * confirms the id is real, which turns any endpoint into a way of counting the store's records.
 *
 * @see KenedoValidationException  the data was refused (422)
 * @see KenedoSystemException      something broke (500)
 * @see docs/migration-to-cb4/exceptions-and-validation.md
 */
#[LegacyName('KenedoNotFoundException')]
class NotFoundException extends KenedoException {

	/**
	 * Builds the standard sentence, so every "no such thing" reads the same way and names both
	 * halves of what was looked for.
	 *
	 * @param string     $what An entity or record kind, in caller vocabulary, e.g. "question"
	 * @param string|int $id   The identifier that found nothing
	 * @return self
	 */
	public static function forRecord($what, $id) {
		return new self('No '.$what.' found with id '.$id.'.');
	}

}
