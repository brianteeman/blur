<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.blur
 *
 * @copyright   Copyright (C) Brian Teeman
 * @license     GNU General Public License version 2 or later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Extension\Service\Provider\Plugin;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class implements ServiceProviderInterface {
    /**
     * Registers the plugin service provider.
     */
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new Plugin());
    }
};
