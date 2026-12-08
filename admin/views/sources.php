<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * @var int   $days
 * @var array $data groups, events, totals, total
 */
$events  = $data['events'];
$has_pv  = in_array('PageView', $events, true);
$goals   = array_values(array_intersect(['Purchase', 'Lead', 'CompleteRegistration'], $events));
$n       = static fn(array $g, string $e) => isset($g['events'][$e]) ? (int) $g['events'][$e]->ok : 0;
$dash    = '<span class="stf-muted">–</span>';
?>
<div class="stf-toolbar"><?php Staffetta_Admin::period_picker('sources', $days); ?></div>

<section class="stf-card">
  <div class="stf-card__head">
    <h2><?php esc_html_e('Provenienza degli eventi (UTM)', 'staffetta'); ?></h2>
    <span class="stf-muted"><?php echo esc_html(sprintf(_n('%s combinazione', '%s combinazioni', (int) $data['total'], 'staffetta'), number_format_i18n((int) $data['total']))); ?></span>
  </div>
  <p class="stf-hint"><?php esc_html_e('Da quale campagna arrivano visite, contatti e acquisti. Gli UTM vengono dall’indirizzo della pagina o, se mancano, dall’ultima campagna con cui il visitatore è arrivato sul sito. Prima chi porta più conversioni.', 'staffetta'); ?></p>
  <?php if (! $data['groups']) : ?>
    <p class="stf-muted"><?php esc_html_e('Nessun evento nel periodo.', 'staffetta'); ?></p>
  <?php else : ?>
  <div class="stf-scroll">
  <table class="stf-table">
    <thead><tr>
      <th><?php esc_html_e('Fonte', 'staffetta'); ?></th>
      <th><?php esc_html_e('Mezzo', 'staffetta'); ?></th>
      <th><?php esc_html_e('Campagna', 'staffetta'); ?></th>
      <th><?php esc_html_e('Contenuto', 'staffetta'); ?></th>
      <th><?php esc_html_e('Termine', 'staffetta'); ?></th>
      <?php foreach ($events as $e) : ?><th class="num"><?php echo esc_html($e); ?></th><?php endforeach; ?>
      <?php foreach ($has_pv ? $goals : [] as $goal) : ?>
        <th class="num" title="<?php echo esc_attr(sprintf(__('%s diviso PageView con gli stessi UTM', 'staffetta'), $goal)); ?>"><?php echo esc_html($goal . ' / PageView'); ?></th>
      <?php endforeach; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($data['groups'] as $g) : ?>
      <tr>
        <?php foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $c) : ?>
          <td><?php echo $g['utm']->$c !== '' ? esc_html($g['utm']->$c) : $dash; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
        <?php endforeach; ?>
        <?php foreach ($events as $e) : ?>
          <td class="num"><?php echo Staffetta_Admin::count_cell($g['events'][$e] ?? null); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
        <?php endforeach; ?>
        <?php foreach ($has_pv ? $goals : [] as $goal) : ?>
          <td class="num"><?php echo $n($g, 'PageView') ? esc_html(number_format_i18n(100 * $n($g, $goal) / $n($g, 'PageView'), 1) . '%') : $dash; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
        <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr>
      <th colspan="5"><?php esc_html_e('Totale', 'staffetta'); ?></th>
      <?php foreach ($events as $e) : ?><th class="num"><?php echo esc_html(number_format_i18n((int) ($data['totals'][$e] ?? 0))); ?></th><?php endforeach; ?>
      <?php foreach ($has_pv ? $goals : [] as $goal) : ?>
        <th class="num"><?php echo ! empty($data['totals']['PageView']) ? esc_html(number_format_i18n(100 * ($data['totals'][$goal] ?? 0) / $data['totals']['PageView'], 1) . '%') : $dash; // phpcs:ignore ?></th>
      <?php endforeach; ?>
    </tr></tfoot>
  </table>
  </div>
  <?php if ($data['total'] > count($data['groups'])) : ?>
    <p class="description"><?php echo esc_html(sprintf(__('Mostrate le prime %1$s righe su %2$s.', 'staffetta'), number_format_i18n(count($data['groups'])), number_format_i18n((int) $data['total']))); ?></p>
  <?php endif; ?>
  <?php endif; ?>
</section>
