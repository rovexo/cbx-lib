<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdmin */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="configbox-heading clearfix">
		<div class="configbox-logo"></div>
		<div class="right-part"></div>
		<div class="messages-wrapper"></div>
	</div>

	<div class="row">

		<?php if (!$this->menuInHostMenu) { ?>
		<div class="cb-admin-menu-col col-sm-6 col-md-4 col-lg-3">
			<?php if ($this->menuInHostSidebar && $this->hostSidebarPlatform == 'wordpress') { ?>
				<?php // Phones: the menu is folded behind this row, so that the page's content comes first (configbox/disclosure
				      // opens and closes it; the script below closes it to begin with; wider screens do not show the row) ?>
				<button type="button" class="cb-disclosure cb-admin-menu-toggle" aria-expanded="false" aria-controls="cb-admin-menu"><?php echo KText::_('ADMIN_MENU_PHONE_TOGGLE', 'CBX menu');?></button>
			<?php } ?>
			<div class="configbox-mainmenu" id="cb-admin-menu">
				<?php KenedoView::getView('ConfigboxViewAdminmainmenu')->display();?>
			</div>
			<?php if ($this->menuInHostSidebar && $this->hostSidebarPlatform == 'wordpress') { ?>
				<script>
					// Moves the CBX menu into wp-admin's menu, under the CBX entry (the adapter plugin marks
					// that entry current on every CBX screen). wp-admin folds its menu to a 36px icon strip -
					// when the user collapses it (body.folded), and by itself up to 960px wide (auto-fold;
					// below 783px it becomes an overlay). No menu fits there, so in those states the menu
					// goes back into its column, and comes out again when the sidebar is wide again.
					// On a phone (wp-admin's own limit, 782px) the column is a row above the page: the menu is closed
					// there until somebody opens it, and closes again once a screen was chosen in it.
					// Runs inline, before the content is painted: #adminmenu comes earlier in the page.
					// Styles: css/hosts/wordpress-admin-sidebar.css.
					(() => {
						const column = document.currentScript.closest('.cb-admin-menu-col');
						const view = document.currentScript.closest('.view-admin');
						const menu = column ? column.querySelector('.configbox-mainmenu') : null;
						const entry = document.getElementById('toplevel_page_admindashboard');
						if (!view || !menu || !entry) {
							return;
						}
						const narrow = window.matchMedia('(max-width: 960px)');
						const phone = window.matchMedia('(max-width: 782px)');
						const toggle = column.querySelector('.cb-admin-menu-toggle');
						const fold = (closed) => {
							menu.hidden = closed;
							toggle.setAttribute('aria-expanded', closed ? 'false' : 'true');
						};
						let placedInSidebar = null;
						const place = () => {
							const body = document.body.classList;
							const inSidebar = !body.contains('folded') && !(narrow.matches && body.contains('auto-fold'));
							if (inSidebar === placedInSidebar) {
								return;
							}
							placedInSidebar = inSidebar;
							view.classList.toggle('cb-menu-in-host-sidebar', inSidebar);
							entry.classList.toggle('cb-host-sidebar-item', inSidebar);
							menu.classList.toggle('cb-host-sidebar-menu', inSidebar);
							body.toggle('cb-has-host-sidebar-menu', inSidebar);
							(inSidebar ? entry : column).appendChild(menu);
						};
						place();
						fold(phone.matches);
						narrow.addEventListener('change', place);
						phone.addEventListener('change', () => fold(phone.matches));
						menu.addEventListener('click', (event) => {
							if (phone.matches && event.target.closest('a.ajax-target-link')) {
								fold(true);
							}
						});
						new MutationObserver(place).observe(document.body, { attributes: true, attributeFilter: ['class'] });
					})();
				</script>
			<?php } elseif ($this->menuInHostSidebar) { ?>
				<script>
					// Moves the CBX menu into Joomla's admin sidebar, under the active CBX entry of
					// Components. Nothing happens when there is no such entry (another admin template, a
					// custom admin menu): the menu then stays in this column.
					// The column goes right away, so the page does not draw it first; the move itself
					// waits for DOMContentLoaded - after Joomla's deferred admin-menu.js has set up
					// MetisMenu, which would otherwise take the menu's nested lists for its own submenus
					// (collapsing them and hijacking their first links).
					// Styles: css/hosts/joomla-admin-atum-sidebar.css.
					(() => {
						const view = document.currentScript.closest('.view-admin');
						const menu = document.currentScript.closest('.cb-admin-menu-col').querySelector('.configbox-mainmenu');
						const link = document.querySelector('#sidebarmenu .item-level-2 > a[href*="option=com_configbox"]');
						if (!view || !menu || !link) {
							return;
						}
						view.classList.add('cb-menu-in-host-sidebar');
						document.addEventListener('DOMContentLoaded', () => {
							link.parentElement.classList.add('cb-host-sidebar-item');
							menu.classList.add('cb-host-sidebar-menu');
							link.parentElement.appendChild(menu);
							link.closest('#wrapper, body').classList.add('cb-has-host-sidebar-menu');
						});
					})();
				</script>
			<?php } ?>
		</div>
		<?php } ?>

		<div class="cb-admin-content-col <?php echo ($this->menuInHostMenu) ? 'col-12' : 'col-sm-6 col-md-8 col-lg-9';?>">
			<div class="configbox-content configbox-ajax-target">
				<?php echo $this->contentHtml;?>
			</div>
		</div>

	</div>

	<div class="configbox-modals">

	</div>

	<?php // The authoring assistant, outside the AJAX target on purpose: the assistant navigates the
	      // admin while it works, and a panel inside the swapped area would destroy its own
	      // conversation - and the request producing it - on the first step it took. Renders nothing
	      // at all when the assistant is switched off or has no key.
	      if (ConfigboxAdminAssistantHelper::isConfigured()) {
		      KenedoView::getView('ConfigboxViewAdminassistant')->display();
	      } ?>

	<div class="cb-help-drawer <?php echo ($this->helpPanelHtml === '') ? 'cb-help-drawer-off' : '';?>" data-help-screen="<?php echo hsc($this->helpScreenName);?>">

		<button type="button" class="cb-help-drawer-toggle" aria-expanded="false" title="<?php echo hsc(KText::_('Help for this screen'));?>">
			<span class="cb-help-drawer-toggle-icon" aria-hidden="true">?</span>
			<span class="cb-help-drawer-toggle-label"><?php echo KText::_('Help');?></span>
		</button>

		<aside class="cb-help-drawer-body">
			<div class="cb-help-drawer-header">
				<span class="cb-help-drawer-title"><?php echo KText::_('Help');?></span>
				<button type="button" class="cb-help-drawer-close" title="<?php echo hsc(KText::_('Close'));?>" aria-label="<?php echo hsc(KText::_('Close'));?>"><i class="fa fa-times" aria-hidden="true"></i></button>
			</div>
			<div class="cb-help-drawer-content">
				<?php echo $this->helpPanelHtml;?>
			</div>
		</aside>

	</div>

</div>