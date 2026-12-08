<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Contatori giornalieri per pagina e per provenienza (UTM).
 *
 * Il registro eventi tiene i PageView solo per poco (sono tanti): questi
 * contatori invece restano per tutto il periodo di conservazione e alimentano
 * le pagine "Pagine" e "Provenienza". Contano solo gli eventi server arrivati
 * a Meta o rifiutati, non quelli di test, in dry-run o senza consenso.
 * Il giorno è quello del fuso orario del sito.
 */
class Staffetta_Stats
{
  const NO_UTM = '(nessun UTM)';

  public static function pages_table(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'staffetta_pages';
  }

  public static function utm_table(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'staffetta_utm';
  }

  public static function create_tables(): void
  {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();

    dbDelta('CREATE TABLE ' . self::pages_table() . " (
  day date NOT NULL,
  event_name varchar(64) NOT NULL,
  page varchar(191) NOT NULL,
  ok int(10) unsigned NOT NULL DEFAULT 0,
  errors int(10) unsigned NOT NULL DEFAULT 0,
  last_at datetime NOT NULL,
  PRIMARY KEY  (day,event_name,page)
) {$charset};");

    dbDelta('CREATE TABLE ' . self::utm_table() . " (
  day date NOT NULL,
  event_name varchar(64) NOT NULL,
  utm_source varchar(100) NOT NULL,
  utm_medium varchar(100) NOT NULL,
  utm_campaign varchar(100) NOT NULL,
  utm_content varchar(100) NOT NULL,
  utm_term varchar(100) NOT NULL,
  ok int(10) unsigned NOT NULL DEFAULT 0,
  errors int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,event_name,utm_source,utm_medium,utm_campaign,utm_content,utm_term)
) {$charset};");
  }

  /**
   * Conta l'esito finale di un evento server.
   */
  public static function bump(object $row, bool $ok): void
  {
    if ((int) $row->is_test === 1 || $row->source === 'test' || $row->channel !== 'server') {
      return;
    }
    global $wpdb;
    $now  = current_time('mysql');
    $day  = substr($now, 0, 10);
    $page = mb_substr((string) ($row->page ?: '/'), 0, 191);
    $u    = self::utm_key($row);

    $prev = $wpdb->suppress_errors();
    $wpdb->query($wpdb->prepare(
      'INSERT INTO ' . self::pages_table() . ' (day, event_name, page, ok, errors, last_at) VALUES (%s, %s, %s, %d, %d, %s)
       ON DUPLICATE KEY UPDATE ok = ok + VALUES(ok), errors = errors + VALUES(errors), last_at = VALUES(last_at)',
      $day, $row->event_name, $page, $ok ? 1 : 0, $ok ? 0 : 1, $now
    ));
    $wpdb->query($wpdb->prepare(
      'INSERT INTO ' . self::utm_table() . ' (day, event_name, utm_source, utm_medium, utm_campaign, utm_content, utm_term, ok, errors)
       VALUES (%s, %s, %s, %s, %s, %s, %s, %d, %d)
       ON DUPLICATE KEY UPDATE ok = ok + VALUES(ok), errors = errors + VALUES(errors)',
      $day, $row->event_name, $u['source'], $u['medium'], $u['campaign'], $u['content'], $u['term'], $ok ? 1 : 0, $ok ? 0 : 1
    ));
    $wpdb->suppress_errors($prev);
  }

  /**
   * I cinque UTM dell'evento. Senza UTM dice almeno se il clic veniva da un
   * annuncio Meta o Google, come faceva Staffetta 0.9.
   */
  public static function utm_key(object $row): array
  {
    $u = [];
    foreach (['source', 'medium', 'campaign', 'content', 'term'] as $k) {
      $u[$k] = mb_substr((string) ($row->{'utm_' . $k} ?? ''), 0, 100);
    }
    if (implode('', $u) === '') {
      $u['source'] = self::NO_UTM;
      if ((int) ($row->has_fbclid ?? 0) === 1) {
        $u['medium'] = 'clic da Meta (fbclid)';
      } elseif ((int) ($row->has_gclid ?? 0) === 1) {
        $u['medium'] = 'clic da Google (gclid)';
      }
    }
    return $u;
  }

  public static function purge(int $days): void
  {
    global $wpdb;
    $limit = gmdate('Y-m-d', current_time('timestamp') - $days * DAY_IN_SECONDS);
    $wpdb->query($wpdb->prepare('DELETE FROM ' . self::pages_table() . ' WHERE day < %s', $limit));
    $wpdb->query($wpdb->prepare('DELETE FROM ' . self::utm_table() . ' WHERE day < %s', $limit));
  }

  private static function since(int $days): string
  {
    return gmdate('Y-m-d', current_time('timestamp') - ($days - 1) * DAY_IN_SECONDS);
  }

  /**
   * Pagine con il numero di eventi per tipo, le più attive prima.
   *
   * @return array{pages: array, events: string[], total: int}
   */
  public static function pages(int $days, int $limit = 200): array
  {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
      'SELECT page, event_name, SUM(ok) ok, SUM(errors) errors, MAX(last_at) last_at FROM ' . self::pages_table() . '
       WHERE day >= %s GROUP BY page, event_name',
      self::since($days)
    )) ?: [];

    $pages  = [];
    $events = [];
    foreach ($rows as $r) {
      $events[$r->event_name] = true;
      $p = $pages[$r->page] ?? ['total' => 0, 'last_at' => '', 'events' => []];
      $p['total']                  += (int) $r->ok + (int) $r->errors;
      $p['last_at']                 = max($p['last_at'], (string) $r->last_at);
      $p['events'][$r->event_name]  = $r;
      $pages[$r->page]              = $p;
    }
    uasort($pages, static fn($a, $b) => $b['total'] <=> $a['total']);

    return ['pages' => array_slice($pages, 0, $limit, true), 'events' => self::order_events(array_keys($events)), 'total' => count($pages)];
  }

  /**
   * Combinazioni di UTM con gli eventi per tipo: prima chi porta più Lead e
   * acquisti, poi più visite.
   *
   * @return array{groups: array, events: string[], totals: array, total: int}
   */
  public static function utm(int $days, int $limit = 200): array
  {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
      'SELECT utm_source, utm_medium, utm_campaign, utm_content, utm_term, event_name, SUM(ok) ok, SUM(errors) errors
       FROM ' . self::utm_table() . ' WHERE day >= %s
       GROUP BY utm_source, utm_medium, utm_campaign, utm_content, utm_term, event_name',
      self::since($days)
    )) ?: [];

    $groups = [];
    $events = [];
    $totals = [];
    foreach ($rows as $r) {
      $events[$r->event_name] = true;
      $totals[$r->event_name] = ($totals[$r->event_name] ?? 0) + (int) $r->ok;
      $k = implode("\n", [$r->utm_source, $r->utm_medium, $r->utm_campaign, $r->utm_content, $r->utm_term]);
      $groups[$k] ??= ['utm' => $r, 'events' => []];
      $groups[$k]['events'][$r->event_name] = $r;
    }

    $n = static fn($g, $e) => isset($g['events'][$e]) ? (int) $g['events'][$e]->ok : 0;
    uasort($groups, static fn($a, $b) =>
      [$n($b, 'Purchase'), $n($b, 'Lead'), $n($b, 'CompleteRegistration'), $n($b, 'PageView')]
      <=> [$n($a, 'Purchase'), $n($a, 'Lead'), $n($a, 'CompleteRegistration'), $n($a, 'PageView')]);

    return ['groups' => array_slice($groups, 0, $limit, true), 'events' => self::order_events(array_keys($events)), 'totals' => $totals, 'total' => count($groups)];
  }

  /** PageView per primo, poi gli altri in ordine alfabetico. */
  private static function order_events(array $events): array
  {
    sort($events);
    usort($events, static fn($a, $b) => ($a === 'PageView' ? 0 : 1) <=> ($b === 'PageView' ? 0 : 1));
    return $events;
  }
}
