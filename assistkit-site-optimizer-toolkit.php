<?php

/**
 *
 * @link              	https://www.wpassist.ca
 * @since             	1.0.0
 * @package           	AssistKit-Site-Optimizer-Toolkit
 *
 * @wordpress-plugin
 * Plugin Name:       	AssistKit – Site Optimizer Toolkit
 * Plugin URI:        	https://www.wpassist.ca/wordpress-plugins/site-optimizer-security-toolkit/
 * Description:       	A lightweight toolkit to improve WordPress performance, security, maintenance, and admin cleanup.
 * Version:           	3.0.13
 * Requires at least:   6.0
 * Requires PHP:        7.4
 * Author:            	WPAssist
 * Author URI:        	https://www.wpassist.ca/?utm_source=plugins-repository&utm_content=plugin-author
 * License:           	GPL-2.0+
 * License URI:       	http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       	assistkit-site-optimizer-toolkit
 * Domain Path:       	/languages
 */

		defined('ABSPATH') || exit;
			define('ASSISTKIT_SOT_PLUGIN_BASENAME', plugin_basename(__FILE__));


		define('ASSISTKIT_SOT_VERSION', '3.0.13');
		define('ASSISTKIT_SOT_PLUGIN_BASE', plugin_basename(__FILE__));


		register_activation_hook( __FILE__, 'assistkit_sot_activate' );
		register_deactivation_hook( __FILE__, 'assistkit_sot_deactivate' );
			
	
		function assistkit_sot_activate()
		{
			require_once plugin_dir_path( __FILE__ ) . 'includes/class-activator.php';
			AssistKit_SOT_Activator::activate();
		}

		function assistkit_sot_deactivate()
		{
			require_once plugin_dir_path( __FILE__ ) . 'includes/class-deactivator.php';
			AssistKit_SOT_Deactivator::deactivate();
		}

		
require_once plugin_dir_path(__FILE__) . 'includes/class-main.php';

$plugin = new AssistKit_SOT();
$plugin->run();		