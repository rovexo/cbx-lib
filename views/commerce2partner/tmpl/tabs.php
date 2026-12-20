<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The tab row of the storefront's two areas - the partner area and the customer area. Every tab is a
 * link (its own address), the current one carries aria-current="page"; a number waiting on a tab
 * (approvals) shows next to its name.
 *
 * Without JavaScript the row is all there is: one line that scrolls sideways when the tabs are wider
 * than the page, with a fade at the edge that has more. configbox/storefrontarea::initTabsEach makes
 * it fit the space instead:
 *
 * - wide enough for every tab: the row as it is;
 * - not wide enough: the tabs that do not fit go into a "More" menu at the end of the row (the
 *   current tab always stays in the row), and More carries the numbers of the tabs in it;
 * - narrow (phone), or room for fewer than three tabs: one full-width button that names the current
 *   tab and opens the list of every tab, with Log out as its last entry (otherwise it stands at the end
 *   of the Account tab - commerce2customer/signed_in.php).
 *
 * The menu is filled from the row's links (same addresses, same numbers); the button and the menu are
 * [hidden] until the script shows them, so the page without script never has an empty button.
 *
 * Included by ConfigboxStorefrontCommerceHelper::renderAreaTabs().
 *
 * @var string[] $tabs   key => label, in order
 * @var string[] $urls   key => URL (already routed)
 * @var string   $active the current tab's key
 * @var int[]    $counts key => number waiting (left out or 0: none)
 * @var string   $label  what the navigation is called for a screen reader (the area's title)
 * @var string   $id     unique prefix for the menu's id
 */
$signOut = KenedoPlatform::p()->isLoggedIn() ? ConfigboxUserHelper::getSignOutTarget() : null;
?>
<nav class="c2p-tabs c2p-area-tabs" aria-label="<?php echo hsc($label);?>"
	<?php if ($signOut) { ?>data-sign-out-label="<?php echo hsc($signOut['label']);?>" data-sign-out-busy="<?php echo hsc($signOut['busy']);?>" data-sign-out-return="<?php echo hsc($signOut['return']);?>"<?php } ?>
	data-text-more="<?php echo hsc(KText::_('COMMERCE2_AREA_TABS_MORE', 'More'));?>"
	data-text-all="<?php echo hsc(KText::_('COMMERCE2_AREA_TABS_SHOW_ALL', 'show all pages'));?>"
	data-text-waiting="<?php echo hsc(KText::_('COMMERCE2_AREA_TABS_WAITING', '%s waiting'));?>">
	<div class="c2p-tabs-row">
		<?php foreach ($tabs as $key => $tabLabel) { ?>
			<a class="c2p-tab c2p-tab-<?php echo hsc($key);?><?php echo ($key === $active) ? ' is-active' : '';?>" data-tab="<?php echo hsc($key);?>" href="<?php echo $urls[$key];?>"<?php echo ($key === $active) ? ' aria-current="page"' : '';?>>
				<span class="c2p-tab-label"><?php echo hsc($tabLabel);?></span>
				<?php if (!empty($counts[$key])) { ?><span class="c2p-tab-count commerce2-customer-tab-count"><?php echo (int) $counts[$key];?></span><?php } ?>
			</a>
		<?php } ?>
	</div>
	<div class="c2p-tabs-more" hidden>
		<button type="button" class="c2p-tabs-toggle" aria-expanded="false" aria-controls="<?php echo hsc($id);?>-menu">
			<span class="c2p-tabs-toggle-text"><?php echo KText::_('COMMERCE2_AREA_TABS_MORE', 'More');?></span>
			<?php // The number on the current tab (phone: the button names the current tab). ?>
			<span class="c2p-tabs-toggle-own" hidden></span>
			<?php // The numbers on the tabs in the menu, added up; the hint says it to a screen reader. ?>
			<span class="c2p-tabs-toggle-others" aria-hidden="true" hidden></span>
			<span class="c2p-sr-only c2p-tabs-toggle-hint"></span>
			<span class="c2p-tabs-chevron" aria-hidden="true"></span>
		</button>
		<ul class="c2p-tabs-menu" id="<?php echo hsc($id);?>-menu" hidden></ul>
	</div>
</nav>
