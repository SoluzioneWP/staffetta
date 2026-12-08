<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Lead dai form di Elementor 4 (atomic forms), come in Staffetta 0.9.
 *
 * Nel browser staffetta.js aggiunge al form event_id, _fbp e _fbc e, se l'invio
 * riesce, manda il Lead al Pixel con lo stesso event_id. Qui, sul server,
 * l'evento si prepara dopo i controlli anti-spam e parte solo se la risposta
 * del form è positiva, dopo averla già consegnata al visitatore: Meta non
 * rallenta il form.
 */
class Staffetta_Elementor_Collector
{
  private Staffetta_Settings $settings;

  public function __construct(Staffetta_Settings $settings)
  {
    $this->settings = $settings;
  }

  public static function available(): bool
  {
    return defined('ELEMENTOR_PRO_VERSION');
  }

  public function hooks(): void
  {
    // Ultimo filtro prima delle azioni del form: i controlli sono passati.
    add_filter('elementor_pro/atomic_forms/spam_check', [$this, 'prepare'], PHP_INT_MAX, 2);
  }

  /**
   * @param mixed $spam
   * @param mixed $fields form_fields di Elementor 4: id, type, label, name, value.
   * @return mixed
   */
  public function prepare($spam, $fields)
  {
    if ($spam || ! $this->settings->get('enabled') || ! $this->settings->get('src_elementor')) {
      return $spam;
    }

    $url   = wp_validate_redirect(esc_url_raw(Staffetta_Identity::post('referrer')), home_url('/'));
    $ctx   = Staffetta_Identity::capture_page($url, ['staf_fbp' => Staffetta_Identity::post('staf_fbp'), 'staf_fbc' => Staffetta_Identity::post('staf_fbc')]);
    $id    = Staffetta_Identity::event_id(Staffetta_Identity::post('staf_event_id'));
    $event = Staffetta_Event_Builder::base('Lead', $id !== '' ? $id : wp_generate_uuid4(), self::user_data((array) $fields, $ctx), [], $ctx, $url);
    $ref   = self::form_name();

    ob_start();
    add_action('shutdown', static function () use ($event, $ctx, $ref) {
      self::finish($event, $ctx, $ref);
    }, 0); // prima di wp_ob_end_flush_all

    return $spam;
  }

  private static function finish(array $event, array $ctx, string $ref): void
  {
    $json = json_decode(trim((string) ob_get_contents()), true);
    if (! is_array($json) || empty($json['success'])) {
      return; // il form non è andato a buon fine: niente Lead
    }
    while (ob_get_level() > 0 && ob_end_flush()) {
      continue;
    }
    flush();
    if (function_exists('fastcgi_finish_request')) {
      fastcgi_finish_request();
    }
    Staffetta_Dispatcher::track($event, 'elementor', $ctx, $ref, false);
  }

  /**
   * Email, telefono, nome e cognome dai campi del form, riconosciuti dal tipo
   * o dal nome del campo (nome/name/first, cognome/surname/last).
   */
  public static function user_data(array $fields, array $ctx): array
  {
    $pii = [];
    foreach ($fields as $f) {
      if (! is_array($f) || ! isset($f['value']) || ! is_string($f['value']) || trim($f['value']) === '') {
        continue;
      }
      $type  = (string) ($f['type'] ?? '');
      $name  = strtolower((string) ($f['name'] ?? ($f['id'] ?? '')));
      $value = trim($f['value']);

      if ($type === 'email' && ! isset($pii['email']) && is_email($value)) {
        $pii['email'] = $value;
      } elseif ($type === 'tel' && ! isset($pii['phone'])) {
        $pii['phone'] = $value;
      } elseif ($type === 'text' && ! isset($pii['last_name']) && preg_match('/^(cognome|surname|last)/', $name)) {
        $pii['last_name'] = $value;
      } elseif ($type === 'text' && ! isset($pii['first_name']) && preg_match('/^(nome|name|first)/', $name)) {
        $pii['first_name'] = $value;
      }
    }
    if (isset($pii['phone'])) {
      // Prefisso dal paese della lingua del sito; il paese non va a Meta: è solo una stima.
      $phone        = Staffetta_Identity::norm_phone($pii['phone'], self::site_country());
      $pii['phone'] = $phone !== '' ? '+' . $phone : '';
    }
    return Staffetta_Identity::user_data($pii, $ctx);
  }

  /** Paese del sito dalla lingua (it_IT -> it), per il prefisso del telefono. */
  private static function site_country(): string
  {
    $locale = (string) get_locale();
    return strlen($locale) >= 5 ? strtolower(substr($locale, 3, 2)) : '';
  }

  private static function form_name(): string
  {
    $name = sanitize_text_field(Staffetta_Identity::post('form_name'));
    return $name !== '' ? mb_substr(sprintf(__('Form "%s"', 'staffetta'), $name), 0, 64) : __('Form Elementor', 'staffetta');
  }
}
