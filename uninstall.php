<?php

/**
 * Rimozione del plugin: cancella impostazioni, registro eventi, contatori e job
 * in coda. Le tabelle e le opzioni di Staffetta 0.9 (prefisso staf_) restano.
 */
if (! defined('WP_UNINSTALL_PLUGIN')) {
  exit;
}

global $wpdb;

delete_option('staffetta_settings');
delete_option('staffetta_db_version');
delete_option('staffetta_import_09');
delete_option('staffetta_import_09_seen');
delete_option('staffetta_import_lock');
delete_option('swp_st_settings');
delete_option('swp_st_log');
delete_metadata('user', 0, '_staffetta_px', '', true);
wp_clear_scheduled_hook('staffetta_daily_cleanup');

if (function_exists('as_unschedule_all_actions')) {
  as_unschedule_all_actions('staffetta_send');
}

foreach (['staffetta_events', 'staffetta_pages', 'staffetta_utm'] as $table) {
  $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . $table); // phpcs:ignore
}
