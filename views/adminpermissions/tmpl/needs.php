<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the person needs to do what their roles let them (Access\Staff\Readiness\ReadyCheck). A button puts it in place
 * (configbox/permissions, .cb-permissions-fix with data-fix), a link leads to where that is done.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
if (!$this->needs) {
	return;
}
$missing = $this->countMissing();
?>
<section class="cb-permissions-needs mb-4" data-missing="<?php echo (int) $missing;?>">
	<h2><?php echo hsc(sprintf(KText::_('READY_TITLE', 'What %s needs'), $this->person->name));?></h2>
	<?php if ($this->isReady()) { ?>
		<p class="mb-0"><span class="cb-permissions-pill is-ok"><?php echo hsc($this->getNeedState($this->needs[0]));?></span> <?php echo hsc(KText::_('READY_ALL', 'Account, sign-in and everything else the roles need.'));?></p>
	<?php } else { ?>
		<?php if ($missing) { ?><div class="alert alert-warning"><strong><?php echo hsc(($missing === 1) ? sprintf(KText::_('READY_ONE_MISSING', '%s cannot do all of this work yet: 1 thing is missing.'), $this->person->name) : sprintf(KText::_('READY_SOME_MISSING', '%1$s cannot do all of this work yet: %2$s things are missing.'), $this->person->name, $missing));?></strong><?php foreach ($this->waiting as $kind => $count) { ?><span class="d-block cb-permissions-waiting"><?php echo hsc(sprintf(KText::_('READY_REQUESTS_WAIT', 'Waiting, and nobody else can decide: %1$s (%2$s).'), $kind, $count));?></span><?php } ?></div><?php } ?>
		<p class="alert alert-danger cb-permissions-fix-error" role="alert" hidden="hidden"></p>
		<ul class="cb-permissions-need-list">
			<?php foreach ($this->needs as $need) { $note = $this->mayFix($need) ? $this->getFixNote($need) : ''; ?>
				<li data-need="<?php echo hsc($need->key);?>" data-state="<?php echo hsc($need->state);?>">
					<div class="cb-permissions-need-text"><strong><?php echo hsc($need->label);?></strong><span class="cb-permissions-covers"><?php echo hsc(trim($need->text.' '.$note));?></span></div>
					<span class="cb-permissions-pill <?php echo ($need->state === 'in_place') ? 'is-ok' : (($need->state === 'missing') ? 'is-warning' : '');?>"><?php echo hsc($this->getNeedState($need));?></span>
					<div class="cb-permissions-need-action">
						<?php if ($this->mayFix($need)) { ?>
							<button type="button" class="btn btn-sm btn-outline-secondary cb-permissions-fix" data-fix="<?php echo hsc($need->fix);?>"><span class="spinner-border spinner-border-sm" aria-hidden="true" hidden="hidden"></span> <?php echo hsc($need->action);?></button>
						<?php } elseif ($need->url !== '') { ?>
							<a class="btn btn-sm btn-outline-secondary" href="<?php echo hsc(strpos($need->url, 'index.php?option=com_configbox') === 0 ? KLink::getRoute($need->url, false) : $need->url);?>"><?php echo hsc($need->action);?></a>
						<?php } ?>
					</div>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>
</section>
