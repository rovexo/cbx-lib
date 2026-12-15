<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyDatetime
 */

// Native date input needs a YYYY-MM-DD value. Stored values are yy-mm-dd (optionally with a time part) or the
// legacy zero-date; normalise to the date part only, and blank out zero/empty dates.
$rawValue = $this->data->{$this->propertyName};
$dateValue = '';
if (!empty($rawValue) && strpos($rawValue, '0000-00-00') === false) {
	$dateValue = substr($rawValue, 0, 10);
}

?>

<input type="date"
       class="form-control cb-date-input"
       name="<?php echo hsc($this->propertyName);?>"
       id="<?php echo hsc($this->propertyName);?>"
       value="<?php echo hsc($dateValue);?>" />
