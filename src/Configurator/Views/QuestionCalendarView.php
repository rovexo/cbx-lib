<?php

namespace Rovexo\CbxCore\Configurator\Views;

use Rovexo\CbxCore\Configurator\Views\QuestionCalendarView as ConfigboxViewQuestion_Calendar;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function json_encode;

#[LegacyName('ConfigboxViewQuestion_Calendar')]
class QuestionCalendarView extends ConfigboxViewQuestion {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question_calendar';

	/**
	 * @var string The earliest date that can be chosen, formatted; empty when there is no limit (at the moment)
	 */
	public $earliestDate = '';

	/**
	 * @var string The latest date that can be chosen, formatted; empty when there is no limit (at the moment)
	 */
	public $latestDate = '';

	function prepareTemplateVars() {
		parent::prepareTemplateVars();

		if ($this->question) {

			$minimum = $this->question->getMinimumValue();
			$maximum = $this->question->getMaximumValue();

			$this->earliestDate = ($minimum !== null) ? $this->question->getOutputValue($minimum) : '';
			$this->latestDate = ($maximum !== null) ? $this->question->getOutputValue($maximum) : '';

			// For the date picker. A calculated limit that changes comes with cbValidationChange
			$this->questionDataAttributes .= ' data-min-date="'.hsc((string) $minimum).'" data-max-date="'.hsc((string) $maximum).'" ';

		}

		// Add the locale info to the calendar (will be used in question type JS)
		$locale = [
			'closeText' => KText::_('CALENDAR_DONE_TEXT'),
			'prevText' => KText::_('CALENDAR_PREV_TEXT'),
			'nextText' => KText::_('CALENDAR_NEXT_TEXT'),
			'currentText' => KText::_('CALENDAR_CURRENT_TEXT'),
			'monthNames'=>[
				KText::_('January'),
				KText::_('February'),
				KText::_('March'),
				KText::_('April'),
				KText::_('May'),
				KText::_('June'),
				KText::_('July'),
				KText::_('August'),
				KText::_('September'),
				KText::_('October'),
				KText::_('November'),
				KText::_('December'),
			],
			'monthNamesShort'=>[
				KText::_('Jan'),
				KText::_('Feb'),
				KText::_('Mar'),
				KText::_('Apr'),
				KText::_('May'),
				KText::_('Jun'),
				KText::_('Jul'),
				KText::_('Aug'),
				KText::_('Sep'),
				KText::_('Oct'),
				KText::_('Nov'),
				KText::_('Dec'),
			],
			'dayNames'=>[
				KText::_('Sunday'),
				KText::_('Monday'),
				KText::_('Tuesday'),
				KText::_('Wednesday'),
				KText::_('Thursday'),
				KText::_('Friday'),
				KText::_('Saturday'),
				],
			'dayNamesShort'=>[
				KText::_('Sun'),
				KText::_('Mon'),
				KText::_('Tue'),
				KText::_('Wed'),
				KText::_('Thu'),
				KText::_('Fri'),
				KText::_('Sat'),
				],
			'dayNamesMin'=>[
				KText::_('Su'),
				KText::_('Mo'),
				KText::_('Tu'),
				KText::_('We'),
				KText::_('Th'),
				KText::_('Fr'),
				KText::_('Sa'),
			],
			'weekHeader'=>KText::_('CALENDAR_WEEK_HEADER'),
			'dateFormat'=>KText::_('CALENDAR_DATEFORMAT_JS'),
			'firstDay'=>(KText::_('CALENDAR_FIRSTDAY') === '1') ? 1 : 0,
			'isRTL'=>(KText::_('LANG_IS_RTL') === 'true') ? true : false,
			'showMonthAfterYear'=>(KText::_('CALENDAR_MONTH_AFTER_YEAR') === 'true') ? true:false,
			'yearSuffix'=>'',

		];

		$this->questionDataAttributes .= 'data-locale="'.hsc(json_encode($locale)).'"';

	}

}