<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Tabelle (registro eventi e contatori giornalieri), migrazioni dalle versioni
 * precedenti (SWP Server Track e Staffetta 0.9) e pulizia periodica.
 */
class Staffetta_Installer
{
  const DB_VERSION        = '3';
  const DB_VERSION_OPTION = 'staffetta_db_version';
  const CRON_HOOK         = 'staffetta_daily_cleanup';

  public static function activate(): void
  {
    self::maybe_upgrade();
    if (! wp_next_scheduled(self::CRON_HOOK)) {
      wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
    }
  }

  public static function deactivate(): void
  {
    wp_clear_scheduled_hook(self::CRON_HOOK);
  }

  /**
   * Eseguito a ogni caricamento: crea o aggiorna la tabella solo se serve.
   * L'opzione con la versione è caricata insieme alle altre (autoload): fino
   * alla 0.5.6 non lo era e costava una query a ogni pagina. La versione 3
   * non cambia le tabelle, serve a riscriverla così.
   */
  public static function maybe_upgrade(): void
  {
    if (get_option(self::DB_VERSION_OPTION) === self::DB_VERSION) {
      return;
    }
    self::create_table();
    Staffetta_Stats::create_tables();
    Staffetta_Importer::prepare(); // prima: se c'è la 0.9, le sue impostazioni sono le più recenti
    self::migrate_settings();
    update_option(self::DB_VERSION_OPTION, self::DB_VERSION, true);
    if (! wp_next_scheduled(self::CRON_HOOK)) {
      wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
    }
  }

  public static function create_table(): void
  {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table   = Staffetta_Events::table();
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  sent_at datetime NULL DEFAULT NULL,
  event_name varchar(64) NOT NULL DEFAULT '',
  event_id varchar(100) NOT NULL DEFAULT '',
  channel varchar(10) NOT NULL DEFAULT 'server',
  source varchar(30) NOT NULL DEFAULT '',
  object_ref varchar(64) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'queued',
  attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
  http_code smallint(5) unsigned NULL DEFAULT NULL,
  events_received int(10) unsigned NULL DEFAULT NULL,
  fbtrace_id varchar(64) NOT NULL DEFAULT '',
  error_message text NULL,
  value decimal(14,2) NULL DEFAULT NULL,
  currency char(3) NOT NULL DEFAULT '',
  utm_source varchar(150) NOT NULL DEFAULT '',
  utm_medium varchar(150) NOT NULL DEFAULT '',
  utm_campaign varchar(150) NOT NULL DEFAULT '',
  utm_content varchar(150) NOT NULL DEFAULT '',
  utm_term varchar(150) NOT NULL DEFAULT '',
  utm_id varchar(100) NOT NULL DEFAULT '',
  has_fbclid tinyint(1) NOT NULL DEFAULT 0,
  referrer varchar(191) NOT NULL DEFAULT '',
  landing varchar(255) NOT NULL DEFAULT '',
  match_keys varchar(191) NOT NULL DEFAULT '',
  page varchar(255) NOT NULL DEFAULT '',
  has_gclid tinyint(1) NOT NULL DEFAULT 0,
  is_test tinyint(1) NOT NULL DEFAULT 0,
  duration_ms int(10) unsigned NULL DEFAULT NULL,
  legacy_id bigint(20) unsigned NULL DEFAULT NULL,
  payload longtext NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY event_lookup (event_id, channel),
  KEY status (status),
  KEY utm_campaign (utm_campaign),
  KEY event_name (event_name, created_at)
) {$charset};";

    dbDelta($sql);
  }

  /**
   * Porta le impostazioni dal vecchio nome del plugin (SWP Server Track).
   */
  public static function migrate_settings(): void
  {
    if (get_option(Staffetta_Settings::OPTION) !== false) {
      return;
    }
    $old = get_option(Staffetta_Settings::OLD_OPTION);
    if (! is_array($old)) {
      return;
    }
    // Versioni della Graph API più vecchie di v24 sono scadute o in scadenza.
    if (empty($old['api_version']) || version_compare(ltrim((string) $old['api_version'], 'v'), '24.0', '<')) {
      $old['api_version'] = Staffetta_Settings::API_VERSION;
    }
    update_option(Staffetta_Settings::OPTION, $old);
  }
}
