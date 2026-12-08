<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Contesto del visitatore (IP, browser, cookie Meta, campagna, consenso) e
 * normalizzazione + hashing dei dati personali secondo le regole di Meta.
 *
 * Il contesto va catturato quando il cliente è presente (checkout, pagina di
 * ringraziamento), mai in un webhook o nell'admin: lì IP e browser sarebbero
 * del gateway o dell'amministratore.
 */
class Staffetta_Identity
{
  const ATTR_COOKIE = 'stf_attr';

  // ── Contesto della richiesta ─────────────────────────────────────────────

  public static function capture(): array
  {
    return [
      'ip'      => self::client_ip(),
      'ua'      => self::user_agent(),
      'fbp'     => self::fbp(),
      'fbc'     => self::fbc(),
      'url'     => self::current_url(),
      'attr'    => self::attribution(),
      'consent' => Staffetta_Consent::granted() ? 1 : 0,
      'ts'      => time(),
    ];
  }

  /**
   * True se la richiesta corrente viene (probabilmente) dal browser del cliente.
   */
  public static function is_customer_request(int $customer_id = 0): bool
  {
    if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
      return false;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
      // Le API REST includono i webhook dei gateway: solo se è il cliente loggato.
      return $customer_id > 0 && get_current_user_id() === $customer_id;
    }
    if (is_admin() && ! wp_doing_ajax()) {
      return false;
    }
    if ($customer_id > 0 && is_user_logged_in() && get_current_user_id() !== $customer_id) {
      return false;
    }
    return self::user_agent() !== '';
  }

  public static function client_ip(): string
  {
    $candidates = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
    foreach ($candidates as $key) {
      if (empty($_SERVER[$key])) {
        continue;
      }
      $ip = trim(explode(',', (string) $_SERVER[$key])[0]);
      if (filter_var($ip, FILTER_VALIDATE_IP)) {
        return $ip;
      }
    }
    return '';
  }

  public static function user_agent(): string
  {
    return isset($_SERVER['HTTP_USER_AGENT'])
      ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 512)
      : '';
  }

  public static function current_url(): string
  {
    if (empty($_SERVER['HTTP_HOST']) || empty($_SERVER['REQUEST_URI'])) {
      return '';
    }
    $scheme = is_ssl() ? 'https' : 'http';
    $url    = $scheme . '://' . sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) . wp_unslash($_SERVER['REQUEST_URI']);
    return esc_url_raw(substr($url, 0, 1000));
  }

  public static function fbp(): string
  {
    return isset($_COOKIE['_fbp']) ? sanitize_text_field(wp_unslash($_COOKIE['_fbp'])) : '';
  }

  /**
   * _fbc deve portare l'ora del clic, non quella dell'acquisto: prima il cookie
   * (scritto dal Pixel o da staffetta.js all'arrivo), poi il fbclid salvato
   * nel cookie di attribuzione con il suo orario, infine l'URL corrente.
   */
  public static function fbc(): string
  {
    if (! empty($_COOKIE['_fbc'])) {
      return sanitize_text_field(wp_unslash($_COOKIE['_fbc']));
    }
    $attr = self::attribution();
    if (! empty($attr['fbclid'])) {
      $ts = ! empty($attr['ts']) ? (int) $attr['ts'] : time();
      return 'fb.1.' . ($ts * 1000) . '.' . $attr['fbclid'];
    }
    return '';
  }

  /**
   * Campagna d'origine: cookie scritto da staffetta.js all'arrivo sul sito
   * (funziona anche con la cache di pagina) o, in mancanza, l'URL corrente.
   */
  public static function attribution(): array
  {
    $attr = [];
    if (! empty($_COOKIE[self::ATTR_COOKIE])) {
      $decoded = json_decode(wp_unslash((string) $_COOKIE[self::ATTR_COOKIE]), true);
      if (is_array($decoded)) {
        $attr = $decoded;
      }
    }

    $from_url = [];
    foreach (['source', 'medium', 'campaign', 'content', 'term', 'id'] as $k) {
      if (! empty($_GET['utm_' . $k])) {
        $from_url[$k] = wp_unslash($_GET['utm_' . $k]);
      }
    }
    if (! empty($_GET['fbclid'])) {
      $from_url['fbclid'] = wp_unslash($_GET['fbclid']);
      $from_url['ts']     = time();
    }
    if ($from_url) {
      $attr = $from_url;
    }

    $clean = [];
    foreach (['source', 'medium', 'campaign', 'content', 'term', 'id', 'ref', 'lp'] as $k) {
      if (isset($attr[$k]) && is_scalar($attr[$k]) && $attr[$k] !== '') {
        $clean[$k] = mb_substr(sanitize_text_field((string) $attr[$k]), 0, 150);
      }
    }
    if (! empty($attr['fbclid']) && is_scalar($attr['fbclid'])) {
      $clean['fbclid'] = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $attr['fbclid']);
    }
    if (! empty($attr['ts'])) {
      $clean['ts'] = (int) $attr['ts'];
    }
    return $clean;
  }

  // ── user_data per Meta ───────────────────────────────────────────────────

  /**
   * @param array $pii email, phone, first_name, last_name, city, state, zip, country, external_id
   * @param array $ctx contesto da capture()
   */
  public static function user_data(array $pii, array $ctx): array
  {
    $country = self::country_code((string) ($pii['country'] ?? ''));

    $data = [
      'em'                => self::hash(self::norm_email((string) ($pii['email'] ?? ''))),
      'ph'                => self::hash(self::norm_phone((string) ($pii['phone'] ?? ''), $country)),
      'fn'                => self::hash(self::norm_letters((string) ($pii['first_name'] ?? ''))),
      'ln'                => self::hash(self::norm_letters((string) ($pii['last_name'] ?? ''))),
      'ct'                => self::hash(self::norm_letters((string) ($pii['city'] ?? ''))),
      'st'                => self::hash(self::norm_letters((string) ($pii['state'] ?? ''))),
      'zp'                => self::hash(self::norm_zip((string) ($pii['zip'] ?? ''), $country)),
      'country'           => self::hash($country),
      'external_id'       => self::hash((string) ($pii['external_id'] ?? '')),
      'client_ip_address' => $ctx['ip'] ?? '',
      'client_user_agent' => $ctx['ua'] ?? '',
      'fbc'               => $ctx['fbc'] ?? '',
      'fbp'               => $ctx['fbp'] ?? '',
    ];

    return array_filter($data, static fn($v) => $v !== '' && $v !== null);
  }

  public static function hash(string $value): string
  {
    return $value === '' ? '' : hash('sha256', $value);
  }

  public static function norm_email(string $email): string
  {
    $email = strtolower(trim($email));
    return is_email($email) ? $email : '';
  }

  /** Minuscolo, solo lettere (anche accentate), niente spazi o punteggiatura. */
  public static function norm_letters(string $value): string
  {
    $value = mb_strtolower(trim($value), 'UTF-8');
    return (string) preg_replace('/[^\p{L}\p{M}]/u', '', $value);
  }

  public static function norm_zip(string $zip, string $country): string
  {
    $zip = strtolower((string) preg_replace('/[\s\-]/', '', $zip));
    if ($country === 'us') {
      $zip = substr($zip, 0, 5);
    }
    return $zip;
  }

  /**
   * Telefono in formato internazionale senza "+": aggiunge il prefisso del paese
   * ai numeri nazionali (es. 333 1234567 in Italia -> 393331234567).
   */
  public static function norm_phone(string $phone, string $country): string
  {
    $raw    = trim($phone);
    $digits = (string) preg_replace('/\D/', '', $raw);
    if ($digits === '' || strlen($digits) < 6) {
      return '';
    }
    if (str_starts_with($raw, '+')) {
      return $digits;
    }
    if (str_starts_with($digits, '00')) {
      return substr($digits, 2);
    }
    $cc = self::calling_code($country);
    if ($cc === '') {
      return $digits;
    }
    // Già internazionale senza "+" (es. 39333...): lunghezza oltre quella nazionale.
    if (str_starts_with($digits, $cc) && strlen($digits) >= 11 + (strlen($cc) - 2)) {
      return $digits;
    }
    return $cc . $digits;
  }

  /** Codice ISO 3166 a due lettere, minuscolo. Accetta codici o nomi (IT/EN). */
  public static function country_code(string $country): string
  {
    $country = trim($country);
    if ($country === '') {
      return '';
    }
    if (strlen($country) === 2) {
      return strtolower($country);
    }

    $key = self::norm_letters(remove_accents($country));
    $map = [
      'italy' => 'it', 'italia' => 'it', 'sanmarino' => 'sm', 'vaticancity' => 'va', 'cittadelvaticano' => 'va',
      'switzerland' => 'ch', 'svizzera' => 'ch', 'france' => 'fr', 'francia' => 'fr', 'germany' => 'de',
      'germania' => 'de', 'spain' => 'es', 'spagna' => 'es', 'austria' => 'at', 'unitedkingdom' => 'gb',
      'regnounito' => 'gb', 'unitedstates' => 'us', 'unitedstatesofamerica' => 'us', 'statiuniti' => 'us',
      'belgium' => 'be', 'belgio' => 'be', 'netherlands' => 'nl', 'paesibassi' => 'nl', 'portugal' => 'pt',
      'portogallo' => 'pt', 'ireland' => 'ie', 'irlanda' => 'ie', 'poland' => 'pl', 'polonia' => 'pl',
      'greece' => 'gr', 'grecia' => 'gr', 'romania' => 'ro', 'slovenia' => 'si', 'croatia' => 'hr',
      'croazia' => 'hr', 'malta' => 'mt', 'luxembourg' => 'lu', 'lussemburgo' => 'lu', 'sweden' => 'se',
      'svezia' => 'se', 'denmark' => 'dk', 'danimarca' => 'dk', 'norway' => 'no', 'norvegia' => 'no',
      'finland' => 'fi', 'finlandia' => 'fi', 'czechrepublic' => 'cz', 'czechia' => 'cz', 'repubblicaceca' => 'cz',
      'hungary' => 'hu', 'ungheria' => 'hu', 'albania' => 'al', 'brazil' => 'br', 'brasile' => 'br',
      'argentina' => 'ar', 'canada' => 'ca', 'australia' => 'au',
    ];
    if (isset($map[$key])) {
      return $map[$key];
    }

    if (function_exists('WC') && WC()->countries) {
      foreach (WC()->countries->get_countries() as $code => $name) {
        if (self::norm_letters(remove_accents(html_entity_decode($name))) === $key) {
          return strtolower($code);
        }
      }
    }
    return '';
  }

  public static function calling_code(string $iso2): string
  {
    if ($iso2 === '') {
      return '';
    }
    if (function_exists('WC') && WC()->countries && method_exists(WC()->countries, 'get_country_calling_code')) {
      $code = WC()->countries->get_country_calling_code(strtoupper($iso2));
      if (is_array($code)) {
        $code = $code[0] ?? '';
      }
      $code = (string) preg_replace('/\D/', '', (string) $code);
      if ($code !== '') {
        return $code;
      }
    }
    $map = [
      'it' => '39', 'sm' => '378', 'va' => '39', 'ch' => '41', 'fr' => '33', 'de' => '49', 'es' => '34',
      'at' => '43', 'gb' => '44', 'us' => '1', 'ca' => '1', 'be' => '32', 'nl' => '31', 'pt' => '351',
      'ie' => '353', 'pl' => '48', 'gr' => '30', 'ro' => '40', 'si' => '386', 'hr' => '385', 'mt' => '356',
      'lu' => '352', 'se' => '46', 'dk' => '45', 'no' => '47', 'fi' => '358', 'cz' => '420', 'hu' => '36',
      'al' => '355', 'br' => '55', 'ar' => '54', 'au' => '61',
    ];
    return $map[$iso2] ?? '';
  }
}
