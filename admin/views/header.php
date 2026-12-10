<?php

if (! defined('ABSPATH')) {
  exit;
}

/** @var Staffetta_Settings $settings */
$stf_page    = sanitize_key($_GET['page'] ?? Staffetta_Admin::SLUG);
$stf_tabs    = [
  'staffetta'          => __('Dashboard', 'staffetta'),
  'staffetta-events'   => __('Registro eventi', 'staffetta'),
  'staffetta-pages'    => __('Pagine', 'staffetta'),
  'staffetta-sources'  => __('Provenienza', 'staffetta'),
  'staffetta-settings' => __('Impostazioni', 'staffetta'),
];
$stf_missing = $settings->get('meta_enabled') && ($settings->get('pixel_id') === '' || $settings->get('access_token') === '');

$stf_notices = [
  'test_ok'           => ['success', __('Evento di test ricevuto da Meta. Lo trovi in Events Manager → Test Events.', 'staffetta')],
  'ga4_ok'            => ['success', __('GA4 ha validato l’evento di prova: Measurement ID e API secret sono a posto. L’endpoint di debug non registra nulla nei report.', 'staffetta')],
  'ga4_error'         => ['error', __('La prova GA4 non è andata a buon fine: il motivo è nel riquadro della prova.', 'staffetta')],
  'test_error'        => ['error', __("L'evento di test non è andato a buon fine: il motivo è nel registro qui sotto.", 'staffetta')],
  'test_code_missing' => ['warning', __("Inserisci prima un Test Event Code: senza, l'evento di prova finirebbe tra i dati reali.", 'staffetta')],
  'resend_ok'         => ['success', __('Evento inviato di nuovo e ricevuto da Meta.', 'staffetta')],
  'resend_error'      => ['error', __("Il nuovo invio non è riuscito: guarda il dettaglio dell'evento.", 'staffetta')],
  'purged'            => ['success', __('Registro eventi svuotato.', 'staffetta')],
];
$stf_notice  = sanitize_key($_GET['stf_notice'] ?? '');
?>
<header class="stf-header">
  <div class="stf-header__title">
    <span class="stf-logo" aria-hidden="true">S</span>
    <div>
      <h1><?php esc_html_e('Staffetta', 'staffetta'); ?></h1>
      <p><?php esc_html_e('Eventi a Meta (Conversions API e Pixel) e a Google Analytics 4, dal server e dal browser', 'staffetta'); ?></p>
    </div>
  </div>
  <div class="stf-header__status">
    <?php if (! $settings->get('enabled')) : ?>
      <span class="stf-pill stf-pill--off"><?php esc_html_e('Invio disattivato', 'staffetta'); ?></span>
    <?php elseif ($settings->get('dry_run')) : ?>
      <span class="stf-pill stf-pill--warn"><?php esc_html_e('Dry-run: gli eventi dal server non partono', 'staffetta'); ?></span>
    <?php elseif ($stf_missing) : ?>
      <span class="stf-pill stf-pill--warn"><?php esc_html_e('Mancano Pixel ID o token', 'staffetta'); ?></span>
    <?php else : ?>
      <span class="stf-pill stf-pill--ok"><?php esc_html_e('Attivo', 'staffetta'); ?></span>
    <?php endif; ?>
    <?php if ($settings->get('enabled')) : ?>
      <span class="stf-pill stf-pill--<?php echo $settings->get('meta_enabled') ? 'ok' : 'off'; ?>"><?php echo esc_html($settings->get('meta_enabled') ? __('Meta acceso', 'staffetta') : __('Meta spento', 'staffetta')); ?></span>
      <span class="stf-pill stf-pill--<?php echo $settings->get('ga4_enabled') ? 'ok' : 'off'; ?>"><?php echo esc_html($settings->get('ga4_enabled') ? __('GA4 acceso', 'staffetta') : __('GA4 spento', 'staffetta')); ?></span>
    <?php endif; ?>
    <?php if ($settings->get('test_event_code') !== '') : ?>
      <span class="stf-pill stf-pill--info"><?php esc_html_e('Test Event Code attivo', 'staffetta'); ?></span>
    <?php endif; ?>
  </div>
</header>

<nav class="stf-tabs" aria-label="<?php esc_attr_e('Sezioni di Staffetta', 'staffetta'); ?>">
  <?php foreach ($stf_tabs as $slug => $label) : ?>
    <a href="<?php echo esc_url(admin_url('admin.php?page=' . $slug)); ?>" class="stf-tab<?php echo $stf_page === $slug ? ' is-active' : ''; ?>" <?php echo $stf_page === $slug ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
  <?php endforeach; ?>
</nav>

<?php if (isset($stf_notices[$stf_notice])) : ?>
  <div class="notice notice-<?php echo esc_attr($stf_notices[$stf_notice][0]); ?> is-dismissible"><p><?php echo esc_html($stf_notices[$stf_notice][1]); ?></p></div>
<?php endif; ?>
<?php
$stf_import = Staffetta_Importer::state();
if ($stf_import) :
  $stf_rows = number_format_i18n((int) ($stf_import['rows'] ?? 0));
  $stf_of   = number_format_i18n((int) ($stf_import['total'] ?? 0));
  if (($stf_import['status'] ?? '') === 'running') : ?>
  <div class="notice notice-info"><p><?php echo esc_html(sprintf(__('Importazione dei dati di Staffetta 0.9 in corso: %1$s invii su %2$s. Continua da sola a ogni pagina dell’amministrazione.', 'staffetta'), $stf_rows, $stf_of)); ?></p></div>
  <?php elseif (! get_option('staffetta_import_09_seen')) :
    update_option('staffetta_import_09_seen', 1, false); ?>
  <div class="notice notice-success is-dismissible"><p><?php echo esc_html(sprintf(__('Dati di Staffetta 0.9 importati: impostazioni, %1$s invii nel registro, contatori per pagina e per provenienza. Le tabelle della 0.9 sono rimaste intatte come copia.', 'staffetta'), $stf_rows)); ?></p></div>
  <?php endif;
endif; ?>
<?php if (! empty($_GET['settings-updated'])) : ?>
  <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Impostazioni salvate.', 'staffetta'); ?></p></div>
<?php endif; ?>
