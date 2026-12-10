<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Impostazioni del plugin (una sola opzione serializzata).
 */
class Staffetta_Settings
{
  const OPTION     = 'staffetta_settings';
  const OLD_OPTION = 'swp_st_settings';
  const API_VERSION = 'v27.0';

  /** Sorgenti che dipendono da un altro plugin: spente finché quel plugin non è attivo. */
  const PLUGIN_SOURCES = [
    'src_woocommerce'   => 'WooCommerce',
    'src_tutor'         => 'Tutor LMS',
    'tutor_free_enroll' => 'Tutor LMS',
    'src_elementor'     => 'Elementor Pro',
  ];

  private ?array $cache = null;

  /** Il plugin da cui dipende la sorgente è attivo? Le altre impostazioni sono sempre disponibili. */
  public static function source_available(string $key): bool
  {
    switch (self::PLUGIN_SOURCES[$key] ?? '') {
      case 'WooCommerce':
        return class_exists('WooCommerce');
      case 'Tutor LMS':
        return Staffetta_Tutor_Collector::available();
      case 'Elementor Pro':
        return Staffetta_Elementor_Collector::available();
      default:
        return true;
    }
  }

  public function defaults(): array
  {
    return [
      'enabled'           => 1,
      'dry_run'           => 1,
      'meta_enabled'      => 1,
      'pixel_id'          => '',
      'access_token'      => '',
      'test_event_code'   => '',
      'api_version'       => self::API_VERSION,
      'pixel_browser'     => 0,
      'pixel_advanced'    => 1,
      'consent_mode'      => 'auto',
      'consent_category'  => 'marketing',
      'src_woocommerce'   => 1,
      'src_tutor'         => 1,
      'tutor_free_enroll' => 1,
      'src_elementor'     => 1,
      'src_pageview'      => 1,
      'retention_days'    => 90,
      'ga4_enabled'          => 0,
      'ga4_measurement_id'   => '',
      'ga4_api_secret'       => '',
      'ga4_load_tag'         => 0,
      'ga4_consent_category' => 'statistics',
      'ga4_consent_mode'     => 'advanced',
    ];
  }

  public function all(): array
  {
    if ($this->cache === null) {
      $saved       = get_option(self::OPTION, []);
      $this->cache = wp_parse_args(is_array($saved) ? $saved : [], $this->defaults());
    }
    return $this->cache;
  }

  /**
   * Valore in uso. Una sorgente il cui plugin non è attivo vale sempre 0,
   * qualunque cosa sia salvata: la scelta salvata torna valida se il plugin
   * viene riattivato.
   */
  public function get(string $key)
  {
    $all = $this->all();
    if (isset(self::PLUGIN_SOURCES[$key]) && ! self::source_available($key)) {
      return 0;
    }
    return $all[$key] ?? null;
  }

  public function flush(): void
  {
    $this->cache = null;
  }

  /**
   * Pulisce i valori arrivati dal form. Il token vuoto mantiene quello salvato,
   * così non lo ristampiamo mai nella pagina.
   */
  public function sanitize($input): array
  {
    $input = is_array($input) ? $input : [];
    $old   = $this->all();
    $out   = $old;

    foreach (['enabled', 'dry_run', 'meta_enabled', 'pixel_browser', 'pixel_advanced', 'src_woocommerce', 'src_tutor', 'tutor_free_enroll', 'src_elementor', 'src_pageview', 'ga4_enabled', 'ga4_load_tag'] as $flag) {
      // Le sorgenti senza il loro plugin non sono nel form: si tiene la scelta salvata.
      if (isset(self::PLUGIN_SOURCES[$flag]) && ! self::source_available($flag)) {
        continue;
      }
      $out[$flag] = empty($input[$flag]) ? 0 : 1;
    }

    $out['pixel_id'] = isset($input['pixel_id']) ? preg_replace('/\D/', '', (string) $input['pixel_id']) : $old['pixel_id'];

    if (! empty($input['access_token_clear'])) {
      $out['access_token'] = '';
    } elseif (isset($input['access_token']) && trim((string) $input['access_token']) !== '') {
      $out['access_token'] = sanitize_text_field(wp_unslash($input['access_token']));
    }

    $out['test_event_code'] = isset($input['test_event_code']) ? sanitize_text_field(wp_unslash($input['test_event_code'])) : '';

    $version            = isset($input['api_version']) ? sanitize_text_field(wp_unslash($input['api_version'])) : '';
    $out['api_version'] = preg_match('/^v\d+\.\d+$/', $version) ? $version : self::API_VERSION;

    $mode                = $input['consent_mode'] ?? 'auto';
    $out['consent_mode'] = in_array($mode, ['auto', 'off'], true) ? $mode : 'auto';

    $category                = $input['consent_category'] ?? 'marketing';
    $out['consent_category'] = in_array($category, ['marketing', 'statistics', 'statistics-anonymous', 'preferences', 'functional'], true) ? $category : 'marketing';

    $mid                       = strtoupper(trim(sanitize_text_field(wp_unslash($input['ga4_measurement_id'] ?? ''))));
    $out['ga4_measurement_id'] = preg_match('/^G-[A-Z0-9]{4,20}$/', $mid) ? $mid : '';

    if (! empty($input['ga4_api_secret_clear'])) {
      $out['ga4_api_secret'] = '';
    } elseif (isset($input['ga4_api_secret']) && trim((string) $input['ga4_api_secret']) !== '') {
      $out['ga4_api_secret'] = sanitize_text_field(wp_unslash($input['ga4_api_secret']));
    }

    $ga_category                 = $input['ga4_consent_category'] ?? 'statistics';
    $out['ga4_consent_category'] = in_array($ga_category, ['marketing', 'statistics', 'statistics-anonymous', 'preferences', 'functional'], true) ? $ga_category : 'statistics';

    $out['ga4_consent_mode'] = ($input['ga4_consent_mode'] ?? 'advanced') === 'basic' ? 'basic' : 'advanced';

    $days                  = isset($input['retention_days']) ? (int) $input['retention_days'] : 90;
    $out['retention_days'] = max(7, min(730, $days));

    $this->cache = null;
    return $out;
  }
}
