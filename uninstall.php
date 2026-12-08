<?php

/**
 * Rimozione del plugin: cancella impostazioni, registro eventi e job in coda.
 */
if (! defined('WP_UNINSTALL_PLUGIN')) {
  exit;
}

global $wpdb;

delete_option('staffetta_settings');
delete_option('staffetta_db_version');
delete_option('swp_st_settings');
delete_option('swp_st_log');
wp_clear_scheduled_hook('staffetta_daily_cleanup');

if (function_exists('as_unschedule_all_actions')) {
  as_unschedule_all_actions('staffetta_send');
}

$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'staffetta_events'); // phpcs:ignore
