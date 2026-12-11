<?php

/**
 * Plugin Name: Staffetta
 * Plugin URI:  https://wowdinamica.it
 * Description: Invia a Meta gli eventi di conversione dal server (Conversions API) e dal browser (Pixel) con lo stesso event_id per la deduplica. Supporta WooCommerce, Tutor LMS, i form di Elementor e i PageView dal server, rispetta il consenso (WP Consent API) e mostra in una dashboard da dove arrivano gli eventi, l'esito di Meta e la campagna d'origine. Manda anche a Google Analytics 4 gli eventi ecommerce raccomandati (dal browser con gtag, purchase e refund dal server con il Measurement Protocol).
 * Version:     0.5.7
 * Author:      Andrea Baldini, Francesco Mosca
 * Author URI:  https://wowdinamica.it
 * License:     GPL-2.0+
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Text Domain: staffetta
 */

if (! defined('ABSPATH')) {
  exit;
}

define('STAFFETTA_VERSION', '0.5.7');
define('STAFFETTA_FILE', __FILE__);
define('STAFFETTA_PATH', plugin_dir_path(__FILE__));
define('STAFFETTA_URL', plugin_dir_url(__FILE__));

require_once STAFFETTA_PATH . 'includes/class-settings.php';
require_once STAFFETTA_PATH . 'includes/class-installer.php';
require_once STAFFETTA_PATH . 'includes/class-events.php';
require_once STAFFETTA_PATH . 'includes/class-stats.php';
require_once STAFFETTA_PATH . 'includes/class-importer.php';
require_once STAFFETTA_PATH . 'includes/class-consent.php';
require_once STAFFETTA_PATH . 'includes/class-identity.php';
require_once STAFFETTA_PATH . 'includes/class-event-builder.php';
require_once STAFFETTA_PATH . 'includes/class-dispatcher.php';
require_once STAFFETTA_PATH . 'includes/class-pixel.php';
require_once STAFFETTA_PATH . 'includes/class-ga4.php';
require_once STAFFETTA_PATH . 'includes/class-browser-log.php';
require_once STAFFETTA_PATH . 'includes/collectors/class-woo-collector.php';
require_once STAFFETTA_PATH . 'includes/collectors/class-tutor-collector.php';
require_once STAFFETTA_PATH . 'includes/collectors/class-elementor-collector.php';
require_once STAFFETTA_PATH . 'includes/collectors/class-pageview-collector.php';
require_once STAFFETTA_PATH . 'includes/class-plugin.php';

if (is_admin()) {
  require_once STAFFETTA_PATH . 'admin/class-admin.php';
}

register_activation_hook(__FILE__, ['Staffetta_Installer', 'activate']);
register_deactivation_hook(__FILE__, ['Staffetta_Installer', 'deactivate']);

add_action('plugins_loaded', static function () {
  Staffetta_Installer::maybe_upgrade();
  Staffetta_Plugin::instance();
});
