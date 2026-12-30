<?php

declare(strict_types=1);

/**
 * The HTML document around an answer.
 *
 * @var Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePage $page
 * @var string $languageTag
 * @var string $baseUrl
 * @var string $body HTML
 */

$text = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES);

?>
<!DOCTYPE html>
<html lang="<?php echo $text($languageTag); ?>">
<head>
<meta charset="utf-8">
<title><?php echo $text($page->title); ?></title>
<?php if ($baseUrl !== '') { ?>
<base href="<?php echo $text(rtrim($baseUrl, '/') . '/'); ?>">
<?php } ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php foreach ($page->metaTags as $name => $content) { ?>
<meta name="<?php echo $text((string) $name); ?>" content="<?php echo $text($content); ?>">
<?php } ?>
<?php foreach ($page->generators as $generator) { ?>
<meta name="generator" content="<?php echo $text($generator); ?>">
<?php } ?>
<?php if ($page->canonicalUrl !== '') { ?>
<link rel="canonical" href="<?php echo $text($page->canonicalUrl); ?>">
<?php } ?>
<?php foreach ($page->headLinks as $link) { ?>
<link rel="<?php echo $text($link['relation']); ?>" href="<?php echo $text($link['url']); ?>"<?php if ($link['type'] !== '') { ?> type="<?php echo $text($link['type']); ?>"<?php } ?>>
<?php } ?>
<?php foreach ($page->stylesheets as $url => $media) { ?>
<link rel="stylesheet" href="<?php echo $text((string) $url); ?>" media="<?php echo $text($media); ?>">
<?php } ?>
<?php foreach ($page->styles as $css) { ?>
<style><?php echo $css; ?></style>
<?php } ?>
<?php foreach ($page->scripts as $url => $script) { ?>
<script type="<?php echo $text($script['type']); ?>" src="<?php echo $text((string) $url); ?>"<?php echo $script['defer'] ? ' defer' : ''; ?><?php echo $script['async'] ? ' async' : ''; ?>></script>
<?php } ?>
<?php foreach ($page->headCode as $code) { ?>
<script><?php echo $code; ?></script>
<?php } ?>
</head>
<body>
<?php echo $body; ?>

<?php foreach ($page->bodyCode as $code) { ?>
<script><?php echo $code; ?></script>
<?php } ?>
</body>
</html>
