<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Impostazioni del plugin (Settings API) + pagina admin con diagnostica.
 */
class SWP_ST_Settings
{
  const OPTION = 'swp_st_settings';
  const PAGE   = 'swp-server-track';

  public function hooks(): void
  {
    add_action('admin_menu', [$this, 'add_menu']);
    add_action('admin_init', [$this, 'register']);
  }

  public function defaults(): array
  {
    return [
      'enabled'         => 1,
      'dry_run'         => 1,
      'pixel_id'        => '',
      'access_token'    => '',
      'test_event_code' => '',
      'api_version'     => 'v21.0',
    ];
  }

  public function all(): array
  {
    return wp_parse_args(get_option(self::OPTION, []), $this->defaults());
  }

  public function get(string $key)
  {
    $all = $this->all();
    return $all[$key] ?? null;
  }

  // ── Admin ────────────────────────────────────────────────────────────────

  public function add_menu(): void
  {
    add_submenu_page(
      'options-general.php',
      __('SWP Server Track', 'swp-server-track'),
      __('SWP Server Track', 'swp-server-track'),
      'manage_options',
      self::PAGE,
      [$this, 'render_page']
    );
  }

  public function register(): void
  {
    register_setting(self::PAGE, self::OPTION, [$this, 'sanitize']);
  }

  public function sanitize($input): array
  {
    $input = is_array($input) ? $input : [];
    $out   = $this->all();

    $out['enabled']         = empty($input['enabled']) ? 0 : 1;
    $out['dry_run']         = empty($input['dry_run']) ? 0 : 1;
    $out['pixel_id']        = isset($input['pixel_id']) ? preg_replace('/\D/', '', (string) $input['pixel_id']) : '';
    $out['access_token']    = isset($input['access_token']) ? sanitize_text_field($input['access_token']) : '';
    $out['test_event_code'] = isset($input['test_event_code']) ? sanitize_text_field($input['test_event_code']) : '';
    $out['api_version']     = isset($input['api_version']) ? sanitize_text_field($input['api_version']) : 'v21.0';

    return $out;
  }

  public function render_page(): void
  {
    if (! current_user_can('manage_options')) {
      return;
    }
    $settings = $this;
    $logger   = new SWP_ST_Logger();
    require SWP_ST_PATH . 'admin/views/settings.php';
  }
}
