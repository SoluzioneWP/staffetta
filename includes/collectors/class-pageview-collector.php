<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * PageView dal server, come in Staffetta 0.9: il browser lo chiama in
 * background (sendBeacon) con lo stesso event_id del Pixel, quindi funziona
 * anche con le pagine in cache e Meta lo deduplica.
 *
 * L'azione AJAX si chiama ancora "staf_pageview", con gli stessi campi della
 * 0.9: le pagine rimaste in cache con lo script vecchio continuano a funzionare.
 */
class Staffetta_Pageview_Collector
{
  const ACTION = 'staf_pageview';

  private Staffetta_Settings $settings;

  public function __construct(Staffetta_Settings $settings)
  {
    $this->settings = $settings;
  }

  public function hooks(): void
  {
    add_action('wp_ajax_' . self::ACTION, [$this, 'handle']);
    add_action('wp_ajax_nopriv_' . self::ACTION, [$this, 'handle']);
  }

  public function enabled(): bool
  {
    return $this->settings->get('enabled')
      && $this->settings->get('src_pageview')
      && $this->settings->get('pixel_id') !== ''
      && $this->settings->get('access_token') !== '';
  }

  public function handle(): void
  {
    $valid = $this->enabled() && self::valid_request() && Staffetta_Consent::granted();
    status_header(204);

    if ($valid) {
      $url   = esc_url_raw(Staffetta_Identity::post('referrer'));
      $ctx   = Staffetta_Identity::capture_page($url, [
        'staf_fbp' => Staffetta_Identity::post('staf_fbp'),
        'staf_fbc' => Staffetta_Identity::post('staf_fbc'),
      ]);
      $event = Staffetta_Event_Builder::pageview(Staffetta_Identity::post('staf_event_id'), $ctx);
      self::record_browser($event['event_id'] ?? '', $ctx, $url);

      // Il browser non aspetta Meta.
      if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
      }
      Staffetta_Dispatcher::track($event, 'pageview', $ctx, '', false);
    }
    exit;
  }

  /**
   * Il browser dice anche se il PageView del Pixel e la page_view di GA4 sono
   * usciti (stessa chiamata, nessuna richiesta in più): finiscono nel registro
   * con lo stesso event_id del PageView del server.
   */
  private static function record_browser(string $event_id, array $ctx, string $url): void
  {
    if ($event_id === '') {
      return;
    }
    $px = Staffetta_Identity::post('staf_px');
    if ($px !== '' && Staffetta_Pixel::active() && ! Staffetta_Events::exists($event_id, 'browser')) {
      $event = ['event_name' => 'PageView', 'event_id' => $event_id, 'event_source_url' => $url, 'custom_data' => [], 'user_data' => []];
      Staffetta_Browser_Log::record($event, 'pageview', $ctx, '', 'browser', $px);
    }
    $ga = Staffetta_Identity::post('staf_ga');
    if ($ga !== '' && Staffetta_GA4::browser_active() && ! Staffetta_Events::exists($event_id, 'ga4_web')) {
      $event = ['event_name' => 'page_view', 'event_id' => $event_id, 'event_source_url' => $url, 'custom_data' => [], 'user_data' => [],
        'consent' => Staffetta_Identity::post('staf_ga_consent') === '1' ? 'granted' : 'denied'];
      Staffetta_Browser_Log::record($event, 'pageview', $ctx, '', 'ga4_web', $ga);
    }
  }

  /**
   * Endpoint pubblico: accetta solo chiamate dalle pagine del sito, con un
   * event_id valido e da un browser vero (niente bot e strumenti di test).
   */
  public static function valid_request(): bool
  {
    $host   = wp_parse_url(home_url('/'), PHP_URL_HOST);
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? (string) wp_unslash($_SERVER['HTTP_ORIGIN']) : '';
    $origin = $origin !== '' ? $origin : (isset($_SERVER['HTTP_REFERER']) ? (string) wp_unslash($_SERVER['HTTP_REFERER']) : '');
    $page   = Staffetta_Identity::post('referrer');
    $ua     = Staffetta_Identity::user_agent();

    return wp_parse_url($origin, PHP_URL_HOST) === $host
      && wp_parse_url($page, PHP_URL_HOST) === $host
      && Staffetta_Identity::event_id(Staffetta_Identity::post('staf_event_id')) !== ''
      && $ua !== ''
      && ! preg_match('/bot|crawl|spider|slurp|facebookexternalhit|headless|lighthouse/i', $ua);
  }
}
