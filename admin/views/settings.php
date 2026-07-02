<?php

if (! defined('ABSPATH')) {
  exit;
}

/** @var SWP_ST_Settings $settings */
/** @var SWP_ST_Logger $logger */
$s      = $settings->all();
$option = SWP_ST_Settings::OPTION;
?>
<div class="wrap">
  <h1><?php esc_html_e('SWP Server Track', 'swp-server-track'); ?></h1>
  <p><?php esc_html_e('Invio server-side degli eventi a Meta Conversions API. Modulo iniziale: Purchase da WooCommerce.', 'swp-server-track'); ?></p>

  <form method="post" action="options.php">
    <?php settings_fields(SWP_ST_Settings::PAGE); ?>
    <table class="form-table" role="presentation">
      <tr>
        <th scope="row"><?php esc_html_e('Attivo', 'swp-server-track'); ?></th>
        <td>
          <label>
            <input type="checkbox" name="<?php echo esc_attr($option); ?>[enabled]" value="1" <?php checked($s['enabled'], 1); ?>>
            <?php esc_html_e("Abilita l'invio degli eventi", 'swp-server-track'); ?>
          </label>
        </td>
      </tr>
      <tr>
        <th scope="row"><?php esc_html_e('Dry-run', 'swp-server-track'); ?></th>
        <td>
          <label>
            <input type="checkbox" name="<?php echo esc_attr($option); ?>[dry_run]" value="1" <?php checked($s['dry_run'], 1); ?>>
            <?php esc_html_e('Non inviare a Meta: registra solo il payload (per test senza credenziali)', 'swp-server-track'); ?>
          </label>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swp_st_pixel_id"><?php esc_html_e('Meta Pixel ID', 'swp-server-track'); ?></label></th>
        <td><input type="text" id="swp_st_pixel_id" class="regular-text" name="<?php echo esc_attr($option); ?>[pixel_id]" value="<?php echo esc_attr($s['pixel_id']); ?>"></td>
      </tr>
      <tr>
        <th scope="row"><label for="swp_st_token"><?php esc_html_e('CAPI Access Token', 'swp-server-track'); ?></label></th>
        <td>
          <input type="password" id="swp_st_token" class="regular-text" name="<?php echo esc_attr($option); ?>[access_token]" value="<?php echo esc_attr($s['access_token']); ?>" autocomplete="off">
          <p class="description"><?php esc_html_e('Salvato in chiaro in questa fase MVP — cifratura prevista in hardening (M2).', 'swp-server-track'); ?></p>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swp_st_test_code"><?php esc_html_e('Test Event Code', 'swp-server-track'); ?></label></th>
        <td>
          <input type="text" id="swp_st_test_code" class="regular-text" name="<?php echo esc_attr($option); ?>[test_event_code]" value="<?php echo esc_attr($s['test_event_code']); ?>">
          <p class="description"><?php esc_html_e('Opzionale: per vedere gli eventi in Meta Events Manager → Test Events.', 'swp-server-track'); ?></p>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swp_st_api_version"><?php esc_html_e('Versione API', 'swp-server-track'); ?></label></th>
        <td><input type="text" id="swp_st_api_version" class="small-text" name="<?php echo esc_attr($option); ?>[api_version]" value="<?php echo esc_attr($s['api_version']); ?>"></td>
      </tr>
    </table>
    <?php submit_button(); ?>
  </form>

  <hr>

  <h2><?php esc_html_e('Diagnostica — ultimi eventi', 'swp-server-track'); ?></h2>
  <?php $entries = $logger->entries(); ?>
  <?php if (empty($entries)) : ?>
    <p><?php esc_html_e('Nessun evento registrato finora.', 'swp-server-track'); ?></p>
  <?php else : ?>
    <table class="widefat striped">
      <thead>
        <tr>
          <th><?php esc_html_e('Ora', 'swp-server-track'); ?></th>
          <th><?php esc_html_e('Evento', 'swp-server-track'); ?></th>
          <th><?php esc_html_e('Modalità', 'swp-server-track'); ?></th>
          <th><?php esc_html_e('Esito', 'swp-server-track'); ?></th>
          <th><?php esc_html_e('Dettaglio', 'swp-server-track'); ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($entries as $e) : ?>
          <tr>
            <td><?php echo esc_html($e['time'] ?? ''); ?></td>
            <td><?php echo esc_html($e['event'] ?? ''); ?></td>
            <td><?php echo esc_html($e['mode'] ?? ''); ?></td>
            <td><?php echo esc_html($e['result'] ?? ''); ?></td>
            <td><code style="font-size:11px; white-space:pre-wrap; display:block; max-width:600px;"><?php
              $detail = $e['payload'] ?? ($e['error'] ?? ['fbtrace_id' => $e['fbtrace_id'] ?? null]);
              echo esc_html(wp_json_encode($detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            ?></code></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
