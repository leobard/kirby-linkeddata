<?php
/**
 * PHPUnit bootstrap of kirby-linkeddata.
 *
 * Loads Kirby and PHPUnit from this plugin's own vendor folder (composer install,
 * standalone checkout). Inside a Kirby site without a plugin vendor folder, Kirby is
 * taken from the host site (site/plugins/kirby-linkeddata → ../../../kirby).
 */
$pluginVendor = __DIR__ . '/../vendor/autoload.php';
if (is_file($pluginVendor)) {
	require $pluginVendor;
}
if (!class_exists(\Kirby\Cms\App::class)) {
	require __DIR__ . '/../../../../kirby/bootstrap.php';
}

// the plugin classes (index.php needs a running Kirby instance for Kirby::plugin())
require_once __DIR__ . '/../src/PageMoreLinkedData.php';
require_once __DIR__ . '/../src/LinkedDataForPage.php';
