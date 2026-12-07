<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.blur
 *
 * @copyright   Copyright (C) Brian Teeman
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Teeman\Plugin\System\Blur\Extension\Blur;

return new class () implements ServiceProviderInterface {
    /**
     * Registers the service provider with a DI container.
     */
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            $container->lazy(Blur::class, function (Container $container) {
                $plugin = new Blur((array) PluginHelper::getPlugin('system', 'blur'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            })
        );
    }
};
