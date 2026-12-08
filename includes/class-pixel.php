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
  }

  private static function settings(): Staffetta_Settings
  {
    return Staffetta_Plugin::instance()->settings;
  }

  public static function active(): bool
  {
    $s = self::settings();
    return $s->get('enabled') && $s->get('pixel_browser') && $s->get('pixel_id') !== '';
  }

  public static function enqueue(): void
  {
    if (! self::settings()->get('enabled')) {
      return;
    }
    wp_enqueue_script('staffetta', STAFFETTA_URL . 'assets/staffetta.js', [], STAFFETTA_VERSION, true);
    wp_add_inline_script('staffetta', 'window.StaffettaCfg = ' . wp_json_encode([
      'consentRequired' => Staffetta_Consent::required(),
      'category'        => Staffetta_Consent::category(),
      'days'            => 90,
      'pixel'           => self::active(),
    ]) . ';', 'before');
  }

  public static function print_base(): void
  {
    if (! self::active() || is_admin()) {
      return;
    }
    $pixel_id = (string) self::settings()->get('pixel_id');
    $matching = self::settings()->get('pixel_advanced') ? self::advanced_matching() : [];
    ?>
<!-- Staffetta: Meta Pixel -->
<script>
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
<?php if (Staffetta_Consent::required()) : ?>
fbq('consent','revoke');
<?php endif; ?>
fbq('init',<?php echo wp_json_encode($pixel_id); ?><?php echo $matching ? ',' . wp_json_encode($matching) : ''; ?>);
fbq('track','PageView');
</script>
<!-- /Staffetta -->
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

  /**
   * Per eventi che avvengono prima di un redirect (es. iscrizione a un corso):
   * li salva per l'utente e li stampa alla prossima pagina che visita.
   */
  public static function defer(int $user_id, string $name, string $event_id, array $custom_data, string $source, string $ref): void
  {
    if (! self::active() || $user_id <= 0) {
      return;
    }
    $key       = 'staffetta_px_' . $user_id;
    $pending   = get_transient($key);
    $pending   = is_array($pending) ? $pending : [];
    $pending[] = compact('name', 'event_id', 'custom_data', 'source', 'ref');
    set_transient($key, array_slice($pending, -10), HOUR_IN_SECONDS);
  }

  public static function print_queue(): void
  {
    if (! self::active() || is_admin()) {
      return;
    }

    $user_id = get_current_user_id();
    if ($user_id) {
      $pending = get_transient('staffetta_px_' . $user_id);
      if (is_array($pending) && $pending) {
        delete_transient('staffetta_px_' . $user_id);
        foreach ($pending as $p) {
          self::add($p['name'], $p['event_id'], (array) $p['custom_data'], $p['source'], $p['ref']);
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
