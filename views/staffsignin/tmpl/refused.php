<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Why somebody does not get in.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\StaffSignInView
 */
?>
<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
<div class="cb-notice" role="alert"><strong><?php echo hsc($this->refusedTitle);?></strong> <?php echo hsc($this->refusedText);?></div>
<p class="cb-staff-signin-again"><a class="cb-btn cb-btn-outline" href="<?php echo hsc($this->urlForm);?>"><?php echo hsc($this->refusedButton);?></a></p>
