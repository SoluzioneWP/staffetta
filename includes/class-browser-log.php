<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Registro degli eventi partiti dal browser.
 *
 * Il Pixel e gtag mandano gli eventi direttamente dal browser del visitatore,
 * quindi il server non li vede. Dopo averli passati a fbq() o a gtag(),
 * staffetta.js lo dice qui in background (sendBeacon) e l'evento compare nel
 * registro con il canale "Meta · browser" o "GA4 · browser", con lo stesso
 * event_id dell'evento server della stessa azione.
 *
 * Non si registrano PageView e page_view (sono una riga per ogni visita) né
 * gli eventi che il server stampa già nella pagina (Staffetta_Pixel::add).
 * Meta e Google rispondono al browser, non al server: la riga dice se la
 * richiesta è uscita davvero dal browser ("seen": vista tra le richieste di
 * rete della pagina, con l'event_id per il Pixel e il nome per GA4;
 * "callback": gtag ha confermato con event_callback) o no ("unconfirmed":
 * passata a fbq()/gtag() ma nessuna richiesta vista, es. bloccata).
 */
class Staffetta_Browser_Log
{
  const ACTION = 'staf_browser_log';

  const EVENTS = [
    'browser' => ['ViewContent', 'AddToCart', 'InitiateCheckout', 'AddPaymentInfo', 'Lead'],
    'ga4_web' => ['view_item_list', 'view_item', 'add_to_cart', 'view_cart', 'begin_checkout', 'add_payment_info'],
  ];

  public static function hooks(): void
  {
    add_action('wp_ajax_' . self::ACTION, [self::class, 'handle']);
    add_action('wp_ajax_nopriv_' . self::ACTION, [self::class, 'handle']);
  }

  /** Indirizzo per staffetta.js, o vuoto se nessun canale browser è acceso. */
  public static function url(): string
  {
    return Staffetta_Pixel::active() || Staffetta_GA4::browser_active() ? admin_url('admin-ajax.php') : '';
  }

  public static function handle(): void
  {
    status_header(204);

    $channel = Staffetta_Identity::post('staf_channel');
    $name    = Staffetta_Identity::post('staf_name');
    $id      = Staffetta_Identity::event_id(Staffetta_Identity::post('staf_event_id'));
    $source  = sanitize_key(Staffetta_Identity::post('staf_source'));

    $valid = Staffetta_Plugin::instance()->settings->get('enabled')
      && isset(self::EVENTS[$channel])
      && in_array($name, self::EVENTS[$channel], true)
      && ($channel === 'browser' ? Staffetta_Pixel::active() : Staffetta_GA4::browser_active())
      && Staffetta_Pageview_Collector::valid_request()
      && ! Staffetta_Events::exists($id, $channel);
    if (! $valid) {
      exit;
    }

    $url    = esc_url_raw(Staffetta_Identity::post('referrer'));
    $params = self::params(Staffetta_Identity::post('staf_params'));
    $ctx    = Staffetta_Identity::capture_page($url);

    $event = [
      'event_name'       => $name,
      'event_id'         => $id,
      'event_source_url' => $url,
      'custom_data'      => $params,
      'user_data'        => [],
    ];
    if ($channel === 'ga4_web') {
      // Consent Mode avanzato: senza consenso gtag manda l'evento senza cookie.
      $event['consent'] = Staffetta_Identity::post('staf_consent') === '1' ? 'granted' : 'denied';
    }

    self::record($event, $source, $ctx, self::ref($params), $channel, Staffetta_Identity::post('staf_delivery'));
    exit;
  }

  /**
   * Scrive la riga di un evento partito dal browser. Usato anche dal PageView
   * delle visite, che arriva con la chiamata staf_pageview già esistente.
   */
  public static function record(array $event, string $source, array $ctx, string $ref, string $channel, string $delivery): void
  {
    $delivery          = in_array($delivery, ['seen', 'callback', 'unconfirmed'], true) ? $delivery : 'unconfirmed';
    $event['delivery'] = $delivery;
    $status            = $delivery === 'unconfirmed' ? 'unconfirmed' : 'browser';
    $row               = Staffetta_Dispatcher::row($event, isset(Staffetta_Events::SOURCES[$source]) ? $source : '', $ctx, $ref, $channel, $status);
    Staffetta_Events::insert($row);
  }

  /**
   * Parametri dell'evento come li ha mandati il browser: solo valori semplici,
   * al massimo 30 per livello e 3 livelli, testi corti.
   */
  private static function params(string $json): array
  {
    $data = json_decode(substr($json, 0, 8000), true);
    return is_array($data) ? self::clean($data, 0) : [];
  }

  private static function clean(array $data, int $depth): array
  {
    $out = [];
    foreach (array_slice($data, 0, 30, true) as $k => $v) {
      $k = is_int($k) ? $k : substr(sanitize_key((string) $k), 0, 40);
      if (is_array($v)) {
        if ($depth < 2) {
          $out[$k] = self::clean($v, $depth + 1);
        }
      } elseif (is_bool($v) || is_int($v) || is_float($v)) {
        $out[$k] = $v;
      } elseif (is_string($v)) {
        $out[$k] = mb_substr(sanitize_text_field($v), 0, 150);
      }
    }
    return $out;
  }

  /** Corsi o prodotti dell'evento, per la colonna "Evento" del registro. */
  private static function ref(array $params): string
  {
    $ids = array_merge(
      (array) ($params['content_ids'] ?? []),
      array_map(static fn($i) => is_array($i) ? ($i['item_id'] ?? '') : '', (array) ($params['items'] ?? []))
    );
    $titles = [];
    foreach (array_slice(array_unique(array_filter(array_map('absint', $ids))), 0, 3) as $post_id) {
      if (get_post_status($post_id) === 'publish') {
        $titles[] = get_the_title($post_id);
      }
    }
    return mb_substr(implode(', ', $titles), 0, 64);
  }
}
