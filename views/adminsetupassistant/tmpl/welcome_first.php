<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The first-time welcome: the hero (a demo licence's badge, what the next minutes do, Let's start, Look around first,
 * the phases as a path - part welcome_path) and four cards on what to expect. The required steps and what to have at
 * hand are this platform's and store's own ($this->requiredOpenTitles, ->requiredDoneTitles, ->haveAtHand) - Magento
 * has no "Your business" and no checkout of ours.
 *
 * Hooks: .cb-sa-start, .cb-sa-look-around.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<section class="cb-sa-hero" aria-labelledby="cb-sa-hero-title">
	<div class="cb-sa-hero-text">
		<?php if ($this->licenceIsDemo) { ?>
			<span class="cb-sa-hero-pill"><span class="fa fa-key" aria-hidden="true"></span>
				<?php if ($this->demoDaysLeft !== null) { ?>
					<?php echo hsc(sprintf(($this->demoDaysLeft === 1) ? KText::_('SETUP_WELCOME_DEMO_DAY', 'Demo licence · every add-on included · 1 day left') : KText::_('SETUP_WELCOME_DEMO_DAYS', 'Demo licence · every add-on included · %d days left'), $this->demoDaysLeft));?>
				<?php } else { ?>
					<?php echo hsc(KText::_('SETUP_WELCOME_DEMO_ALL', 'Demo licence · every add-on included'));?>
				<?php } ?>
			</span>
		<?php } ?>
		<h1 class="cb-sa-hero-title" id="cb-sa-hero-title"><?php echo KText::_('SETUP_WELCOME_TITLE', 'Welcome to CBX');?></h1>
		<p class="cb-sa-hero-lead"><?php echo hsc(sprintf(KText::_('SETUP_WELCOME_LEAD_SELL', 'Let’s get your store ready to sell configurable products. We ask only what your store needs – about %d minutes, and most of it can wait. First, if you like, connect an AI helper that explains and fills in as you go.'), $this->minutes));?></p>
		<div class="cb-sa-hero-actions">
			<a class="btn btn-lg cb-sa-hero-btn cb-sa-start" href="<?php echo hsc($this->firstOpenUrl);?>"><?php echo KText::_('SETUP_WELCOME_START', 'Let’s start');?> <span class="fa fa-arrow-right" aria-hidden="true"></span></a>
			<a class="btn btn-lg cb-sa-hero-btn-outline cb-sa-look-around" href="<?php echo hsc($this->urlDashboard);?>"><?php echo KText::_('SETUP_WELCOME_LOOK', 'Look around first');?></a>
		</div>
		<p class="cb-sa-hero-note"><?php echo KText::_('SETUP_WELCOME_SAVED_NOTE', 'Your answers are saved as you go. Close it any time and continue from the dashboard.');?></p>
	</div>
	<?php $this->renderView('welcome_path'); ?>
</section>

<div class="cb-sa-welcome-cards">
	<section class="card cb-sa-card cb-sa-info-card">
		<div class="card-body">
			<span class="cb-sa-ico" aria-hidden="true"><span class="fa fa-store"></span></span>
			<h2 class="cb-sa-card-title"><?php echo hsc(sprintf(($this->requiredCount === 1) ? KText::_('SETUP_WELCOME_REQUIRED_ONE', '1 step is required') : KText::_('SETUP_WELCOME_REQUIRED', '%d steps are required'), $this->requiredCount));?></h2>
			<p class="cb-sa-card-text cb-sa-required-steps">
				<?php // The required steps of this platform and store by their titles; the ones done already said apart ?>
				<?php echo hsc(implode(' · ', $this->requiredOpenTitles));?>
				<?php if ($this->requiredDoneTitles) { ?>
					<span class="cb-sa-required-done"><?php echo hsc(sprintf(KText::_('SETUP_WELCOME_REQUIRED_DONE', 'Already done: %s.'), implode(', ', $this->requiredDoneTitles)));?></span>
				<?php } ?>
			</p>
		</div>
	</section>
	<section class="card cb-sa-card cb-sa-info-card">
		<div class="card-body">
			<span class="cb-sa-ico" aria-hidden="true"><span class="fa fa-forward"></span></span>
			<h2 class="cb-sa-card-title"><?php echo KText::_('SETUP_WELCOME_WAIT', 'The rest can wait');?></h2>
			<p class="cb-sa-card-text"><?php echo KText::_('SETUP_WELCOME_WAIT_TEXT_LATER', '“Set up later” on every other step. Your store keeps working, and the dashboard reminds you.');?></p>
		</div>
	</section>
	<section class="card cb-sa-card cb-sa-info-card">
		<div class="card-body">
			<span class="cb-sa-ico" aria-hidden="true"><span class="fa fa-magic"></span></span>
			<h2 class="cb-sa-card-title"><?php echo KText::_('SETUP_WELCOME_AI', 'An AI helper, if you want');?></h2>
			<p class="cb-sa-card-text"><?php echo KText::_('SETUP_WELCOME_AI_TEXT_DRAFTS', 'With a key it explains each step, fills in what it finds and drafts your legal texts. Optional.');?></p>
		</div>
	</section>
	<?php if ($this->haveAtHand) { ?>
		<section class="card cb-sa-card cb-sa-info-card cb-sa-have-at-hand">
			<div class="card-body">
				<span class="cb-sa-ico" aria-hidden="true"><span class="fa fa-file-alt"></span></span>
				<h2 class="cb-sa-card-title"><?php echo KText::_('SETUP_WELCOME_HAVE', 'Have at hand');?></h2>
				<p class="cb-sa-card-text"><?php echo hsc(implode(' ', $this->haveAtHand));?></p>
			</div>
		</section>
	<?php } ?>
</div>
