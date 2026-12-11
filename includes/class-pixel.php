<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Lato browser: codice base di Meta Pixel, eventi con lo stesso event_id del
 * server (deduplica) e script di attribuzione/consenso (assets/staffetta.js).
 */
class Staffetta_Pixel
{
  /** Eventi da stampare nel footer di questa pagina. */
  private static array $queue = [];

  public static function hooks(): void
  {
    add_action('wp_head', [self::class, 'print_base'], 1);
    add_action('wp_footer', [self::class, 'print_queue'], 20);
    add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
    // Prima della stampa degli script del footer (priorità 20).
    add_action('wp_footer', [self::class, 'consent_dependency'], 1);
    // Complianz non deve bloccare il codice base: Staffetta lo tiene già in pausa
    // (fbq consent revoke) e lo sblocca da sola al consenso.
    add_filter('cmplz_whitelisted_script_tags', [self::class, 'complianz_whitelist']);
    // Autoptimize non deve accorpare né ritardare gli script di Staffetta.
    add_filter('autoptimize_filter_js_exclude', static fn($list) => trim((string) $list . ', staffetta.js, StaffettaCfg', ', '));
  }

  private static function settings(): Staffetta_Settings
  {
    return Staffetta_Plugin::instance()->settings;
  }

  public static function active(): bool
  {
    $s = self::settings();
    return $s->get('enabled') && $s->get('meta_enabled') && $s->get('pixel_browser') && $s->get('pixel_id') !== '';
  }

  /** Niente Pixel nell'admin, nelle anteprime e nell'editor di Elementor. */
  private static function skip_request(): bool
  {
    return is_admin() || is_preview() || isset($_GET['elementor-preview']); // phpcs:ignore WordPress.Security.NonceVerification
  }

  /** PageView anche dal server (sendBeacon con lo stesso event_id del Pixel). */
  private static function server_pageview(): bool
  {
    $s = self::settings();
    return self::active() && $s->get('src_pageview') && $s->get('access_token') !== '';
  }

  public static function enqueue(): void
  {
    if (! self::settings()->get('enabled')) {
      return;
    }
    wp_enqueue_script('staffetta', STAFFETTA_URL . 'assets/staffetta.js', [], STAFFETTA_VERSION, true);
    $s = self::settings();
    $cfg = [
      'consentRequired' => Staffetta_Consent::required(),
      'category'        => Staffetta_Consent::category(),
      'days'            => 90,
      'pixel'           => self::active() && ! self::skip_request(),
      'ajax'            => self::server_pageview() && ! self::skip_request() ? admin_url('admin-ajax.php') : '',
      'forms'           => (bool) $s->get('src_elementor'),
      'log'             => self::skip_request() ? '' : Staffetta_Browser_Log::url(),
    ];
    /** Le sorgenti aggiungono qui i propri dati per staffetta.js (es. Tutor). */
    $cfg = apply_filters('staffetta_js_config', $cfg, self::skip_request());
    wp_add_inline_script('staffetta', 'window.StaffettaCfg = ' . wp_json_encode($cfg) . ';', 'before');
  }

  /**
   * staffetta.js legge subito il consenso con wp_has_consent(), quindi deve
   * arrivare dopo wp-consent-api.js. La WP Consent API si accoda a priorità
   * PHP_INT_MAX - 100, dopo Staffetta: la dipendenza si aggiunge qui, quando
   * tutti e due gli script sono registrati e il footer non è ancora stampato.
   * Solo se lo script c'è: una dipendenza mancante farebbe saltare staffetta.js.
   */
  public static function consent_dependency(): void
  {
    if (! Staffetta_Consent::required()) {
      return;
    }
    $scripts = wp_scripts();
    if (! isset($scripts->registered['staffetta'], $scripts->registered['wp-consent-api']) || in_array('staffetta', $scripts->done, true)) {
      return;
    }
    $deps = &$scripts->registered['staffetta']->deps;
    if (! in_array('wp-consent-api', $deps, true)) {
      $deps[] = 'wp-consent-api';
    }
  }

  /**
   * Complianz confronta il testo dello script: "window.StaffettaPV" c'è solo
   * nel codice base di Staffetta. Senza il controllo del consenso di Staffetta
   * il blocco di Complianz resta, perché è l'unico a proteggere il Pixel.
   */
  public static function complianz_whitelist($tags)
  {
    if (! is_array($tags) || ! Staffetta_Consent::required()) {
      return $tags;
    }
    $tags[] = 'window.StaffettaPV';
    return $tags;
  }

  /**
   * Codice base nel <head>. Il PageView ha un event_id che staffetta.js manda
   * anche al server, così Meta tiene un solo PageView. Gli eventi automatici del
   * Pixel sono spenti, compreso il PageView automatico quando una pagina cambia
   * indirizzo senza ricaricarsi (es. il pagamento Paddle): partono solo quelli
   * di Staffetta. "noptimize" impedisce
   * ad Autoptimize di accorpare o ritardare lo script.
   */
  public static function print_base(): void
  {
    if (! self::active() || self::skip_request()) {
      return;
    }
    $pixel_id = (string) self::settings()->get('pixel_id');
    $matching = self::settings()->get('pixel_advanced') ? self::advanced_matching() : [];
    ?>
<!-- Staffetta: Meta Pixel --><!--noptimize-->
<script data-noptimize="1">
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
<?php if (Staffetta_Consent::required()) : ?>
fbq('consent','revoke');
<?php endif; ?>
fbq.disablePushState=true;
fbq('set','autoConfig',false,<?php echo wp_json_encode($pixel_id); ?>);
fbq('init',<?php echo wp_json_encode($pixel_id); ?><?php echo $matching ? ',' . wp_json_encode($matching) : ''; ?>);
window.StaffettaPV=(window.crypto&&crypto.randomUUID)?crypto.randomUUID():'stf-'+Date.now()+'-'+Math.random().toString(36).slice(2,12);
fbq('track','PageView',{},{eventID:window.StaffettaPV});
</script>
<!--/noptimize--><!-- /Staffetta -->
    <?php
  }

  /**
   * Advanced matching per gli utenti loggati (valori già hashati).
   */
  private static function advanced_matching(): array
  {
    if (! is_user_logged_in()) {
      return [];
    }
    $user = wp_get_current_user();
    return array_filter([
      'em'          => Staffetta_Identity::hash(Staffetta_Identity::norm_email((string) $user->user_email)),
      'fn'          => Staffetta_Identity::hash(Staffetta_Identity::norm_letters((string) $user->first_name)),
      'ln'          => Staffetta_Identity::hash(Staffetta_Identity::norm_letters((string) $user->last_name)),
      'external_id' => Staffetta_Identity::hash('wp_' . $user->ID),
    ]);
  }

  /**
   * Aggiunge un evento da mandare dal browser in questa pagina.
   * Ogni event_id parte una sola volta (ricaricare la pagina non lo duplica).
   */
  public static function add(string $name, string $event_id, array $custom_data, string $source, string $ref, array $ctx = []): void
  {
    if (! self::active() || Staffetta_Events::exists($event_id, 'browser')) {
      return;
    }
    $custom_data = array_filter($custom_data, static fn($v) => $v !== '' && $v !== null && $v !== []);

    self::$queue[] = ['name' => $name, 'id' => $event_id, 'data' => $custom_data];

    $ctx   = $ctx ?: Staffetta_Identity::capture();
    $event = ['event_name' => $name, 'event_id' => $event_id, 'custom_data' => $custom_data, 'user_data' => []];
    Staffetta_Events::insert(Staffetta_Dispatcher::row($event, $source, $ctx, $ref, 'browser', 'browser'));
  }

  /** Eventi rimandati alla prossima pagina dell'utente (meta utente). */
  const DEFERRED_META = '_staffetta_px';

  /**
   * Per eventi che avvengono prima di un redirect (es. iscrizione a un corso):
   * li salva per l'utente e li stampa alla prossima pagina che visita, entro
   * un'ora. Stanno nei meta dell'utente, che WordPress ha già in memoria per
   * l'utente collegato: leggerli a ogni pagina non costa query (con un
   * transient erano due query a pagina per ogni utente collegato).
   */
  public static function defer(int $user_id, string $name, string $event_id, array $custom_data, string $source, string $ref): void
  {
    if (! self::active() || $user_id <= 0) {
      return;
    }
    $until     = time() + HOUR_IN_SECONDS;
    $pending   = get_user_meta($user_id, self::DEFERRED_META, true);
    $pending   = is_array($pending) ? $pending : [];
    $pending[] = compact('name', 'event_id', 'custom_data', 'source', 'ref', 'until');
    update_user_meta($user_id, self::DEFERRED_META, array_slice($pending, -10));
  }

  public static function print_queue(): void
  {
    if (! self::active() || self::skip_request()) {
      return;
    }

    $user_id = get_current_user_id();
    if ($user_id) {
      $pending = get_user_meta($user_id, self::DEFERRED_META, true);
      if (is_array($pending) && $pending) {
        delete_user_meta($user_id, self::DEFERRED_META);
        foreach ($pending as $p) {
          if ((int) ($p['until'] ?? 0) >= time()) {
            self::add($p['name'], $p['event_id'], (array) $p['custom_data'], $p['source'], $p['ref']);
          }
        }
      }
    }

    if (! self::$queue) {
      return;
    }

    echo "<script>\nif(window.fbq){\n";
    foreach (self::$queue as $e) {
      printf(
        "fbq('track',%s,%s,{eventID:%s});\n",
        wp_json_encode($e['name']),
        wp_json_encode((object) $e['data']),
        wp_json_encode($e['id'])
      );
    }
    echo "}\n</script>\n";
    self::$queue = [];
  }
}
