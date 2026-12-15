<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "color picker" question type: a hex colour code.
 *
 * The selection is the entered value itself. With an input restriction of integer or decimal
 * the base class treats it as a number (min/max bounds, a numeric `selected` field), otherwise as
 * text. Nothing to add here.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionColorpicker extends ConfigboxQuestion {

}
