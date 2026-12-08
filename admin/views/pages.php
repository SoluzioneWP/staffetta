<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * @var int   $days
 * @var array $data pages, events, total
 */
$events = $data['events'];
?>
<div class="stf-toolbar"><?php Staffetta_Admin::period_picker('pages', $days); ?></div>

<section class="stf-card">
  <div class="stf-card__head">
    <h2><?php esc_html_e('Eventi per pagina', 'staffetta'); ?></h2>
    <span class="stf-muted"><?php echo esc_html(sprintf(_n('%s pagina', '%s pagine', (int) $data['total'], 'staffetta'), number_format_i18n((int) $data['total']))); ?></span>
  </div>
  <p class="stf-hint"><?php esc_html_e('Su quali pagine nascono gli eventi mandati dal server: visite, contatti dai form, acquisti. Tra parentesi quelli che Meta ha rifiutato.', 'staffetta'); ?></p>
  <?php if (! $data['pages']) : ?>
    <p class="stf-muted"><?php esc_html_e('Nessun evento nel periodo.', 'staffetta'); ?></p>
  <?php else : ?>
  <div class="stf-scroll">
  <table class="stf-table">
    <thead><tr>
      <th><?php esc_html_e('Pagina', 'staffetta'); ?></th>
      <?php foreach ($events as $e) : ?><th class="num"><?php echo esc_html($e); ?></th><?php endforeach; ?>
      <th class="num"><?php esc_html_e('Ultimo evento', 'staffetta'); ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($data['pages'] as $path => $p) : ?>
      <tr>
        <td><a href="<?php echo esc_url(home_url($path)); ?>" target="_blank" rel="noopener"><?php echo esc_html($path); ?></a></td>
        <?php foreach ($events as $e) : ?>
          <td class="num"><?php echo Staffetta_Admin::count_cell($p['events'][$e] ?? null); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
        <?php endforeach; ?>
        <td class="num"><small><?php echo esc_html($p['last_at'] ? mysql2date('d/m/Y H:i', $p['last_at']) : '—'); ?></small></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if ($data['total'] > count($data['pages'])) : ?>
    <p class="description"><?php echo esc_html(sprintf(__('Mostrate le prime %1$s pagine su %2$s.', 'staffetta'), number_format_i18n(count($data['pages'])), number_format_i18n((int) $data['total']))); ?></p>
  <?php endif; ?>
  <?php endif; ?>
</section>
