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
      <?php foreach (array_keys(Staffetta_Events::CHANNELS) as $ch) : ?>
        <option value="<?php echo esc_attr($ch); ?>" <?php selected($filters['channel'], $ch); ?>><?php echo esc_html(Staffetta_Admin::channel_label($ch, true)); ?></option>
      <?php endforeach; ?>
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

<p class="stf-count"><?php echo esc_html(sprintf(_n('%s invio', '%s invii', $total, 'staffetta'), number_format_i18n($total))); ?> · <?php esc_html_e('gli invii della stessa azione (Meta e GA4, server e browser) sono raggruppati in una riga', 'staffetta'); ?></p>

<?php if (! $rows) : ?>
  <div class="stf-card stf-empty"><p><?php esc_html_e('Nessun evento con questi filtri.', 'staffetta'); ?></p></div>
<?php else :
  [$group_of, $groups] = Staffetta_Events::groups($rows);
  $shown = [];
  ?>
<div class="stf-log">
  <div class="stf-log__head" aria-hidden="true">
    <span><?php esc_html_e('Quando', 'staffetta'); ?></span>
    <span><?php esc_html_e('Evento', 'staffetta'); ?></span>
    <span><?php esc_html_e('Sorgente', 'staffetta'); ?></span>
    <span><?php esc_html_e('Campagna', 'staffetta'); ?></span>
    <span class="stf-log__value"><?php esc_html_e('Valore', 'staffetta'); ?></span>
    <span><?php esc_html_e('Dove è partito', 'staffetta'); ?></span>
  </div>
  <?php foreach ($rows as $r) :
    $key = $group_of[(int) $r->id];
    if (isset($shown[$key])) {
      continue; // stessa azione già mostrata sopra
    }
    $shown[$key] = true;
    $group       = $groups[$key];
    $by_channel  = [];
    foreach ($group as $g) {
      $by_channel[$g->channel] ??= $g;
    }
    $first   = $group[0];
    $meta    = $by_channel['server'] ?? null;
    $names   = array_values(array_unique(array_map(static fn($g) => $g->event_name, $group)));
    $refs    = array_values(array_filter(array_unique(array_map(static fn($g) => $g->object_ref, $group))));
    $with    = array_values(array_filter($group, static fn($g) => $g->utm_campaign !== '' || (int) $g->has_fbclid === 1)) ?: [$first];
    $errors  = array_filter($group, static fn($g) => $g->status === 'error');
    $is_open = in_array($open_id, array_map(static fn($g) => (int) $g->id, $group), true);
    ?>
    <details class="stf-log__item<?php echo $errors ? ' stf-log__item--error' : ''; ?>" <?php echo $is_open ? 'open' : ''; ?>>
      <summary>
        <span class="stf-log__time"><?php echo esc_html(Staffetta_Admin::local_time($first->created_at, 'd/m H:i:s')); ?></span>
        <span class="stf-log__event"><strong><?php echo esc_html(implode(' / ', $names)); ?></strong> <small><?php echo esc_html(implode(', ', $refs)); ?></small></span>
        <span class="stf-log__source"><?php echo esc_html(Staffetta_Events::SOURCES[$first->source] ?? ($first->source ?: '—')); ?></span>
        <span class="stf-log__campaign"><?php echo esc_html(Staffetta_Admin::campaign_label($with[0])); ?></span>
        <span class="stf-log__value"><?php echo esc_html(Staffetta_Admin::money($first->value, $first->currency)); ?></span>
        <span class="stf-dest">
          <?php foreach (array_keys(Staffetta_Events::CHANNELS) as $ch) :
            $g    = $by_channel[$ch] ?? null;
            $miss = $g ? null : Staffetta_Admin::missing($ch, $group);
            $cls  = $g ? $g->status : $miss[0];
            $icon = $g ? (['sent' => '✓', 'browser' => '↗', 'unconfirmed' => '?', 'error' => '✕', 'retrying' => '↻', 'queued' => '…', 'dry_run' => '○', 'no_consent' => '⦸'][$g->status] ?? '•')
              : (['implied' => '↗', 'na' => '·', 'off' => '○', 'none' => '–'][$miss[0]]); ?>
            <span class="stf-dest__chip stf-dest__chip--<?php echo esc_attr($cls); ?>"
              title="<?php echo esc_attr(Staffetta_Admin::channel_label($ch, true) . ': ' . ($g ? Staffetta_Admin::status_label($g->status, $ch) . ' · ' . Staffetta_Admin::response_label($g) : $miss[1])); ?>">
              <?php echo esc_html(Staffetta_Admin::channel_label($ch)); ?>
              <b aria-hidden="true"><?php echo esc_html($icon); ?></b>
            </span>
          <?php endforeach; ?>
        </span>
      </summary>

      <div class="stf-log__body">
        <div class="stf-dest-table">
          <h4><?php esc_html_e('Dove è partito e cosa ha risposto', 'staffetta'); ?></h4>
          <table class="widefat striped">
            <thead>
              <tr>
                <th><?php esc_html_e('Destinazione', 'staffetta'); ?></th>
                <th><?php esc_html_e('Evento', 'staffetta'); ?></th>
                <th><?php esc_html_e('Esito', 'staffetta'); ?></th>
                <th><?php esc_html_e('Risposta', 'staffetta'); ?></th>
                <th><?php esc_html_e('Quando', 'staffetta'); ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach (Staffetta_Events::CHANNELS as $ch => $c) :
                $rows_ch = array_values(array_filter($group, static fn($g) => $g->channel === $ch));
                if (! $rows_ch) :
                  [$state, $why] = Staffetta_Admin::missing($ch, $group);
                  $labels        = ['implied' => __('Partito dal browser', 'staffetta'), 'na' => __('Non previsto', 'staffetta'), 'off' => __('Spento', 'staffetta'), 'none' => __('Non partito', 'staffetta')]; ?>
                  <tr class="stf-dest-table__none stf-dest-table__none--<?php echo esc_attr($state); ?>">
                    <td><?php echo esc_html(Staffetta_Admin::channel_label($ch, true)); ?></td>
                    <td><?php echo esc_html($state === 'implied' ? (str_starts_with($ch, 'ga4') ? 'page_view' : 'PageView') : '—'); ?></td>
                    <td><span class="stf-badge stf-badge--<?php echo esc_attr($state === 'implied' ? 'browser' : 'muted'); ?>"><span aria-hidden="true"><?php echo esc_html(['implied' => '↗', 'na' => '·', 'off' => '○', 'none' => '–'][$state]); ?></span> <?php echo esc_html($labels[$state]); ?></span></td>
                    <td colspan="3"><?php echo esc_html($why); ?></td>
                  </tr>
                <?php endif;
                foreach ($rows_ch as $g) : ?>
                  <tr>
                    <td><strong><?php echo esc_html(Staffetta_Admin::channel_label($ch, true)); ?></strong></td>
                    <td><?php echo esc_html($g->event_name); ?></td>
                    <td><?php echo Staffetta_Admin::status_badge($g->status, $ch); // phpcs:ignore ?></td>
                    <td class="<?php echo $g->status === 'error' ? 'stf-error-text' : ''; ?>">
                      <?php echo esc_html(Staffetta_Admin::response_label($g)); ?>
                      <?php if ($g->fbtrace_id) : ?><br><small>fbtrace_id <code><?php echo esc_html($g->fbtrace_id); ?></code></small><?php endif; ?>
                      <?php if ((int) $g->attempts > 1) : ?><br><small><?php echo esc_html(sprintf(__('%d tentativi', 'staffetta'), (int) $g->attempts)); ?></small><?php endif; ?>
                    </td>
                    <td><?php echo esc_html(Staffetta_Admin::local_time($g->sent_at ?: $g->created_at, 'd/m H:i:s')); ?></td>
                    <td>
                      <?php if (in_array($ch, ['server', 'ga4'], true) && in_array($g->status, ['error', 'dry_run', 'retrying'], true) && $g->source !== 'test') : ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="stf-resend">
                          <?php wp_nonce_field('staffetta_resend'); ?>
                          <input type="hidden" name="action" value="staffetta_resend">
                          <input type="hidden" name="id" value="<?php echo esc_attr($g->id); ?>">
                          <button class="button button-small"><?php esc_html_e('Invia di nuovo', 'staffetta'); ?></button>
                        </form>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach;
              endforeach; ?>
            </tbody>
          </table>
          <p class="description">
            <?php esc_html_e('Meta · server risponde con events_received; GA4 · server (Measurement Protocol) accetta la richiesta senza dire se l’evento è valido: per controllarlo usa “Prova GA4”. Pixel e gtag partono dal browser del visitatore, quindi qui non arriva nessuna risposta: si vedono in Events Manager → Test Events e in GA4 → DebugView.', 'staffetta'); ?>
          </p>
        </div>

        <div class="stf-dl">
          <h4><?php esc_html_e('Provenienza', 'staffetta'); ?></h4>
          <?php $a = $with[0]; ?>
          <dl>
            <dt>utm_source</dt><dd><?php echo esc_html($a->utm_source ?: '—'); ?></dd>
            <dt>utm_medium</dt><dd><?php echo esc_html($a->utm_medium ?: '—'); ?></dd>
            <dt>utm_campaign</dt><dd><?php echo esc_html($a->utm_campaign ?: '—'); ?></dd>
            <dt>utm_content</dt><dd><?php echo esc_html($a->utm_content ?: '—'); ?></dd>
            <dt>utm_term</dt><dd><?php echo esc_html($a->utm_term ?: '—'); ?></dd>
            <dt>utm_id</dt><dd><?php echo esc_html($a->utm_id ?: '—'); ?></dd>
            <dt><?php esc_html_e('Clic Meta (fbclid)', 'staffetta'); ?></dt><dd><?php echo $a->has_fbclid ? esc_html__('sì', 'staffetta') : esc_html__('no', 'staffetta'); ?></dd>
            <dt><?php esc_html_e('Referrer', 'staffetta'); ?></dt><dd><?php echo esc_html($a->referrer ?: '—'); ?></dd>
            <dt><?php esc_html_e('Pagina d’arrivo', 'staffetta'); ?></dt><dd><?php echo esc_html($a->landing ?: '—'); ?></dd>
          </dl>
        </div>

        <?php if ($meta) : ?>
        <div class="stf-dl">
          <h4><?php esc_html_e('Dati di match inviati a Meta', 'staffetta'); ?></h4>
          <ul class="stf-keys">
            <?php $present = array_filter(explode(',', (string) $meta->match_keys)); ?>
            <?php foreach (Staffetta_Events::MATCH_KEYS as $k => $label) : ?>
              <li class="<?php echo in_array($k, $present, true) ? 'is-on' : 'is-off'; ?>">
                <span aria-hidden="true"><?php echo in_array($k, $present, true) ? '✓' : '–'; ?></span> <?php echo esc_html($label); ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php endif; ?>

        <div class="stf-payload">
          <h4><?php esc_html_e('Dati inviati (dati personali già hashati)', 'staffetta'); ?></h4>
          <?php foreach ($group as $g) : ?>
            <details class="stf-payload__item">
              <summary><?php echo esc_html(Staffetta_Admin::channel_label($g->channel, true) . ' · ' . $g->event_name); ?> <code><?php echo esc_html($g->event_id); ?></code></summary>
              <pre><?php echo esc_html(wp_json_encode(json_decode((string) $g->payload, true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?></pre>
            </details>
          <?php endforeach; ?>
        </div>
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
