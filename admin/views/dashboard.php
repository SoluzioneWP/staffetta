<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * @var int   $days
 * @var array $stats
 * @var array $recent
 */
$st        = $stats['by_status'];
$count     = static fn(string $k) => isset($st[$k]) ? (int) $st[$k]->n : 0;
$total     = array_sum(array_map(static fn($r) => (int) $r->n, $st));
$ok        = $count('sent') + $count('browser') + $count('unconfirmed');
$errors    = $count('error');
$waiting   = $count('queued') + $count('retrying');
$attempted = $count('sent') + $errors;
$rate      = $attempted > 0 ? round($count('sent') / $attempted * 100) : null;
$revenue   = $stats['revenue'];

$periods = [1 => __('24 ore', 'staffetta'), 7 => __('7 giorni', 'staffetta'), 30 => __('30 giorni', 'staffetta'), 90 => __('90 giorni', 'staffetta'), 365 => __('12 mesi', 'staffetta')];
?>
<div class="stf-toolbar">
  <div class="stf-segmented" role="group" aria-label="<?php esc_attr_e('Periodo', 'staffetta'); ?>">
    <?php foreach ($periods as $d => $label) : ?>
      <a class="<?php echo $d === $days ? 'is-active' : ''; ?>" href="<?php echo esc_url(Staffetta_Admin::url('dashboard', ['days' => $d])); ?>"><?php echo esc_html($label); ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($total === 0) : ?>
  <div class="stf-card stf-empty">
    <h2><?php esc_html_e('Ancora nessun evento in questo periodo', 'staffetta'); ?></h2>
    <p><?php esc_html_e('Gli eventi compaiono qui appena arriva una visita, un contatto da un form, un acquisto o un’iscrizione. Per provare il collegamento con Meta usa “Invia evento di test” nelle impostazioni.', 'staffetta'); ?></p>
    <a class="button button-primary" href="<?php echo esc_url(Staffetta_Admin::url('settings')); ?>#stf-test"><?php esc_html_e('Vai al test', 'staffetta'); ?></a>
  </div>
<?php else : ?>

<section class="stf-kpis" aria-label="<?php esc_attr_e('Riepilogo', 'staffetta'); ?>">
  <div class="stf-kpi">
    <span class="stf-kpi__label"><?php esc_html_e('Eventi registrati', 'staffetta'); ?></span>
    <span class="stf-kpi__value"><?php echo esc_html(number_format_i18n($total)); ?></span>
    <span class="stf-kpi__sub"><?php echo esc_html(sprintf(__('%s dal server, %s dal browser', 'staffetta'), number_format_i18n($total - $count('browser') - $count('unconfirmed')), number_format_i18n($count('browser') + $count('unconfirmed')))); ?></span>
  </div>
  <div class="stf-kpi">
    <span class="stf-kpi__label"><?php esc_html_e('Ricevuti da Meta (server)', 'staffetta'); ?></span>
    <span class="stf-kpi__value"><?php echo $rate === null ? '—' : esc_html($rate . '%'); ?></span>
    <span class="stf-kpi__sub"><?php echo esc_html(sprintf(__('%1$s ok su %2$s inviati', 'staffetta'), number_format_i18n($count('sent')), number_format_i18n($attempted))); ?></span>
  </div>
  <div class="stf-kpi<?php echo $errors ? ' stf-kpi--alert' : ''; ?>">
    <span class="stf-kpi__label"><?php esc_html_e('Errori', 'staffetta'); ?></span>
    <span class="stf-kpi__value"><?php echo esc_html(number_format_i18n($errors)); ?></span>
    <span class="stf-kpi__sub">
      <?php if ($errors) : ?>
        <a href="<?php echo esc_url(Staffetta_Admin::url('events', ['status' => 'error', 'days' => $days])); ?>"><?php esc_html_e('Vedi gli errori', 'staffetta'); ?></a>
      <?php else : ?>
        <?php echo esc_html(sprintf(__('%s in coda o in nuovo tentativo', 'staffetta'), number_format_i18n($waiting))); ?>
      <?php endif; ?>
    </span>
  </div>
  <div class="stf-kpi">
    <span class="stf-kpi__label"><?php esc_html_e('Valore acquisti inviati', 'staffetta'); ?></span>
    <span class="stf-kpi__value"><?php echo esc_html(Staffetta_Admin::money($revenue->v ?? 0, (string) ($revenue->c ?? ''))); ?></span>
    <span class="stf-kpi__sub"><?php echo esc_html(sprintf(_n('%s acquisto', '%s acquisti', (int) ($revenue->n ?? 0), 'staffetta'), number_format_i18n((int) ($revenue->n ?? 0)))); ?></span>
  </div>
  <?php if ($count('no_consent') || $count('dry_run')) : ?>
  <div class="stf-kpi">
    <span class="stf-kpi__label"><?php esc_html_e('Non inviati', 'staffetta'); ?></span>
    <span class="stf-kpi__value"><?php echo esc_html(number_format_i18n($count('no_consent') + $count('dry_run'))); ?></span>
    <span class="stf-kpi__sub"><?php echo esc_html(sprintf(__('%1$s senza consenso, %2$s dry-run', 'staffetta'), number_format_i18n($count('no_consent')), number_format_i18n($count('dry_run')))); ?></span>
  </div>
  <?php endif; ?>
</section>

<?php
// Grafico giornaliero: ricevuti vs errori.
$series = [];
$max    = 1;
$span   = min($days, 90);
for ($i = $span - 1; $i >= 0; $i--) {
  $d        = gmdate('Y-m-d', time() - $i * DAY_IN_SECONDS);
  $r        = $stats['daily'][$d] ?? null;
  $series[] = ['d' => $d, 'ok' => $r ? (int) $r->ok : 0, 'err' => $r ? (int) $r->err : 0, 'other' => $r ? (int) $r->other : 0];
  $max      = max($max, $r ? (int) $r->ok + (int) $r->err + (int) $r->other : 0);
}
?>
<?php if ($days > 1) : ?>
<section class="stf-card">
  <div class="stf-card__head">
    <h2><?php esc_html_e('Eventi al giorno', 'staffetta'); ?></h2>
    <ul class="stf-legend">
      <li><span class="stf-swatch stf-swatch--ok"></span><?php esc_html_e('Arrivati a Meta', 'staffetta'); ?></li>
      <li><span class="stf-swatch stf-swatch--err"></span><?php esc_html_e('Errore', 'staffetta'); ?></li>
      <li><span class="stf-swatch stf-swatch--other"></span><?php esc_html_e('Altro (coda, dry-run, senza consenso)', 'staffetta'); ?></li>
    </ul>
  </div>
  <div class="stf-chart" role="img" aria-label="<?php esc_attr_e('Eventi al giorno nel periodo', 'staffetta'); ?>">
    <div class="stf-chart__max"><?php echo esc_html(number_format_i18n($max)); ?></div>
    <div class="stf-chart__bars">
      <?php foreach ($series as $p) :
        $tip = sprintf('%s — %s: %d · %s: %d · %s: %d', wp_date('j M', strtotime($p['d'])), __('arrivati', 'staffetta'), $p['ok'], __('errori', 'staffetta'), $p['err'], __('altro', 'staffetta'), $p['other']);
        ?>
        <div class="stf-chart__col" tabindex="0" data-tip="<?php echo esc_attr($tip); ?>" aria-label="<?php echo esc_attr($tip); ?>">
          <?php if ($p['other']) : ?><span class="stf-seg stf-seg--other" style="height:<?php echo esc_attr(round($p['other'] / $max * 100, 2)); ?>%"></span><?php endif; ?>
          <?php if ($p['err']) : ?><span class="stf-seg stf-seg--err" style="height:<?php echo esc_attr(round($p['err'] / $max * 100, 2)); ?>%"></span><?php endif; ?>
          <?php if ($p['ok']) : ?><span class="stf-seg stf-seg--ok" style="height:<?php echo esc_attr(round($p['ok'] / $max * 100, 2)); ?>%"></span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="stf-chart__axis">
      <span><?php echo esc_html(wp_date('j M', strtotime($series[0]['d']))); ?></span>
      <span><?php echo esc_html(wp_date('j M', strtotime(end($series)['d']))); ?></span>
    </div>
  </div>
</section>
<?php endif; ?>

<div class="stf-grid">
  <section class="stf-card">
    <h2><?php esc_html_e('Quali eventi partono', 'staffetta'); ?></h2>
    <?php
    $max_e = max(1, ...array_map(static fn($r) => (int) $r->n, $stats['by_event'] ?: [(object) ['n' => 1]]));
    ?>
    <ul class="stf-bars">
      <?php foreach ($stats['by_event'] as $r) : ?>
        <li>
          <a class="stf-bars__label" href="<?php echo esc_url(Staffetta_Admin::url('events', ['event_name' => $r->event_name, 'channel' => $r->channel, 'days' => $days])); ?>">
            <?php echo esc_html($r->event_name); ?> <small><?php echo esc_html(Staffetta_Admin::channel_label($r->channel)); ?></small>
          </a>
          <span class="stf-bars__track"><span class="stf-bars__fill" style="width:<?php echo esc_attr(round($r->n / $max_e * 100, 2)); ?>%"></span></span>
          <span class="stf-bars__value"><?php echo esc_html(number_format_i18n((int) $r->n)); ?> <small><?php echo esc_html(sprintf(__('%s ok', 'staffetta'), number_format_i18n((int) $r->ok))); ?></small></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="stf-card">
    <h2><?php esc_html_e('Da dove arrivano', 'staffetta'); ?></h2>
    <h3 class="stf-sub"><?php esc_html_e('Sorgente', 'staffetta'); ?></h3>
    <?php $max_s = max(1, ...array_map(static fn($r) => (int) $r->n, $stats['by_source'] ?: [(object) ['n' => 1]])); ?>
    <ul class="stf-bars">
      <?php foreach ($stats['by_source'] as $r) : ?>
        <li>
          <a class="stf-bars__label" href="<?php echo esc_url(Staffetta_Admin::url('events', ['source' => $r->source, 'channel' => $r->channel, 'days' => $days])); ?>"><?php echo esc_html(Staffetta_Admin::source_label($r->source, $r->channel)); ?></a>
          <span class="stf-bars__track"><span class="stf-bars__fill" style="width:<?php echo esc_attr(round($r->n / $max_s * 100, 2)); ?>%"></span></span>
          <span class="stf-bars__value"><?php echo esc_html(number_format_i18n((int) $r->n)); ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
    <h3 class="stf-sub"><?php esc_html_e('Traffico (eventi server)', 'staffetta'); ?></h3>
    <?php $max_t = max(1, ...array_map(static fn($r) => (int) $r->n, $stats['by_traffic'] ?: [(object) ['n' => 1]])); ?>
    <ul class="stf-bars">
      <?php foreach ($stats['by_traffic'] as $r) : ?>
        <li>
          <span class="stf-bars__label"><?php echo esc_html($r->traffic); ?></span>
          <span class="stf-bars__track"><span class="stf-bars__fill" style="width:<?php echo esc_attr(round($r->n / $max_t * 100, 2)); ?>%"></span></span>
          <span class="stf-bars__value"><?php echo esc_html(number_format_i18n((int) $r->n)); ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>

<section class="stf-card">
  <h2><?php esc_html_e('Campagne che hanno generato gli eventi', 'staffetta'); ?></h2>
  <p class="stf-hint"><?php esc_html_e('Ultimo tocco: la campagna (utm) o il clic su un annuncio Meta (fbclid) con cui il cliente è arrivato sul sito prima della conversione. Le visite (PageView) sono escluse: le trovi in Provenienza.', 'staffetta'); ?></p>
  <table class="stf-table">
    <thead>
      <tr>
        <th><?php esc_html_e('Campagna', 'staffetta'); ?></th>
        <th><?php esc_html_e('Sorgente / mezzo', 'staffetta'); ?></th>
        <th class="num"><?php esc_html_e('Eventi', 'staffetta'); ?></th>
        <th class="num"><?php esc_html_e('Lead', 'staffetta'); ?></th>
        <th class="num"><?php esc_html_e('Acquisti', 'staffetta'); ?></th>
        <th class="num"><?php esc_html_e('Valore', 'staffetta'); ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($stats['campaigns'] as $c) :
        $label = $c->utm_campaign !== '' ? $c->utm_campaign : ((int) $c->fbclid ? __('Annuncio Meta (senza utm)', 'staffetta') : __('Nessuna campagna', 'staffetta'));
        ?>
        <tr>
          <td><a href="<?php echo esc_url(Staffetta_Admin::url('events', ['campaign' => $c->utm_campaign !== '' ? $c->utm_campaign : '__none', 'days' => $days])); ?>"><?php echo esc_html($label); ?></a>
            <?php if ((int) $c->fbclid) : ?><span class="stf-tag">fbclid</span><?php endif; ?></td>
          <td><?php echo esc_html(trim($c->utm_source . ($c->utm_medium !== '' ? ' / ' . $c->utm_medium : '')) ?: '—'); ?></td>
          <td class="num"><?php echo esc_html(number_format_i18n((int) $c->n)); ?></td>
          <td class="num"><?php echo esc_html(number_format_i18n((int) $c->leads)); ?></td>
          <td class="num"><?php echo esc_html(number_format_i18n((int) $c->purchases)); ?></td>
          <td class="num"><?php echo esc_html(Staffetta_Admin::money($c->revenue, (string) $c->currency)); ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<div class="stf-grid">
  <section class="stf-card">
    <h2><?php esc_html_e('Qualità del match', 'staffetta'); ?></h2>
    <p class="stf-hint"><?php echo esc_html(sprintf(__('Quanti eventi server portano ciascun dato (su %s). Più dati, più conversioni Meta riesce ad attribuire.', 'staffetta'), number_format_i18n($stats['coverage_of']))); ?></p>
    <ul class="stf-bars stf-bars--pct">
      <?php foreach (Staffetta_Events::MATCH_KEYS as $k => $label) :
        $pct = $stats['coverage_of'] ? round($stats['coverage'][$k] / $stats['coverage_of'] * 100) : 0;
        ?>
        <li>
          <span class="stf-bars__label"><?php echo esc_html($label); ?></span>
          <span class="stf-bars__track"><span class="stf-bars__fill" style="width:<?php echo esc_attr($pct); ?>%"></span></span>
          <span class="stf-bars__value"><?php echo esc_html($pct . '%'); ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="stf-card">
    <h2><?php esc_html_e('Errori più frequenti', 'staffetta'); ?></h2>
    <?php if (! $stats['errors']) : ?>
      <p class="stf-ok-line"><span aria-hidden="true">✓</span> <?php esc_html_e('Nessun errore nel periodo.', 'staffetta'); ?></p>
    <?php else : ?>
      <ul class="stf-errors">
        <?php foreach ($stats['errors'] as $e) : ?>
          <li>
            <strong><?php echo esc_html(number_format_i18n((int) $e->n)); ?>×</strong>
            <span><?php echo esc_html($e->error_message ?: __('Errore sconosciuto', 'staffetta')); ?></span>
            <small><?php echo esc_html(sprintf(__('ultimo: %s', 'staffetta'), Staffetta_Admin::local_time($e->last))); ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<section class="stf-card">
  <div class="stf-card__head">
    <h2><?php esc_html_e('Ultimi eventi', 'staffetta'); ?></h2>
    <a href="<?php echo esc_url(Staffetta_Admin::url('events')); ?>"><?php esc_html_e('Registro completo →', 'staffetta'); ?></a>
  </div>
  <table class="stf-table">
    <thead>
      <tr>
        <th><?php esc_html_e('Quando', 'staffetta'); ?></th>
        <th><?php esc_html_e('Evento', 'staffetta'); ?></th>
        <th><?php esc_html_e('Sorgente', 'staffetta'); ?></th>
        <th><?php esc_html_e('Campagna', 'staffetta'); ?></th>
        <th><?php esc_html_e('Esito', 'staffetta'); ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($recent as $r) : ?>
        <tr>
          <td><?php echo esc_html(Staffetta_Admin::local_time($r->created_at)); ?></td>
          <td><strong><?php echo esc_html($r->event_name); ?></strong> <small><?php echo esc_html($r->object_ref); ?></small></td>
          <td><?php echo esc_html(Staffetta_Admin::source_label($r->source, $r->channel)); ?></td>
          <td><?php echo esc_html(Staffetta_Admin::campaign_label($r)); ?></td>
          <td><?php echo Staffetta_Admin::status_badge($r->status, $r->channel); // phpcs:ignore -- già escapato ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php endif; ?>
