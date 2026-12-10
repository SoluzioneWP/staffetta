<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Registro degli eventi: scrittura, letture per la dashboard, pulizia.
 * Le date sono salvate in UTC.
 */
class Staffetta_Events
{
  const STATUSES = [
    'queued'     => 'In coda',
    'retrying'   => 'Nuovo tentativo',
    'sent'       => 'Ricevuto da Meta',
    'error'      => 'Errore',
    'dry_run'    => 'Dry-run',
    'no_consent' => 'Senza consenso',
    'browser'     => 'Partito dal browser',
    'unconfirmed' => 'Non confermato dal browser',
  ];

  /** Dove parte un evento: una riga del registro per ogni destinazione. */
  const CHANNELS = [
    'server'  => ['Meta', 'server', 'Conversions API'],
    'browser' => ['Meta', 'browser', 'Pixel'],
    'ga4'     => ['GA4', 'server', 'Measurement Protocol'],
    'ga4_web' => ['GA4', 'browser', 'gtag'],
  ];

  /** Nomi GA4 e Meta della stessa azione, per legare acquisti e rimborsi. */
  const KINDS = [
    'Purchase' => 'purchase',
    'purchase' => 'purchase',
    'refund'   => 'refund',
  ];

  const SOURCES = [
    'woocommerce' => 'WooCommerce',
    'tutor'       => 'Tutor LMS',
    'elementor'   => 'Form Elementor',
    'pageview'    => 'Visite',
    'test'        => 'Test',
  ];

  /** Righe delle visite da tenere (PageView server e Pixel, page_view GA4): i contatori restano a parte. */
  const PAGEVIEW_ROWS = 60000;

  const MATCH_KEYS = [
    'em'                => 'Email',
    'ph'                => 'Telefono',
    'fn'                => 'Nome',
    'ln'                => 'Cognome',
    'ct'                => 'Città',
    'st'                => 'Provincia/Stato',
    'zp'                => 'CAP',
    'country'           => 'Paese',
    'external_id'       => 'ID cliente',
    'client_ip_address' => 'IP',
    'client_user_agent' => 'Browser',
    'fbp'               => 'Cookie _fbp',
    'fbc'               => 'Click ID (_fbc)',
  ];

  public static function table(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'staffetta_events';
  }

  public static function insert(array $row): int
  {
    global $wpdb;
    $row = array_merge([
      'created_at' => gmdate('Y-m-d H:i:s'),
      'status'     => 'queued',
      'channel'    => 'server',
    ], $row);

    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $k) {
      if (isset($row[$k])) {
        $row[$k] = mb_substr((string) $row[$k], 0, 150);
      }
    }
    if (isset($row['referrer'])) {
      $row['referrer'] = mb_substr((string) $row['referrer'], 0, 191);
    }
    if (isset($row['landing'])) {
      $row['landing'] = mb_substr((string) $row['landing'], 0, 255);
    }

    $ok = $wpdb->insert(self::table(), $row);
    return $ok ? (int) $wpdb->insert_id : 0;
  }

  public static function update(int $id, array $data): void
  {
    global $wpdb;
    $wpdb->update(self::table(), $data, ['id' => $id]);
  }

  public static function get(int $id): ?object
  {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', $id));
    return $row ?: null;
  }

  /**
   * Un evento con questo event_id e canale è già stato registrato?
   * Gli eventi bloccati dal consenso non contano: possono ripartire.
   */
  public static function exists(string $event_id, string $channel): bool
  {
    global $wpdb;
    $found = $wpdb->get_var($wpdb->prepare(
      'SELECT id FROM ' . self::table() . " WHERE event_id = %s AND channel = %s AND status <> 'no_consent' LIMIT 1",
      $event_id,
      $channel
    ));
    return (bool) $found;
  }

  // --- Letture per l'admin ---

  private static function where(array $f): array
  {
    global $wpdb;
    $sql  = ['1=1'];
    $args = [];

    if (! empty($f['days'])) {
      $sql[]  = 'created_at >= %s';
      $args[] = gmdate('Y-m-d H:i:s', time() - ((int) $f['days']) * DAY_IN_SECONDS);
    }
    foreach (['event_name', 'status', 'source', 'channel'] as $col) {
      if (! empty($f[$col])) {
        $sql[]  = "{$col} = %s";
        $args[] = (string) $f[$col];
      }
    }
    if (isset($f['campaign']) && $f['campaign'] !== '') {
      if ($f['campaign'] === '__none') {
        $sql[] = "utm_campaign = ''";
      } else {
        $sql[]  = 'utm_campaign = %s';
        $args[] = (string) $f['campaign'];
      }
    }
    if (! empty($f['search'])) {
      $like   = '%' . $wpdb->esc_like((string) $f['search']) . '%';
      $sql[]  = '(event_id LIKE %s OR object_ref LIKE %s OR utm_campaign LIKE %s OR fbtrace_id LIKE %s)';
      array_push($args, $like, $like, $like, $like);
    }

    return [implode(' AND ', $sql), $args];
  }

  private static function prepare(string $sql, array $args): string
  {
    global $wpdb;
    return $args ? $wpdb->prepare($sql, $args) : $sql;
  }

  public static function query(array $filters, int $page = 1, int $per_page = 30): array
  {
    global $wpdb;
    [$where, $args] = self::where($filters);
    $table          = self::table();
    $offset         = max(0, ($page - 1) * $per_page);

    $total = (int) $wpdb->get_var(self::prepare("SELECT COUNT(*) FROM {$table} WHERE {$where}", $args));
    $rows  = $wpdb->get_results(self::prepare(
      "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT " . (int) $per_page . ' OFFSET ' . (int) $offset,
      $args
    ));

    return ['rows' => $rows ?: [], 'total' => $total];
  }

  /**
   * Tutte le righe della stessa azione delle righe date, raggruppate.
   *
   * Stessa azione = stesso event_id (server e browser di Meta; GA4 dal
   * browser usa lo stesso event_id quando parte insieme al Pixel), oppure,
   * per acquisti e rimborsi, stesso ordine (GA4 ha un event_id suo).
   *
   * @return array{0: array<int,string>, 1: array<string,object[]>} chiave del gruppo per id di riga, righe per gruppo
   */
  public static function groups(array $rows): array
  {
    global $wpdb;
    $table = self::table();
    $ids   = array_values(array_unique(array_filter(array_map(static fn($r) => (string) $r->event_id, $rows))));
    $refs  = array_values(array_unique(array_filter(array_map(static fn($r) => isset(self::KINDS[$r->event_name]) ? (string) $r->object_ref : '', $rows))));

    $all = [];
    if ($ids) {
      $all = array_merge($all, (array) $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE event_id IN (" . implode(',', array_fill(0, count($ids), '%s')) . ') ORDER BY id ASC',
        $ids
      )));
    }
    if ($refs) {
      $all = array_merge($all, (array) $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE object_ref IN (" . implode(',', array_fill(0, count($refs), '%s')) . ") AND event_name IN ('Purchase','purchase','refund') ORDER BY id ASC",
        $refs
      )));
    }

    $key = static fn($r) => isset(self::KINDS[$r->event_name]) && $r->object_ref !== ''
      ? self::KINDS[$r->event_name] . '|' . $r->object_ref
      : ($r->event_id !== '' ? 'id|' . $r->event_id : 'row|' . $r->id);

    $groups = [];
    $seen   = [];
    foreach (array_merge($all, $rows) as $r) {
      if (isset($seen[$r->id])) {
        continue;
      }
      $seen[$r->id]       = true;
      $groups[$key($r)][] = $r;
    }
    $by_row = [];
    foreach ($rows as $r) {
      $by_row[(int) $r->id] = $key($r);
    }
    foreach ($groups as &$g) {
      usort($g, static fn($a, $b) => array_search($a->channel, array_keys(self::CHANNELS), true) <=> array_search($b->channel, array_keys(self::CHANNELS), true));
    }
    unset($g);
    return [$by_row, $groups];
  }

  public static function distinct(string $column, int $days = 365): array
  {
    global $wpdb;
    if (! in_array($column, ['event_name', 'utm_campaign', 'source'], true)) {
      return [];
    }
    $since = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
    $vals  = $wpdb->get_col($wpdb->prepare(
      'SELECT DISTINCT ' . $column . ' FROM ' . self::table() . " WHERE created_at >= %s AND {$column} <> '' ORDER BY {$column} ASC LIMIT 200",
      $since
    ));
    return $vals ?: [];
  }

  /**
   * Numeri per la dashboard del periodo scelto.
   */
  public static function stats(int $days): array
  {
    global $wpdb;
    $table = self::table();
    $since = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);

    $by_status = $wpdb->get_results($wpdb->prepare(
      "SELECT status, COUNT(*) n FROM {$table} WHERE created_at >= %s GROUP BY status",
      $since
    ), OBJECT_K);

    $by_event = $wpdb->get_results($wpdb->prepare(
      "SELECT event_name, channel, COUNT(*) n, SUM(status IN ('sent','browser')) ok
       FROM {$table} WHERE created_at >= %s GROUP BY event_name, channel ORDER BY n DESC",
      $since
    ));

    $by_source = $wpdb->get_results($wpdb->prepare(
      "SELECT source, channel, COUNT(*) n FROM {$table} WHERE created_at >= %s GROUP BY source, channel ORDER BY n DESC",
      $since
    ));

    $by_traffic = $wpdb->get_results($wpdb->prepare(
      "SELECT
         CASE
           WHEN utm_source <> '' THEN utm_source
           WHEN has_fbclid = 1 THEN 'facebook (fbclid)'
           WHEN referrer <> '' THEN referrer
           ELSE '(diretto o sconosciuto)'
         END AS traffic,
         COUNT(*) n
       FROM {$table} WHERE created_at >= %s AND channel = 'server'
       GROUP BY traffic ORDER BY n DESC LIMIT 10",
      $since
    ));

    $campaigns = $wpdb->get_results($wpdb->prepare(
      "SELECT utm_campaign, utm_source, utm_medium, MAX(has_fbclid) fbclid, COUNT(*) n,
              SUM(event_name = 'Lead') leads,
              SUM(event_name = 'Purchase') purchases,
              SUM(CASE WHEN event_name = 'Purchase' THEN COALESCE(value,0) ELSE 0 END) revenue,
              MAX(currency) currency
       FROM {$table} WHERE created_at >= %s AND channel = 'server' AND event_name <> 'PageView'
       GROUP BY utm_campaign, utm_source, utm_medium ORDER BY purchases DESC, leads DESC, n DESC LIMIT 15",
      $since
    ));

    $daily = $wpdb->get_results($wpdb->prepare(
      "SELECT DATE(created_at) d,
              SUM(status IN ('sent','browser')) ok,
              SUM(status = 'error') err,
              SUM(status NOT IN ('sent','browser','error')) other
       FROM {$table} WHERE created_at >= %s GROUP BY d ORDER BY d ASC",
      $since
    ), OBJECT_K);

    $revenue = $wpdb->get_row($wpdb->prepare(
      "SELECT SUM(value) v, MAX(currency) c, COUNT(*) n FROM {$table}
       WHERE created_at >= %s AND event_name = 'Purchase' AND channel = 'server' AND status = 'sent'",
      $since
    ));

    // Copertura dei parametri di match sugli ultimi eventi server.
    $keys_rows = $wpdb->get_col($wpdb->prepare(
      "SELECT match_keys FROM {$table} WHERE created_at >= %s AND channel = 'server' ORDER BY id DESC LIMIT 1000",
      $since
    ));
    $coverage = array_fill_keys(array_keys(self::MATCH_KEYS), 0);
    foreach ($keys_rows as $list) {
      foreach (explode(',', (string) $list) as $k) {
        if (isset($coverage[$k])) {
          $coverage[$k]++;
        }
      }
    }

    $errors = $wpdb->get_results($wpdb->prepare(
      "SELECT error_message, COUNT(*) n, MAX(created_at) last FROM {$table}
       WHERE created_at >= %s AND status = 'error' GROUP BY error_message ORDER BY n DESC LIMIT 5",
      $since
    ));

    return [
      'by_status'   => $by_status ?: [],
      'by_event'    => $by_event ?: [],
      'by_source'   => $by_source ?: [],
      'by_traffic'  => $by_traffic ?: [],
      'campaigns'   => $campaigns ?: [],
      'daily'       => $daily ?: [],
      'revenue'     => $revenue,
      'coverage'    => $coverage,
      'coverage_of' => count($keys_rows),
      'errors'      => $errors ?: [],
    ];
  }

  /**
   * Tiene solo gli ultimi PageView: i Lead e gli acquisti non si toccano.
   */
  public static function cap_pageviews(): int
  {
    global $wpdb;
    $table = self::table();
    $limit = (int) $wpdb->get_var($wpdb->prepare(
      "SELECT id FROM {$table} WHERE event_name IN ('PageView','page_view') ORDER BY id DESC LIMIT 1 OFFSET %d",
      self::PAGEVIEW_ROWS
    ));
    if (! $limit) {
      return 0;
    }
    return (int) $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE event_name IN ('PageView','page_view') AND id <= %d", $limit));
  }

  public static function purge(int $days): int
  {
    global $wpdb;
    return (int) $wpdb->query($wpdb->prepare(
      'DELETE FROM ' . self::table() . ' WHERE created_at < %s',
      gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS)
    ));
  }
}
