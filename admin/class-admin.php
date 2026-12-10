<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Backend: menu "Staffetta" con Dashboard, Registro eventi e Impostazioni.
 */
class Staffetta_Admin
{
  const SLUG = 'staffetta';
  const CAP  = 'manage_options';

  private Staffetta_Settings $settings;

  public function __construct(Staffetta_Settings $settings)
  {
    $this->settings = $settings;
  }

  public function hooks(): void
  {
    add_action('admin_menu', [$this, 'menu']);
    add_action('admin_init', [$this, 'register']);
    add_action('admin_enqueue_scripts', [$this, 'assets']);
    add_action('admin_post_staffetta_test_event', [$this, 'action_test_event']);
    add_action('admin_post_staffetta_test_ga4', [$this, 'action_test_ga4']);
    add_action('admin_post_staffetta_resend', [$this, 'action_resend']);
    add_action('admin_post_staffetta_purge', [$this, 'action_purge']);
    add_filter('plugin_action_links_' . plugin_basename(STAFFETTA_FILE), [$this, 'action_links']);
  }

  public function menu(): void
  {
    $icon = 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M3 14.5 12.5 5l2.5 2.5L5.5 17H3v-2.5Zm11-11 1.2-1.2a1 1 0 0 1 1.4 0l1.1 1.1a1 1 0 0 1 0 1.4L16.5 6 14 3.5Z"/></svg>');

    add_menu_page(__('Staffetta', 'staffetta'), __('Staffetta', 'staffetta'), self::CAP, self::SLUG, [$this, 'page_dashboard'], $icon, 58);
    add_submenu_page(self::SLUG, __('Dashboard', 'staffetta'), __('Dashboard', 'staffetta'), self::CAP, self::SLUG, [$this, 'page_dashboard']);
    add_submenu_page(self::SLUG, __('Registro eventi', 'staffetta'), __('Registro eventi', 'staffetta'), self::CAP, self::SLUG . '-events', [$this, 'page_events']);
    add_submenu_page(self::SLUG, __('Pagine', 'staffetta'), __('Pagine', 'staffetta'), self::CAP, self::SLUG . '-pages', [$this, 'page_pages']);
    add_submenu_page(self::SLUG, __('Provenienza', 'staffetta'), __('Provenienza', 'staffetta'), self::CAP, self::SLUG . '-sources', [$this, 'page_sources']);
    add_submenu_page(self::SLUG, __('Impostazioni', 'staffetta'), __('Impostazioni', 'staffetta'), self::CAP, self::SLUG . '-settings', [$this, 'page_settings']);
  }

  public function register(): void
  {
    register_setting(self::SLUG . '-settings', Staffetta_Settings::OPTION, [
      'sanitize_callback' => [$this->settings, 'sanitize'],
    ]);
  }

  public function action_links(array $links): array
  {
    array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=' . self::SLUG . '-settings')) . '">' . esc_html__('Impostazioni', 'staffetta') . '</a>');
    return $links;
  }

  public function assets(string $hook): void
  {
    if (strpos($hook, self::SLUG) === false) {
      return;
    }
    wp_enqueue_style('staffetta-admin', STAFFETTA_URL . 'assets/admin.css', [], STAFFETTA_VERSION);
  }

  // --- Pagine ---

  public function page_dashboard(): void
  {
    if (! current_user_can(self::CAP)) {
      return;
    }
    $days  = $this->period();
    $stats = Staffetta_Events::stats($days);
    $recent = Staffetta_Events::query([], 1, 8)['rows'];
    $this->render('dashboard', compact('days', 'stats', 'recent'));
  }

  public function page_events(): void
  {
    if (! current_user_can(self::CAP)) {
      return;
    }
    $filters = [
      'days'       => $this->period(),
      'event_name' => sanitize_text_field(wp_unslash($_GET['event_name'] ?? '')),
      'status'     => sanitize_key(wp_unslash($_GET['status'] ?? '')),
      'source'     => sanitize_key(wp_unslash($_GET['source'] ?? '')),
      'channel'    => sanitize_key(wp_unslash($_GET['channel'] ?? '')),
      'campaign'   => sanitize_text_field(wp_unslash($_GET['campaign'] ?? '')),
      'search'     => sanitize_text_field(wp_unslash($_GET['s'] ?? '')),
    ];
    $paged  = max(1, (int) ($_GET['paged'] ?? 1));
    $result = Staffetta_Events::query($filters, $paged, 30);
    $this->render('events', compact('filters', 'paged', 'result'));
  }

  public function page_pages(): void
  {
    if (! current_user_can(self::CAP)) {
      return;
    }
    $days = $this->period(7);
    $data = Staffetta_Stats::pages($days);
    $this->render('pages', compact('days', 'data'));
  }

  public function page_sources(): void
  {
    if (! current_user_can(self::CAP)) {
      return;
    }
    $days = $this->period(7);
    $data = Staffetta_Stats::utm($days);
    $this->render('sources', compact('days', 'data'));
  }

  public function page_settings(): void
  {
    if (! current_user_can(self::CAP)) {
      return;
    }
    $s = $this->settings->all();
    $this->render('settings', compact('s'));
  }

  private function render(string $view, array $vars): void
  {
    $vars['settings'] = $this->settings;
    extract($vars, EXTR_SKIP); // phpcs:ignore WordPress.PHP.DontExtract
    echo '<div class="wrap stf">';
    require STAFFETTA_PATH . 'admin/views/header.php';
    require STAFFETTA_PATH . 'admin/views/' . $view . '.php';
    echo '</div>';
  }

  private function period(int $default = 30): int
  {
    $days = (int) ($_GET['days'] ?? $default);
    return in_array($days, [1, 7, 30, 90, 365], true) ? $days : $default;
  }

  // --- Azioni ---

  public function action_test_event(): void
  {
    $this->guard('staffetta_test_event');

    if ((string) $this->settings->get('test_event_code') === '') {
      $this->back('settings', ['stf_notice' => 'test_code_missing', 'tab' => 'meta']);
    }

    $ctx   = Staffetta_Identity::capture();
    $ctx['consent'] = 1; // test esplicito dell'amministratore
    $event = Staffetta_Event_Builder::test($ctx);
    $id    = Staffetta_Events::insert(Staffetta_Dispatcher::row($event, 'test', $ctx, __('Evento di test', 'staffetta'), 'server', 'queued'));
    Staffetta_Dispatcher::send($id);

    $row = Staffetta_Events::get($id);
    $this->back('settings', ['stf_notice' => ($row && $row->status === 'sent') ? 'test_ok' : 'test_error', 'stf_event' => $id, 'tab' => 'meta']);
  }

  public function action_test_ga4(): void
  {
    $this->guard('staffetta_test_ga4');
    $id  = Staffetta_GA4::test();
    $row = Staffetta_Events::get($id);
    $this->back('settings', ['stf_notice' => ($row && $row->status === 'sent') ? 'ga4_ok' : 'ga4_error', 'stf_event' => $id, 'tab' => 'ga4']);
  }

  public function action_resend(): void
  {
    $this->guard('staffetta_resend');
    $id = (int) ($_POST['id'] ?? 0);
    Staffetta_Dispatcher::resend($id);
    $row = Staffetta_Events::get($id);
    $this->back('events', ['stf_notice' => ($row && $row->status === 'sent') ? 'resend_ok' : 'resend_error', 'stf_event' => $id]);
  }

  public function action_purge(): void
  {
    $this->guard('staffetta_purge');
    global $wpdb;
    $wpdb->query('TRUNCATE TABLE ' . Staffetta_Events::table()); // phpcs:ignore
    $wpdb->query('TRUNCATE TABLE ' . Staffetta_Stats::pages_table()); // phpcs:ignore
    $wpdb->query('TRUNCATE TABLE ' . Staffetta_Stats::utm_table()); // phpcs:ignore
    $this->back('settings', ['stf_notice' => 'purged']);
  }

  private function guard(string $action): void
  {
    if (! current_user_can(self::CAP)) {
      wp_die(esc_html__('Permessi insufficienti.', 'staffetta'), 403);
    }
    check_admin_referer($action);
  }

  private function back(string $page, array $args): void
  {
    $slug = $page === 'settings' ? self::SLUG . '-settings' : ($page === 'events' ? self::SLUG . '-events' : self::SLUG);
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php?page=' . $slug)));
    exit;
  }

  // --- Helper per le viste ---

  public static function status_badge(string $status, string $channel = ''): string
  {
    $label = self::status_label($status, $channel);
    $icons = [
      'sent' => '✓', 'browser' => '↗', 'unconfirmed' => '?', 'error' => '✕', 'retrying' => '↻',
      'queued' => '…', 'dry_run' => '○', 'no_consent' => '⦸',
    ];
    return sprintf(
      '<span class="stf-badge stf-badge--%s"><span aria-hidden="true">%s</span> %s</span>',
      esc_attr($status),
      esc_html($icons[$status] ?? '•'),
      esc_html($label)
    );
  }

  /** Esito con le parole del canale: "Ricevuto da Meta", "Accettato da GA4"… */
  public static function status_label(string $status, string $channel = ''): string
  {
    if ($status === 'sent' && $channel === Staffetta_GA4::CHANNEL) {
      return __('Accettato da GA4', 'staffetta');
    }
    if ($status === 'browser') {
      return $channel === 'ga4_web' ? __('Partito da gtag', 'staffetta') : __('Partito dal Pixel', 'staffetta');
    }
    if ($status === 'unconfirmed') {
      return __('Richiesta non vista', 'staffetta');
    }
    return Staffetta_Events::STATUSES[$status] ?? $status;
  }

  /** "Meta · server", "GA4 · browser"… e, lungo, con il nome della tecnologia. */
  public static function channel_label(string $channel, bool $long = false): string
  {
    $c = Staffetta_Events::CHANNELS[$channel] ?? Staffetta_Events::CHANNELS['server'];
    return $c[0] . ' · ' . $c[1] . ($long ? ' (' . $c[2] . ')' : '');
  }

  /**
   * La risposta ricevuta, in una riga. Dal browser non c'è risposta: il Pixel
   * e gtag la ricevono nel browser del visitatore.
   */
  public static function response_label(object $r): string
  {
    if (in_array($r->channel, ['browser', 'ga4_web'], true)) {
      $payload  = json_decode((string) $r->payload, true);
      $delivery = is_array($payload) ? (string) ($payload['delivery'] ?? '') : '';
      $parts    = [];
      if ($delivery === 'seen') {
        $parts[] = $r->channel === 'ga4_web'
          ? __('Richiesta a Google uscita dal browser (vista tra le richieste della pagina)', 'staffetta')
          : __('Richiesta a Meta uscita dal browser (vista tra le richieste della pagina)', 'staffetta');
      } elseif ($delivery === 'callback') {
        $parts[] = __('Confermato da gtag (event_callback)', 'staffetta');
      } elseif ($delivery === 'unconfirmed') {
        $parts[] = $r->channel === 'ga4_web'
          ? __('Passato a gtag ma nessuna richiesta vista: bloccata (es. ad blocker) o pagina chiusa subito', 'staffetta')
          : __('Passato al Pixel ma nessuna richiesta vista: bloccata (es. ad blocker) o pagina chiusa subito', 'staffetta');
      } else {
        $parts[] = __('Passato dal browser (registrato prima della 0.5.3, senza controllo della richiesta)', 'staffetta');
      }
      if ($r->channel === 'ga4_web' && is_array($payload) && ($payload['consent'] ?? '') === 'denied') {
        $parts[] = __('senza consenso: GA4 lo riceve senza cookie', 'staffetta');
      }
      $parts[] = __('la risposta di Meta/Google arriva al browser, non al server', 'staffetta');
      return implode(' · ', $parts);
    }
    if (in_array($r->status, ['dry_run', 'no_consent', 'queued'], true) && ! $r->http_code) {
      return $r->status === 'queued' ? __('In attesa di invio', 'staffetta') : __('Non inviato', 'staffetta');
    }
    $parts = [];
    if ($r->http_code) {
      $parts[] = 'HTTP ' . $r->http_code;
    }
    if ($r->channel === 'server' && $r->events_received !== null && $r->events_received !== '') {
      /* translators: %s: numero di eventi ricevuti da Meta */
      $parts[] = sprintf(__('events_received: %s', 'staffetta'), $r->events_received);
    }
    if ($r->error_message) {
      $parts[] = $r->error_message;
    }
    return $parts ? implode(' · ', $parts) : '—';
  }

  /** Nomi Meta e GA4 della stessa azione (null = nessun evento corrispondente). */
  const PAIRS = [
    'PageView'             => 'page_view',
    'ViewContent'          => 'view_item',
    'AddToCart'            => 'add_to_cart',
    'InitiateCheckout'     => 'begin_checkout',
    'AddPaymentInfo'       => 'add_payment_info',
    'Purchase'             => 'purchase',
    'Lead'                 => null,
    'CompleteRegistration' => null,
  ];

  /**
   * Destinazione senza riga nel registro: perché. Restituisce [stato, testo]:
   * - "implied": è partita dal browser ma non si registra (le visite);
   * - "na": per questo evento la destinazione non è prevista;
   * - "off": il canale è spento nelle impostazioni;
   * - "none": doveva partire e non risulta.
   *
   * @param object[] $group righe della stessa azione
   */
  public static function missing(string $channel, array $group): array
  {
    $names = array_map(static fn($g) => (string) $g->event_name, $group);
    $meta  = array_values(array_filter($names, static fn($n) => array_key_exists($n, self::PAIRS)));
    $ga    = array_values(array_diff($names, $meta));
    // Solo righe GA4 (es. Meta senza consenso): l'evento Meta della stessa azione si ricava dalle coppie.
    if (! $meta && $ga) {
      $pair = array_search($ga[0], self::PAIRS, true);
      if ($pair !== false) {
        $meta = [$pair];
      }
    }
    $first = $meta[0] ?? $ga[0] ?? '';
    $ga4   = $meta ? self::PAIRS[$meta[0]] : ($ga[0] ?? null);

    if ($first === 'PageView') {
      if ($channel === 'browser') {
        return ['implied', __('Riga del browser assente: visita registrata prima della 0.5.3, oppure pagina chiusa prima che Staffetta lo dicesse al server. Il Pixel manda il PageView con lo stesso event_id.', 'staffetta')];
      }
      if ($channel === 'ga4_web') {
        if (! Staffetta_GA4::browser_active()) {
          return ['off', __('GA4 spento nelle impostazioni', 'staffetta')];
        }
        if (! Staffetta_Plugin::instance()->settings->get('ga4_load_tag')) {
          return ['implied', __('page_view lo manda il tag GA4 del sito (Site Kit, tema), se presente: Staffetta lo registra solo se vede la richiesta.', 'staffetta')];
        }
        return Staffetta_Consent::required()
          ? ['none', __('Non partito: page_view parte solo con il consenso per GA4 (statistiche), oppure la pagina è stata chiusa subito.', 'staffetta')]
          : ['implied', __('Riga del browser assente: visita registrata prima della 0.5.3, oppure pagina chiusa subito. Il tag GA4 di Staffetta manda page_view a ogni pagina.', 'staffetta')];
      }
    }

    if ($channel === Staffetta_GA4::CHANNEL && ! in_array($ga4, ['purchase', 'refund'], true)) {
      return ['na', __('Non previsto: GA4 dal server manda solo purchase e refund', 'staffetta')];
    }
    if (in_array($channel, ['server', 'browser'], true) && ! $meta) {
      return ['na', __('Non previsto: Meta non ha un evento corrispondente', 'staffetta')];
    }
    if ($channel === 'ga4_web' && ($ga4 === null || in_array($ga4, ['purchase', 'refund'], true))) {
      return ['na', $ga4 === null
        ? __('Non previsto: GA4 non ha un evento corrispondente', 'staffetta')
        : __('Non previsto: purchase e refund partono dal server', 'staffetta')];
    }

    $on = [
      'server'  => static fn() => Staffetta_Plugin::instance()->settings->get('meta_enabled') && Staffetta_Plugin::instance()->settings->get('access_token') !== '',
      'browser' => static fn() => Staffetta_Pixel::active(),
      'ga4'     => static fn() => Staffetta_GA4::server_active(),
      'ga4_web' => static fn() => Staffetta_GA4::browser_active(),
    ];
    if (isset($on[$channel]) && ! $on[$channel]()) {
      return ['off', __('Canale spento nelle impostazioni', 'staffetta')];
    }
    return ['none', __('Non partito per questa azione (es. senza consenso o Pixel/tag bloccato dal browser)', 'staffetta')];
  }

  public static function source_label(string $source, string $channel = ''): string
  {
    $label = Staffetta_Events::SOURCES[$source] ?? ($source ?: '—');
    if ($channel !== '') {
      $label .= ' · ' . self::channel_label($channel);
    }
    return $label;
  }

  public static function campaign_label(object $row): string
  {
    if ($row->utm_campaign !== '') {
      return $row->utm_campaign;
    }
    if ((int) $row->has_fbclid === 1) {
      return __('Annuncio Meta (senza utm)', 'staffetta');
    }
    if ($row->referrer !== '') {
      return $row->referrer;
    }
    return __('Diretto / sconosciuto', 'staffetta');
  }

  public static function local_time(?string $gmt, string $format = 'd/m/Y H:i'): string
  {
    if (! $gmt) {
      return '—';
    }
    return wp_date($format, strtotime($gmt . ' UTC'));
  }

  public static function money($value, string $currency): string
  {
    if ($value === null || $value === '') {
      return '—';
    }
    return number_format_i18n((float) $value, 2) . ($currency !== '' ? ' ' . $currency : '');
  }

  public static function url(string $page, array $args = []): string
  {
    $slug = $page === 'dashboard' ? self::SLUG : self::SLUG . '-' . $page;
    return add_query_arg($args, admin_url('admin.php?page=' . $slug));
  }

  /** Selettore del periodo, uguale in tutte le pagine. */
  public static function period_picker(string $page, int $days, array $periods = [1, 7, 30, 90]): void
  {
    $labels = [1 => __('Oggi', 'staffetta'), 7 => __('7 giorni', 'staffetta'), 30 => __('30 giorni', 'staffetta'), 90 => __('90 giorni', 'staffetta'), 365 => __('12 mesi', 'staffetta')];
    echo '<div class="stf-segmented" role="group" aria-label="' . esc_attr__('Periodo', 'staffetta') . '">';
    foreach ($periods as $d) {
      printf(
        '<a class="%s" href="%s">%s</a>',
        $d === $days ? 'is-active' : '',
        esc_url(self::url($page, ['days' => $d])),
        esc_html($labels[$d])
      );
    }
    echo '</div>';
  }

  /** Numero riusciti con gli errori in rosso, per le tabelle dei contatori. */
  public static function count_cell(?object $r): string
  {
    if (! $r) {
      return '<span class="stf-muted">–</span>';
    }
    $out = esc_html(number_format_i18n((int) $r->ok));
    if ((int) $r->errors) {
      $out .= ' <span class="stf-error-text">(' . esc_html(sprintf(_n('%s errore', '%s errori', (int) $r->errors, 'staffetta'), number_format_i18n((int) $r->errors))) . ')</span>';
    }
    return $out;
  }
}
