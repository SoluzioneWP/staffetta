<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * @var array $filters
 * @var int   $paged
 * @var array $result
 */
$rows      = $result['rows'];
$total     = $result['total'];
$pages     = max(1, (int) ceil($total / 30));
$names     = Staffetta_Events::distinct('event_name');
$campaigns = Staffetta_Events::distinct('utm_campaign');
$open_id   = (int) ($_GET['stf_event'] ?? 0);

$periods = [1 => __('Ultime 24 ore', 'staffetta'), 7 => __('Ultimi 7 giorni', 'staffetta'), 30 => __('Ultimi 30 giorni', 'staffetta'), 90 => __('Ultimi 90 giorni', 'staffetta'), 365 => __('Ultimi 12 mesi', 'staffetta')];
?>
<form class="stf-filters" method="get">
  <input type="hidden" name="page" value="staffetta-events">
  <label><span><?php esc_html_e('Periodo', 'staffetta'); ?></span>
    <select name="days">
      <?php foreach ($periods as $d => $label) : ?>
        <option value="<?php echo esc_attr($d); ?>" <?php selected($filters['days'], $d); ?>><?php echo esc_html($label); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label><span><?php esc_html_e('Evento', 'staffetta'); ?></span>
    <select name="event_name">
      <option value=""><?php esc_html_e('Tutti', 'staffetta'); ?></option>
      <?php foreach ($names as $n) : ?>
        <option value="<?php echo esc_attr($n); ?>" <?php selected($filters['event_name'], $n); ?>><?php echo esc_html($n); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label><span><?php esc_html_e('Esito', 'staffetta'); ?></span>
    <select name="status">
      <option value=""><?php esc_html_e('Tutti', 'staffetta'); ?></option>
      <?php foreach (Staffetta_Events::STATUSES as $k => $label) : ?>
        <option value="<?php echo esc_attr($k); ?>" <?php selected($filters['status'], $k); ?>><?php echo esc_html($label); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label><span><?php esc_html_e('Sorgente', 'staffetta'); ?></span>
    <select name="source">
      <option value=""><?php esc_html_e('Tutte', 'staffetta'); ?></option>
      <?php foreach (Staffetta_Events::SOURCES as $k => $label) : ?>
        <option value="<?php echo esc_attr($k); ?>" <?php selected($filters['source'], $k); ?>><?php echo esc_html($label); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label><span><?php esc_html_e('Canale', 'staffetta'); ?></span>
    <select name="channel">
      <option value=""><?php esc_html_e('Tutti', 'staffetta'); ?></option>
      <option value="server" <?php selected($filters['channel'], 'server'); ?>><?php esc_html_e('Server (CAPI)', 'staffetta'); ?></option>
      <option value="browser" <?php selected($filters['channel'], 'browser'); ?>><?php esc_html_e('Browser (Pixel)', 'staffetta'); ?></option>
      <option value="ga4" <?php selected($filters['channel'], 'ga4'); ?>><?php esc_html_e('Google Analytics 4 (server)', 'staffetta'); ?></option>
    </select>
  </label>
  <label><span><?php esc_html_e('Campagna', 'staffetta'); ?></span>
    <select name="campaign">
      <option value=""><?php esc_html_e('Tutte', 'staffetta'); ?></option>
      <option value="__none" <?php selected($filters['campaign'], '__none'); ?>><?php esc_html_e('Senza campagna', 'staffetta'); ?></option>
      <?php foreach ($campaigns as $c) : ?>
        <option value="<?php echo esc_attr($c); ?>" <?php selected($filters['campaign'], $c); ?>><?php echo esc_html($c); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="stf-filters__search"><span><?php esc_html_e('Cerca', 'staffetta'); ?></span>
    <input type="search" name="s" value="<?php echo esc_attr($filters['search']); ?>" placeholder="<?php esc_attr_e('ordine, event_id, fbtrace_id…', 'staffetta'); ?>">
  </label>
  <div class="stf-filters__actions">
    <button class="button button-primary"><?php esc_html_e('Filtra', 'staffetta'); ?></button>
    <a class="button" href="<?php echo esc_url(Staffetta_Admin::url('events')); ?>"><?php esc_html_e('Azzera', 'staffetta'); ?></a>
  </div>
</form>

<p class="stf-count"><?php echo esc_html(sprintf(_n('%s evento', '%s eventi', $total, 'staffetta'), number_format_i18n($total))); ?></p>

<?php if (! $rows) : ?>
  <div class="stf-card stf-empty"><p><?php esc_html_e('Nessun evento con questi filtri.', 'staffetta'); ?></p></div>
<?php else : ?>
<div class="stf-log">
  <?php foreach ($rows as $r) :
    $payload = json_decode((string) $r->payload, true);
    ?>
    <details class="stf-log__item stf-log__item--<?php echo esc_attr($r->status); ?>" <?php echo $open_id === (int) $r->id ? 'open' : ''; ?>>
      <summary>
        <span class="stf-log__time"><?php echo esc_html(Staffetta_Admin::local_time($r->created_at, 'd/m H:i:s')); ?></span>
        <span class="stf-log__event"><strong><?php echo esc_html($r->event_name); ?></strong> <small><?php echo esc_html($r->object_ref); ?></small></span>
        <span class="stf-log__source"><?php echo esc_html(Staffetta_Admin::source_label($r->source, $r->channel)); ?></span>
        <span class="stf-log__campaign"><?php echo esc_html(Staffetta_Admin::campaign_label($r)); ?></span>
        <span class="stf-log__value"><?php echo esc_html(Staffetta_Admin::money($r->value, $r->currency)); ?></span>
        <span class="stf-log__status"><?php echo Staffetta_Admin::status_badge($r->status, $r->channel); // phpcs:ignore ?></span>
      </summary>

      <div class="stf-log__body">
        <div class="stf-dl">
          <h4><?php esc_html_e('Esito', 'staffetta'); ?></h4>
          <dl>
            <dt><?php esc_html_e('Stato', 'staffetta'); ?></dt><dd><?php echo esc_html(Staffetta_Events::STATUSES[$r->status] ?? $r->status); ?></dd>
            <?php if ($r->channel === 'ga4') : ?>
              <dt><?php esc_html_e('Risposta HTTP', 'staffetta'); ?></dt><dd><?php echo esc_html($r->http_code ?: '—'); ?></dd>
              <dt><?php esc_html_e('Tentativi', 'staffetta'); ?></dt><dd><?php echo esc_html((string) $r->attempts); ?></dd>
              <dt><?php esc_html_e('Inviato', 'staffetta'); ?></dt><dd><?php echo esc_html(Staffetta_Admin::local_time($r->sent_at, 'd/m/Y H:i:s')); ?></dd>
              <dt><?php esc_html_e('Nota', 'staffetta'); ?></dt><dd><?php esc_html_e('Measurement Protocol: GA4 accetta sempre la richiesta senza dire se l’evento è valido. Per controllarlo usa “Prova GA4” nelle impostazioni.', 'staffetta'); ?></dd>
            <?php elseif ($r->channel === 'server') : ?>
              <dt><?php esc_html_e('Risposta HTTP', 'staffetta'); ?></dt><dd><?php echo esc_html($r->http_code ?: '—'); ?></dd>
              <dt><?php esc_html_e('Eventi ricevuti', 'staffetta'); ?></dt><dd><?php echo esc_html($r->events_received ?? '—'); ?></dd>
              <dt><?php esc_html_e('Tentativi', 'staffetta'); ?></dt><dd><?php echo esc_html((string) $r->attempts); ?></dd>
              <dt>fbtrace_id</dt><dd><code><?php echo esc_html($r->fbtrace_id ?: '—'); ?></code></dd>
              <dt><?php esc_html_e('Inviato', 'staffetta'); ?></dt><dd><?php echo esc_html(Staffetta_Admin::local_time($r->sent_at, 'd/m/Y H:i:s')); ?></dd>
            <?php else : ?>
              <dt><?php esc_html_e('Nota', 'staffetta'); ?></dt><dd><?php esc_html_e('Stampato nella pagina del cliente: parte dal suo browser se il Pixel non è bloccato e c’è il consenso.', 'staffetta'); ?></dd>
            <?php endif; ?>
            <?php if ($r->error_message) : ?>
              <dt><?php esc_html_e('Messaggio', 'staffetta'); ?></dt><dd class="stf-error-text"><?php echo esc_html($r->error_message); ?></dd>
            <?php endif; ?>
            <dt>event_id</dt><dd><code><?php echo esc_html($r->event_id); ?></code></dd>
          </dl>
        </div>

        <div class="stf-dl">
          <h4><?php esc_html_e('Provenienza', 'staffetta'); ?></h4>
          <dl>
            <dt>utm_source</dt><dd><?php echo esc_html($r->utm_source ?: '—'); ?></dd>
            <dt>utm_medium</dt><dd><?php echo esc_html($r->utm_medium ?: '—'); ?></dd>
            <dt>utm_campaign</dt><dd><?php echo esc_html($r->utm_campaign ?: '—'); ?></dd>
            <dt>utm_content</dt><dd><?php echo esc_html($r->utm_content ?: '—'); ?></dd>
            <dt>utm_term</dt><dd><?php echo esc_html($r->utm_term ?: '—'); ?></dd>
            <dt>utm_id</dt><dd><?php echo esc_html($r->utm_id ?: '—'); ?></dd>
            <dt><?php esc_html_e('Clic Meta (fbclid)', 'staffetta'); ?></dt><dd><?php echo $r->has_fbclid ? esc_html__('sì', 'staffetta') : esc_html__('no', 'staffetta'); ?></dd>
            <dt><?php esc_html_e('Referrer', 'staffetta'); ?></dt><dd><?php echo esc_html($r->referrer ?: '—'); ?></dd>
            <dt><?php esc_html_e('Pagina d’arrivo', 'staffetta'); ?></dt><dd><?php echo esc_html($r->landing ?: '—'); ?></dd>
          </dl>
        </div>

        <?php if ($r->channel === 'server') : ?>
        <div class="stf-dl">
          <h4><?php esc_html_e('Dati di match inviati', 'staffetta'); ?></h4>
          <ul class="stf-keys">
            <?php $present = array_filter(explode(',', (string) $r->match_keys)); ?>
            <?php foreach (Staffetta_Events::MATCH_KEYS as $k => $label) : ?>
              <li class="<?php echo in_array($k, $present, true) ? 'is-on' : 'is-off'; ?>">
                <span aria-hidden="true"><?php echo in_array($k, $present, true) ? '✓' : '–'; ?></span> <?php echo esc_html($label); ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php endif; ?>

        <div class="stf-payload">
          <h4><?php esc_html_e('Payload (dati personali già hashati)', 'staffetta'); ?></h4>
          <pre><?php echo esc_html(wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?></pre>
        </div>

        <?php if (in_array($r->channel, ['server', 'ga4'], true) && in_array($r->status, ['error', 'dry_run', 'retrying'], true) && $r->source !== 'test') : ?>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="stf-resend">
            <?php wp_nonce_field('staffetta_resend'); ?>
            <input type="hidden" name="action" value="staffetta_resend">
            <input type="hidden" name="id" value="<?php echo esc_attr($r->id); ?>">
            <button class="button"><?php esc_html_e('Invia di nuovo ora', 'staffetta'); ?></button>
          </form>
        <?php endif; ?>
      </div>
    </details>
  <?php endforeach; ?>
</div>

<?php if ($pages > 1) : ?>
  <nav class="stf-pager" aria-label="<?php esc_attr_e('Pagine', 'staffetta'); ?>">
    <?php echo wp_kses_post(paginate_links([
      'base'    => add_query_arg('paged', '%#%'),
      'format'  => '',
      'current' => $paged,
      'total'   => $pages,
    ])); ?>
  </nav>
<?php endif; ?>
<?php endif; ?>
