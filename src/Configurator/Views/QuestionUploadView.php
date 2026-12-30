<?php

namespace Rovexo\CbxCore\Configurator\Views;

use Rovexo\CbxCore\Configurator\Views\QuestionUploadView as ConfigboxViewQuestion_Upload;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_map;
use function implode;
use function preg_split;
use function round;
use function sprintf;
use function str_replace;
use function strtolower;
use function strtoupper;

#[LegacyName('ConfigboxViewQuestion_Upload')]
class QuestionUploadView extends ConfigboxViewQuestion {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question_upload';

	/**
	 * @var string The file chooser's accept attribute: the question's extensions (".png,.pdf")
	 */
	public $acceptedTypes = '';

	/**
	 * @var string What the drop zone says the question takes ("PNG, PDF · up to 5 MB")
	 */
	public $uploadLimitsText = '';

	/**
	 * @var string[] The file extensions the question takes, lower case without the dot (none: any)
	 */
	public $extensions = [];

	/**
	 * @var int The size limit in bytes (0: none). The server checks it again on the stored file.
	 */
	public $maxBytes = 0;

	/**
	 * @var string What a file over the size limit gets, before it is sent
	 */
	public $tooLargeText = '';

	/**
	 * @var string What a file of another type gets, before it is sent
	 */
	public $typeNotAcceptedText = '';

	function prepareTemplateVars() {
		parent::prepareTemplateVars();

		if (!$this->question) {
			return;
		}

		$extensions = preg_split('/[\s,]+/', str_replace('.', '', strtolower((string) $this->question->upload_extensions)), -1, PREG_SPLIT_NO_EMPTY);
		$this->extensions = $extensions;

		$this->acceptedTypes = implode(',', array_map(function($extension) {
			return '.'.$extension;
		}, $extensions));

		$limits = [];
		if ($extensions) {
			$limits[] = strtoupper(implode(', ', $extensions));
			$this->typeNotAcceptedText = sprintf(KText::_('UPLOAD_TYPE_NOT_ACCEPTED', 'This file type is not accepted. Accepted types: %s.'), strtoupper(implode(', ', $extensions)));
		}
		if ((float) $this->question->upload_size_mb > 0) {
			$limits[] = sprintf(KText::_('UPLOAD_MAX_SIZE', 'up to %s MB'), (float) $this->question->upload_size_mb);
			$this->maxBytes = (int) round((float) $this->question->upload_size_mb * 1048576);
			$this->tooLargeText = sprintf(KText::_('UPLOAD_TOO_LARGE', 'This file is larger than %s MB. Choose a smaller one.'), (float) $this->question->upload_size_mb);
		}
		$this->uploadLimitsText = implode(' · ', $limits);

	}

}
