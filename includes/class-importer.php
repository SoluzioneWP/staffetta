<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Importa i dati di Staffetta 0.9 (la versione con PageView e Lead dei form
 * Elementor): impostazioni, log degli invii e contatori per pagina e UTM.
 *
 * Le tabelle e le opzioni della 0.9 (prefisso staf_) non vengono toccate né
 * cancellate: restano come copia finché qualcuno non decide di toglierle.
 * Il log si importa a blocchi, ripartendo dall'ultimo id importato, quindi si
 * può interrompere e ripetere senza creare doppioni.
 */
class Staffetta_Importer
{
  const STATE_OPTION = 'staffetta_import_09';
  const BATCH        = 2000;

  public static function hooks(): void
  {
    add_action('admin_init', [self::class, 'continue_import']);
    add_action(Staffetta_Installer::CRON_HOOK, [self::class, 'continue_import'], 5);
  }

  public static function legacy_present(): bool
  {
    return get_option('staf_db') !== false;
  }

  private static function table(string $name): string
  {
    global $wpdb;
    return $wpdb->prefix . 'staf_' . $name;
  }

  private static function table_exists(string $table): bool
  {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
  }

  public static function state(): array
  {
    $state = get_option(self::STATE_OPTION);
    return is_array($state) ? $state : [];
  }

  /**
   * Alla prima installazione sopra la 0.9: impostazioni e contatori subito
   * (così il tracciamento non si ferma), poi il primo blocco del log.
   */
  public static function prepare(): void
  {
    if (! self::legacy_present() || self::state() || ! self::lock()) {
      return;
    }

    $state = [
      'status'   => 'running',
      'started'  => gmdate('Y-m-d H:i:s'),
      'settings' => self::import_settings(),
      'pages'    => self::import_pages(),
      'utm'      => self::import_utm(),
      'last_id'  => 0,
      'rows'     => 0,
      'total'    => self::legacy_rows(),
    ];
    update_option(self::STATE_OPTION, $state, false);
    self::unlock();

    self::continue_import();
  }

  /**
   * Blocco fra richieste parallele. INSERT IGNORE sulla chiave unica di
   * option_name riesce in una sola richiesta (add_option non basta: aggiorna
   * l'opzione se c'è già).
   */
  private static function lock(): bool
  {
    global $wpdb;
    $wpdb->query($wpdb->prepare(
      "DELETE FROM {$wpdb->options} WHERE option_name = 'staffetta_import_lock' AND option_value < %d",
      time() - 5 * MINUTE_IN_SECONDS // blocco rimasto da una richiesta interrotta
    ));
    return (int) $wpdb->query($wpdb->prepare(
      "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('staffetta_import_lock', %s, 'off')",
      (string) time()
    )) === 1;
  }

  private static function unlock(): void
  {
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name = 'staffetta_import_lock'");
  }

  private static function legacy_rows(): int
  {
    global $wpdb;
    $t = self::table('log');
    return self::table_exists($t) ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t}") : 0; // phpcs:ignore
  }

  /**
   * La 0.9 era in produzione: Pixel e server restano accesi, non in dry-run.
   */
  private static function import_settings(): bool
  {
    if (get_option(Staffetta_Settings::OPTION) !== false) {
      return false;
    }
    $pixel = preg_replace('/\D/', '', (string) get_option('staf_pixel_id', ''));
    $token = (string) get_option('staf_token', '');

    $settings                   = Staffetta_Plugin::instance()->settings->defaults();
    $settings['pixel_id']       = $pixel;
    $settings['access_token']   = $token;
    $settings['dry_run']        = 0;
    $settings['pixel_browser']  = $pixel !== '' ? 1 : 0;
    $settings['pixel_advanced'] = 0; // la 0.9 non lo usava
    $settings['test_event_code'] = get_option('staf_test_on') ? (string) get_option('staf_test_code', '') : '';
    $settings['api_version']    = 'v27.0';

    update_option(Staffetta_Settings::OPTION, $settings);
    Staffetta_Plugin::instance()->settings->flush();
    return true;
  }

  private static function import_pages(): int
  {
    global $wpdb;
    $old = self::table('pagine');
    if (! self::table_exists($old)) {
      return 0;
    }
    // INSERT IGNORE: se il contatore esiste già (stesso giorno, evento, pagina) vince quello nuovo.
    return (int) $wpdb->query( // phpcs:ignore
      'INSERT IGNORE INTO ' . Staffetta_Stats::pages_table() . " (day, event_name, page, ok, errors, last_at)
       SELECT giorno, evento, pagina, riusciti, errori, ultimo FROM {$old}"
    );
  }

  private static function import_utm(): int
  {
    global $wpdb;
    $old = self::table('utm');
    if (! self::table_exists($old)) {
      return 0;
    }
    return (int) $wpdb->query( // phpcs:ignore
      'INSERT IGNORE INTO ' . Staffetta_Stats::utm_table() . " (day, event_name, utm_source, utm_medium, utm_campaign, utm_content, utm_term, ok, errors)
       SELECT giorno, evento, fonte, mezzo, campagna, contenuto, termine, riusciti, errori FROM {$old}"
    );
  }

  /**
   * Importa il prossimo blocco del log, finché non è finito.
   */
  public static function continue_import(): void
  {
    $state = self::state();
    if (($state['status'] ?? '') !== 'running') {
      return;
    }
    if (! self::lock()) {
      return;
    }
    $state = self::state(); // riletto dopo aver preso il blocco

    global $wpdb;
    $old  = self::table('log');
    $rows = self::table_exists($old)
      ? $wpdb->get_results($wpdb->prepare("SELECT * FROM {$old} WHERE id > %d ORDER BY id ASC LIMIT %d", (int) $state['last_id'], self::BATCH)) // phpcs:ignore
      : [];

    foreach ($rows ?: [] as $r) {
      Staffetta_Events::insert(self::map_row($r));
      $state['last_id'] = (int) $r->id;
      $state['rows']++;
    }

    if (count($rows ?: []) < self::BATCH) {
      $state['status']   = 'done';
      $state['finished'] = gmdate('Y-m-d H:i:s');
    }
    update_option(self::STATE_OPTION, $state, false);
    self::unlock();
  }

  /**
   * Una riga del log della 0.9 nel formato del registro eventi.
   */
  public static function map_row(object $r): array
  {
    $ok    = (int) $r->ok === 1;
    $esito = (string) $r->esito;
    $trace = '';
    if (preg_match('/\s*\[([A-Za-z0-9_\-]+)\]\s*$/', $esito, $m)) {
      $trace = $m[1];
      $esito = trim(substr($esito, 0, -strlen($m[0])));
    }

    $names = ['email' => 'em', 'nome' => 'fn', 'fbp' => 'fbp', 'fbc' => 'fbc', 'IP' => 'client_ip_address'];
    $keys  = ['client_user_agent']; // la 0.9 lo mandava sempre, senza segnarlo
    foreach (array_map('trim', explode(',', (string) $r->dati)) as $d) {
      if (isset($names[$d])) {
        $keys[] = $names[$d];
      }
    }

    $sources = ['Lead' => 'elementor', 'PageView' => 'pageview'];
    $created = get_gmt_from_date((string) $r->ora); // la 0.9 salvava l'ora locale

    return [
      'created_at'      => $created,
      'sent_at'         => $ok ? $created : null,
      'event_name'      => (string) $r->evento,
      'event_id'        => (string) $r->event_id,
      'channel'         => 'server',
      'source'          => $sources[$r->evento] ?? 'staffetta09',
      'object_ref'      => __('Importato da Staffetta 0.9', 'staffetta'),
      'status'          => $ok ? 'sent' : 'error',
      'attempts'        => 1,
      'http_code'       => (int) $r->http ?: null,
      'events_received' => $ok ? 1 : null,
      'fbtrace_id'      => $trace,
      'error_message'   => $ok ? null : $esito,
      'page'            => (string) $r->pagina,
      'is_test'         => (int) $r->test,
      'duration_ms'     => (int) $r->ms,
      'match_keys'      => implode(',', $keys),
      'legacy_id'       => (int) $r->id,
    ];
  }
}
