<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSelectionlist */

// The button that unfolds and folds a line's selections (configbox/selectionlist). Folded to begin with:
// the page is printed that way, so nothing jumps when the script arrives.
echo $this->getNoScriptStyle();
?>
<button type="button" class="cb-selections-toggle"
        aria-expanded="false"
        aria-controls="<?php echo hsc($this->targetId);?>"
        data-label-more="<?php echo hsc($this->getShowAllLabel());?>"
        data-label-less="<?php echo hsc($this->getShowFewerLabel());?>"><span class="cb-selections-toggle-label"><?php echo hsc($this->getShowAllLabel());?></span></button>
