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

  private ?array $cache = null;

  public function defaults(): array
  {
    return [
      'enabled'           => 1,
      'dry_run'           => 1,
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

  public function get(string $key)
  {
    $all = $this->all();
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

    foreach (['enabled', 'dry_run', 'pixel_browser', 'pixel_advanced', 'src_woocommerce', 'src_tutor', 'tutor_free_enroll', 'src_elementor', 'src_pageview'] as $flag) {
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

    $days                  = isset($input['retention_days']) ? (int) $input['retention_days'] : 90;
    $out['retention_days'] = max(7, min(730, $days));

    $this->cache = null;
    return $out;
  }
}
