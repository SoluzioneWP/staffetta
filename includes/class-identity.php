<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Raccolta e normalizzazione dei dati identificativi (parametri di match Meta).
 * I dati PII (email/telefono) sono sempre restituiti già hashati SHA-256.
 * Le funzioni vanno chiamate durante la richiesta dell'utente (nel collector),
 * non nel job asincrono: cookie/IP/user agent appartengono al cliente.
 */
class SWP_ST_Identity
{
  public static function hash_email(string $email): string
  {
    $email = strtolower(trim($email));
    return $email === '' ? '' : hash('sha256', $email);
  }

  public static function hash_phone(string $phone): string
  {
    // Normalizza a sole cifre (E.164 senza "+").
    $digits = preg_replace('/\D/', '', $phone);
    return ($digits === null || $digits === '') ? '' : hash('sha256', $digits);
  }

  public static function client_ip(): string
  {
    $candidates = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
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

  public static function fbp(): string
  {
    return isset($_COOKIE['_fbp']) ? sanitize_text_field(wp_unslash($_COOKIE['_fbp'])) : '';
  }

  public static function fbc(): string
  {
    if (! empty($_COOKIE['_fbc'])) {
      return sanitize_text_field(wp_unslash($_COOKIE['_fbc']));
    }
    // Ricostruisce fbc da fbclid, se presente in URL.
    if (! empty($_GET['fbclid'])) {
      $fbclid = sanitize_text_field(wp_unslash($_GET['fbclid']));
      return 'fb.1.' . (time() * 1000) . '.' . $fbclid;
    }
    return '';
  }
}
