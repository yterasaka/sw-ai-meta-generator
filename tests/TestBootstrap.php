<?php declare(strict_types=1);

use Shopware\Core\TestBootstrapper;

/*
 * Bootstraps the Shopware test kernel with this plugin installed and activated.
 * Must be run with the Shopware installation's vendor/bin/phpunit
 * (the plugin has no vendor directory of its own).
 */
$loader = (new TestBootstrapper())
    ->addCallingPlugin()
    ->setForceInstallPlugins(true)
    ->bootstrap()
    ->getClassLoader();

$loader->addPsr4('YukiTAiMetaGenerator\\Tests\\', __DIR__);
