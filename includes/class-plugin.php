<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Bootstrap del plugin: aggancia settings, collector e handler asincrono.
 */
class SWP_ST_Plugin
{
  private static ?SWP_ST_Plugin $instance = null;

  public SWP_ST_Settings $settings;

  public static function instance(): SWP_ST_Plugin
  {
    if (self::$instance === null) {
      self::$instance = new self();
    }
    return self::$instance;
  }

  private function __construct()
  {
    $this->settings = new SWP_ST_Settings();
    $this->settings->hooks();

    // Collector eventi WooCommerce (solo se WooCommerce è attivo)
    if (class_exists('WooCommerce')) {
      (new SWP_ST_Woo_Collector($this->settings))->hooks();
    }

    // Handler asincrono per l'invio a Meta CAPI (Action Scheduler o fallback diretto)
    add_action('swp_st_send_meta_capi', [$this, 'handle_send_meta_capi'], 10, 1);
  }

  /**
   * Eseguito in background: invia l'evento già costruito al dispatcher Meta.
   *
   * @param array $payload Evento normalizzato (user_data già hashato).
   */
  public function handle_send_meta_capi(array $payload): void
  {
    (new SWP_ST_Meta_CAPI($this->settings))->send($payload);
  }
}
