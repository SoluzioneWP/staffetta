<?php

/**
 * Plugin Name: SWP Server Track
 * Plugin URI:  https://wowdinamica.it
 * Description: Invia eventi di conversione server-side alle piattaforme pubblicitarie. Primo modulo: WooCommerce Purchase → Meta Conversions API (CAPI), con hashing PII SHA-256, invio asincrono via Action Scheduler, modalità dry-run e diagnostica.
 * Version:     0.1.0
 * Authors:     Andrea Baldini, Francesco Mosca
 * Author URI:  https://wowdinamica.it
 * License:     GPL-2.0+
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Text Domain: swp-server-track
 */

if (! defined('ABSPATH')) {
  exit;
}

define('SWP_ST_VERSION', '0.1.0');
define('SWP_ST_FILE', __FILE__);
define('SWP_ST_PATH', plugin_dir_path(__FILE__));
define('SWP_ST_URL', plugin_dir_url(__FILE__));

require_once SWP_ST_PATH . 'includes/class-logger.php';
require_once SWP_ST_PATH . 'includes/class-settings.php';
require_once SWP_ST_PATH . 'includes/class-identity.php';
require_once SWP_ST_PATH . 'includes/class-event-builder.php';
require_once SWP_ST_PATH . 'includes/dispatchers/class-meta-capi.php';
require_once SWP_ST_PATH . 'includes/collectors/class-woo-collector.php';
require_once SWP_ST_PATH . 'includes/class-plugin.php';

add_action('plugins_loaded', static function () {
  SWP_ST_Plugin::instance();
});
