<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminhelp */

$currentSystemDir = (strpos($this->articlePath, '/') !== false) ? substr($this->articlePath, 0, strpos($this->articlePath, '/')) : '';

// Font Awesome (always loaded in the admin) glyphs for the home cards, one per system folder
$systemIcons = array(
	'getting-started' => 'fa-compass',
	'products' => 'fa-cubes',
	'rules' => 'fa-code-branch',
	'pricing' => 'fa-calculator',
	'commerce' => 'fa-shopping-cart',
	'orders' => 'fa-clipboard-list',
	'settings' => 'fa-cog',
	'magento2' => 'fa-plug',
);
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-help-area">

		<header class="cb-help-header">
			<div class="cb-help-brand">
				<?php /* The CBX menu is hidden on this screen, so the way back has to live here */ ?>
				<a class="cb-help-back ajax-target-link" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=admindashboard');?>"><?php echo KText::_('Back to CBX');?></a>
				<a class="cb-help-wordmark ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl();?>">
					CBX <span class="cb-help-wordmark-sub"><?php echo KText::_('Admin Guide');?></span>
				</a>
			</div>
			<div class="cb-help-search">
				<i class="fa fa-search cb-help-search-icon" aria-hidden="true"></i>
				<input type="search" class="cb-help-search-input" autocomplete="off"
					placeholder="<?php echo hsc(KText::_('Search the guide'));?>" aria-label="<?php echo hsc(KText::_('Search the guide'));?>">
				<span class="cb-help-search-key" aria-hidden="true">/</span>
				<div class="cb-help-search-results" data-text-empty="<?php echo hsc(KText::_('HELP_SEARCH_NO_MATCHES', 'No matching articles'));?>" hidden></div>
			</div>
		</header>

		<div class="cb-help-columns">

			<nav class="cb-help-toc" aria-label="<?php echo hsc(KText::_('Guide contents'));?>">

				<?php foreach ($this->guideIndex['systems'] as $system) { ?>

					<?php $isCurrentSystem = ($system['dir'] == $currentSystemDir); ?>

					<div class="cb-help-toc-system <?php echo ($isCurrentSystem) ? 'is-open' : '';?>">

						<button type="button" class="cb-help-toc-system-toggle" aria-expanded="<?php echo ($isCurrentSystem) ? 'true' : 'false';?>">
							<?php echo hsc($system['label']);?>
						</button>

						<ul class="cb-help-toc-articles">
							<?php if ($system['readme']) { ?>
								<li>
									<a class="cb-help-toc-link ajax-target-link <?php echo ($this->articlePath == $system['readme']['path']) ? 'is-current' : '';?>"
									   href="<?php echo ConfigboxHelpHelper::getHelpUrl($system['readme']['path']);?>"><?php echo KText::_('Overview');?></a>
								</li>
							<?php } ?>
							<?php foreach ($system['articles'] as $tocArticle) { ?>
								<li>
									<a class="cb-help-toc-link ajax-target-link <?php echo ($this->articlePath == $tocArticle['path']) ? 'is-current' : '';?>"
									   href="<?php echo ConfigboxHelpHelper::getHelpUrl($tocArticle['path']);?>" title="<?php echo hsc($tocArticle['description']);?>"><?php echo hsc($tocArticle['label']);?></a>
								</li>
							<?php } ?>
						</ul>

					</div>

				<?php } ?>

			</nav>

			<?php if ($this->isHome) { ?>

				<div class="cb-help-home">

					<div class="cb-help-hero">
						<h1 class="cb-help-hero-title"><?php echo KText::_('How to run your store');?></h1>
						<p class="cb-help-hero-sub"><?php echo hsc($this->guideIndex['readme']['description']);?></p>
					</div>

					<div class="cb-help-cards">
						<?php foreach ($this->guideIndex['systems'] as $system) { ?>
							<?php if (!$system['readme']) continue; ?>
							<a class="cb-help-card ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl($system['readme']['path']);?>">
								<span class="cb-help-card-icon"><i class="fa <?php echo (isset($systemIcons[$system['dir']])) ? $systemIcons[$system['dir']] : 'fa-book-open';?>" aria-hidden="true"></i></span>
								<span class="cb-help-card-body">
									<span class="cb-help-card-title"><?php echo hsc($system['label']);?></span>
									<span class="cb-help-card-desc"><?php echo hsc($system['readme']['description']);?></span>
									<span class="cb-help-card-count"><?php echo count($system['articles']);?> <?php echo KText::_('articles');?></span>
								</span>
							</a>
						<?php } ?>
					</div>

					<?php foreach ($this->guideIndex['systems'] as $system) { ?>
						<?php if ($system['dir'] == 'getting-started' && $system['readme']) { ?>
							<p class="cb-help-home-foot">
								<?php echo KText::_('New to CBX?');?>
								<a class="ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl($system['readme']['path']);?>"><?php echo KText::_('Start with Getting started');?></a>
							</p>
						<?php } ?>
					<?php } ?>

				</div>

			<?php } else { ?>

				<div class="cb-help-page">

					<?php if ($this->systemLabel) { ?>
						<div class="cb-help-breadcrumb">
							<a class="ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl();?>"><?php echo KText::_('Admin Guide');?></a>
							<span class="cb-help-breadcrumb-sep" aria-hidden="true">›</span>
							<span><?php echo hsc($this->systemLabel);?></span>
						</div>
					<?php } ?>

					<nav class="cb-help-onpage" aria-label="<?php echo hsc(KText::_('On this page'));?>" hidden>
						<span class="cb-help-onpage-title"><?php echo KText::_('On this page');?></span>
						<ul class="cb-help-onpage-list"></ul>
					</nav>

					<article class="cb-help-article" data-article="<?php echo hsc($this->articlePath);?>">
						<?php echo $this->article['html'];?>
					</article>

					<?php if ($this->prevArticle || $this->nextArticle) { ?>
						<nav class="cb-help-pager">
							<?php if ($this->prevArticle) { ?>
								<a class="cb-help-pager-link cb-help-pager-prev ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl($this->prevArticle['path']);?>">
									<span class="cb-help-pager-kicker"><?php echo KText::_('Previous');?></span>
									<span class="cb-help-pager-title"><?php echo hsc($this->prevArticle['title']);?></span>
								</a>
							<?php } else { ?>
								<span></span>
							<?php } ?>
							<?php if ($this->nextArticle) { ?>
								<a class="cb-help-pager-link cb-help-pager-next ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl($this->nextArticle['path']);?>">
									<span class="cb-help-pager-kicker"><?php echo KText::_('Next');?></span>
									<span class="cb-help-pager-title"><?php echo hsc($this->nextArticle['title']);?></span>
								</a>
							<?php } ?>
						</nav>
					<?php } ?>

				</div>

			<?php } ?>

		</div>

	</div>

</div>
