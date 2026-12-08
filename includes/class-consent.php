<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Consenso tramite WP Consent API (https://wordpress.org/plugins/wp-consent-api/).
 * Modalità "auto": se la WP Consent API è attiva, Pixel e CAPI partono solo con il
 * consenso della categoria scelta (di default "marketing"). Modalità "off": nessun controllo.
 */
class Staffetta_Consent
{
  public static function api_active(): bool
  {
    return function_exists('wp_has_consent');
  }

  public static function required(): bool
  {
    $settings = Staffetta_Plugin::instance()->settings;
    return $settings->get('consent_mode') === 'auto' && self::api_active();
  }

  public static function category(): string
  {
    return (string) (Staffetta_Plugin::instance()->settings->get('consent_category') ?: 'marketing');
  }

  /**
   * Stato del consenso nella richiesta corrente (legge i cookie del visitatore).
   */
  public static function granted(): bool
  {
    if (! self::required()) {
      return true;
    }
    return (bool) wp_has_consent(self::category());
  }

  public static function hooks(): void
  {
    // Dichiara alla WP Consent API che Staffetta rispetta il consenso.
    $plugin = plugin_basename(STAFFETTA_FILE);
    add_filter("wp_consent_api_registered_{$plugin}", '__return_true');

    add_action('init', static function () {
      if (! function_exists('wp_add_cookie_info')) {
        return;
      }
      $category = self::category();
      wp_add_cookie_info('stf_attr', 'Staffetta', $category, __('90 giorni', 'staffetta'), __('Ricorda la campagna (utm, fbclid) da cui è arrivato il visitatore, per attribuire le conversioni.', 'staffetta'));
      wp_add_cookie_info('_fbc', 'Meta', $category, __('90 giorni', 'staffetta'), __('Identificativo del clic su un annuncio Meta.', 'staffetta'));
      wp_add_cookie_info('_fbp', 'Meta', $category, __('90 giorni', 'staffetta'), __('Identificativo del browser per Meta Pixel.', 'staffetta'));
    });
  }
}
