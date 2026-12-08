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

    if (class_exists('WooCommerce')) {
      (new Staffetta_Woo_Collector($this->settings))->hooks();
    }
    if (Staffetta_Tutor_Collector::available()) {
      (new Staffetta_Tutor_Collector($this->settings))->hooks();
    }

    add_action(Staffetta_Installer::CRON_HOOK, [$this, 'cleanup']);

    if (is_admin() && class_exists('Staffetta_Admin')) {
      (new Staffetta_Admin($this->settings))->hooks();
    }
  }

  public function cleanup(): void
  {
    Staffetta_Events::purge((int) $this->settings->get('retention_days'));
  }
}
