<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Bootstrap: impostazioni, sorgenti di eventi, Pixel, invio e pulizia.
 */
class Staffetta_Plugin
{
  private static ?Staffetta_Plugin $instance = null;

  /** Chiamate in background dalle pagine (sendBeacon), una o più per ogni visita. */
  const BEACON_ACTIONS = ['staf_pageview', 'staf_event', 'staf_browser_log'];

  public Staffetta_Settings $settings;

  public static function instance(): Staffetta_Plugin
  {
    if (self::$instance === null) {
      self::$instance = new self();
      self::$instance->boot();
    }
    return self::$instance;
  }

  private function __construct()
  {
    $this->settings = new Staffetta_Settings();
  }

  private function boot(): void
  {
    Staffetta_Consent::hooks();
    Staffetta_Dispatcher::hooks();
    Staffetta_Pixel::hooks();
    Staffetta_GA4::hooks();
    Staffetta_Browser_Log::hooks();

    if (class_exists('WooCommerce')) {
      (new Staffetta_Woo_Collector($this->settings))->hooks();
    }
    if (Staffetta_Tutor_Collector::available()) {
      (new Staffetta_Tutor_Collector($this->settings))->hooks();
    }
    if (Staffetta_Elementor_Collector::available()) {
      (new Staffetta_Elementor_Collector($this->settings))->hooks();
    }
    (new Staffetta_Pageview_Collector($this->settings))->hooks();
    Staffetta_Importer::hooks();

    add_action(Staffetta_Installer::CRON_HOOK, [$this, 'cleanup']);

    if (wp_doing_ajax()) {
      add_action('wp_loaded', [self::class, 'early_beacon'], PHP_INT_MAX);
    }

    if (is_admin() && class_exists('Staffetta_Admin')) {
      (new Staffetta_Admin($this->settings))->hooks();
    }
  }

  /**
   * Le chiamate in background di Staffetta passano da admin-ajax.php, che
   * dopo aver caricato WordPress carica anche i file dell'admin e lancia
   * admin_init di tutti i plugin. Queste chiamate non ne hanno bisogno: si
   * gestiscono qui, a WordPress pronto, e finiscono con exit. Stesso
   * indirizzo e stessi campi di prima: le pagine in cache non cambiano.
   */
  public static function early_beacon(): void
  {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : ''; // phpcs:ignore WordPress.Security.NonceVerification
    if (! in_array($action, self::BEACON_ACTIONS, true)) {
      return;
    }
    $hook = (is_user_logged_in() ? 'wp_ajax_' : 'wp_ajax_nopriv_') . $action;
    if (! has_action($hook)) {
      return; // sorgente spenta: risponde admin-ajax come sempre
    }
    nocache_headers();
    do_action($hook);
  }

  /**
   * Chiude la risposta al browser e continua in background (invio a Meta).
   * PHP-FPM e LiteSpeed; altrove il browser aspetta, ma con sendBeacon non
   * se ne accorge.
   */
  public static function finish_request(): void
  {
    if (function_exists('fastcgi_finish_request')) {
      fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
      litespeed_finish_request();
    }
  }

  public function cleanup(): void
  {
    $days = (int) $this->settings->get('retention_days');
    Staffetta_Events::purge($days);
    Staffetta_Events::cap_pageviews();
    Staffetta_Stats::purge($days);
  }
}
