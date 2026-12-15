<?php 
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyGroupstart
 */

if ($this->getPropertyDefinition('toggle') == true) {

	$sessionKey = $this->getSessionKey();
	$defaultState = $this->getPropertyDefinition('defaultState', 'closed');
	$state = KSession::get($sessionKey, $defaultState, 'kenedo');

	// A link that names the group (&open=<name>) gets it unfolded, whatever was remembered.
	if ($this->isOpenedByRequest()) {
		$state = 'opened';
	}

	$fieldsetClasses = 'cb-field-group cb-field-group-'.$this->propertyName.' property-name-'.$this->propertyName.' cb-field-group--toggles';

	if ($state == 'opened') {
		$fieldsetClasses .= ' cb-field-group--open';
	}
	else {
		$fieldsetClasses .= ' cb-field-group--closed';
	}
}
else {
	$fieldsetClasses = 'cb-field-group cb-field-group-'.$this->propertyName.' property-name-'.$this->propertyName.' cb-field-group--open';
	$state = 'opened';
}

// A group whose every property is hidden on this host would otherwise render as an empty titled
// box - the heading and the frame with nothing in them. The group's own 'platforms' setting says
// where it applies, and isVisible() already answers it; what was missing is emitting the class,
// because this property renders its OWN div: usesWrapper() is false, so the wrapper in
// default-form.php never runs and the `invisible-field` that KenedoProperty::__construct puts in
// $cssClasses for ordinary fields is never printed here.
//
// Two things make the one class enough. The CSS rule is `.cb-content .invisible-field`, NOT scoped
// to `.cb-field`, so it matches this div; and kenedo.js's appliesWhen pass skips any row carrying
// the class, so a condition that happens to be satisfied cannot un-hide a group its host does not
// have. Hiding the opening div takes the group's contents with it, which is why the matching
// 'groupend' needs nothing - it must keep closing the tags either way.
if ($this->isVisible() == false) {
	$fieldsetClasses .= ' invisible-field';
}

// 'groupClass': extra classes, e.g. cb-field-group--plain for a group that only gathers fields
// (to show or hide them together) and draws no frame and no heading of its own.
if ($this->getPropertyDefinition('groupClass', '') != '') {
	$fieldsetClasses .= ' '.$this->getPropertyDefinition('groupClass');
}

// A group with an appliesWhen starts hidden when it does not apply, like a field does (default-form.php):
// kenedo.js rules from then on. Hiding a GROUP leaves the values of its fields alone - only a hidden
// field is emptied - which is why the Settings screen gates whole blocks this way.
$groupStyle = '';
if ($this->getPropertyDefinition('appliesWhen') && isset($this->data) && is_object($this->data) && $this->applies($this->data) == false) {
	$groupStyle = ' style="display:none"';
}

// 'sectionTitle' / 'sectionIntro': a heading above this group that names the section it opens (the
// Settings screen's "Store basics", "Checkout and payments" ...). Outside the group's own box, so
// folding or hiding the group leaves it. 'sectionNote' (HTML) adds a line under the intro.
$sectionHtml = '';
if ($this->getPropertyDefinition('sectionTitle', '') != '') {
	$sectionKey = (string) $this->getPropertyDefinition('sectionKey', $this->propertyName);
	$sectionHtml = '<div class="cb-form-section-head" data-section="'.hsc($sectionKey).'" id="cb-form-section-'.hsc($sectionKey).'">';
	$sectionHtml .= '<h2 class="cb-form-section-title">'.hsc($this->getPropertyDefinition('sectionTitle')).'</h2>';
	if ($this->getPropertyDefinition('sectionIntro', '') != '') {
		$sectionHtml .= '<p class="cb-form-section-intro">'.hsc($this->getPropertyDefinition('sectionIntro')).'</p>';
	}
	if ($this->getPropertyDefinition('sectionNote', '') != '') {
		$sectionHtml .= '<div class="bs-callout bs-callout-info cb-form-section-note">'.$this->getPropertyDefinition('sectionNote').'</div>';
	}
	$sectionHtml .= '</div>';
}

// A group that opens and closes has a real button in its heading - keyboard-reachable, with its state
// for assistive technology (kenedo.js keeps aria-expanded in step). The heading stays the click area
// and keeps its classes, so the hosts' chevrons and the delegated handler match as before.
$contentId = 'cb-field-group-content-'.($this->model ? $this->model->getModelName().'-' : '').$this->propertyName;
if ($this->getPropertyDefinition('toggle') == true) {
	$legend = '<button type="button" class="cb-heading-toggle cb-field-group-toggle" aria-expanded="'.($state == 'opened' ? 'true' : 'false').'" aria-controls="'.hsc($contentId).'">'.hsc($this->getPropertyDefinition('title')).'</button>';
}
else {
	$legend = hsc($this->getPropertyDefinition('title'));
}

$html = $sectionHtml.'<div class="'.hsc($fieldsetClasses).'"'.$groupStyle.' data-property-definition="'.hsc(json_encode($this->getPropertyDefinition())).'">';

// A group without a title has no heading (an empty h2 would still take its margins).
if ($legend !== '') {
	$html .= '
	<h2 class="cb-field-group-legend">'.$legend.'</h2>';
}

if ($this->getPropertyDefinition('toggle') == true) {
	$html .= '<input style="display:none" class="cb-field-group-state" type="hidden" name="toggle-state-'.hsc($this->propertyName).'" value="'.hsc($state).'" />';
}
$html .= '<div class="cb-field-group-content" id="'.hsc($contentId).'">';

if ($this->getPropertyDefinition('notes', '') != '') {

	$heading = $this->getPropertyDefinition('noteHeading', '');

	// Notes are hidden by default (admin.css, .help-text). 'showNotes' is for a group whose fields
	// make no sense without the explanation - the note then shows as the group's first lines.
	$notesClasses = 'bs-callout bs-callout-info help-text';
	if ($this->getPropertyDefinition('showNotes', false)) {
		$notesClasses .= ' help-text--shown';
	}

	$html .= '<div class="'.$notesClasses.'">';
	if ($heading) {
		$html .= '<h4 class="cb-field-group-notes-title">'.hsc($heading).'</h4>';
	}
	$html .= $this->getPropertyDefinition('notes', '');
	$html .= '</div>';
}
$html .= '<div class="cb-field-group-body">';

echo $html;