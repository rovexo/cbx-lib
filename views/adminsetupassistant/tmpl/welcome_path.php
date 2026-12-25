<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The phases as a winding path from the first to the last (the first-time welcome). Drawn from $this->welcomePhases: each
 * phase's `svg` (inner SVG markup on a 20 x 20 grid - a store's own phase without one gets a dot), its title under it.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$phases = array_values($this->welcomePhases ? $this->welcomePhases : $this->phases);
$count = count($phases);
if ($count === 0) {
	return;
}
// Up and down along the width, as on the board
$heights = array(200, 110, 170, 80, 150, 60);
$points = array();
foreach ($phases as $i => $phase) {
	$x = ($count === 1) ? 280 : (int) round(40 + $i * 480 / ($count - 1));
	$points[] = array($x, $heights[$i % count($heights)]);
}
$path = 'M'.$points[0][0].' '.$points[0][1];
for ($i = 1; $i < $count; $i++) {
	$controlX = (int) round(($points[$i - 1][0] + $points[$i][0]) / 2);
	$controlY = (int) round(($points[$i - 1][1] + $points[$i][1]) / 2) - 20;
	$path .= ' S'.$controlX.' '.$controlY.' '.$points[$i][0].' '.$points[$i][1];
}
$titles = array();
foreach ($phases as $phase) {
	$titles[] = $phase['title'];
}
?>
<div class="cb-sa-hero-path">
	<svg class="cb-sa-hero-path-svg" role="img" aria-label="<?php echo hsc(sprintf(KText::_('SETUP_PHASES_PATH_LABEL', 'The phases of the setup: %s'), implode(', ', $titles)));?>" viewBox="-40 0 640 280" focusable="false">
		<path class="cb-sa-path-line" d="<?php echo hsc($path);?>"/>
		<?php foreach ($phases as $i => $phase) { list($x, $y) = $points[$i]; ?>
			<g class="cb-sa-path-node<?php echo ($i === 0) ? ' cb-sa-path-node--first' : '';?>">
				<circle cx="<?php echo $x;?>" cy="<?php echo $y;?>" r="28"/>
				<g class="cb-sa-path-icon" transform="translate(<?php echo $x - 13;?> <?php echo $y - 13;?>) scale(1.3)">
					<?php echo !empty($phase['svg']) ? $phase['svg'] : '<circle cx="10" cy="10" r="3"/>';?>
				</g>
				<?php
				// A peak (higher than its neighbours) carries its title above, the others below - long titles stay clear
				$above = ($i > 0 && $points[$i - 1][1] > $y) && ($i === $count - 1 || $points[$i + 1][1] > $y);
				?>
				<text class="cb-sa-path-label" font-size="21" x="<?php echo $x;?>" y="<?php echo $above ? $y - 40 : $y + 55;?>" text-anchor="middle"><?php echo hsc($phase['title']);?></text>
			</g>
		<?php } ?>
	</svg>
</div>
