<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Registra gli eventi server, li accoda e li invia alla Meta Conversions API,
 * con nuovi tentativi per gli errori temporanei.
 */
class Staffetta_Dispatcher
{
  const HOOK         = 'staffetta_send';
  const GROUP        = 'staffetta';
  const MAX_ATTEMPTS = 3;

  public static function hooks(): void
  {
    add_action(self::HOOK, [self::class, 'send'], 10, 1);
    // Job ancora in coda dalla versione precedente (SWP Server Track).
    add_action('swp_st_send_meta_capi', [self::class, 'send_legacy'], 10, 1);
  }

  /**
   * Registra un evento server e ne accoda l'invio.
   *
   * @param array  $event  Evento Meta già costruito.
   * @param string $source woocommerce | tutor | elementor | pageview | test
   * @param array  $ctx    Contesto del visitatore (campagna, consenso).
   * @param string $ref    Riferimento leggibile (es. "Ordine #123").
   * @param bool   $async  false = invia subito (la risposta al visitatore è già partita).
   * @return int ID della riga nel registro (0 se non registrato).
   */
  public static function track(array $event, string $source, array $ctx, string $ref = '', bool $async = true): int
  {
    $settings = Staffetta_Plugin::instance()->settings;
    if (! $settings->get('enabled') || ! $settings->get('meta_enabled')) {
      return 0;
    }

    $consent = ! isset($ctx['consent']) || ! empty($ctx['consent']) || ! Staffetta_Consent::required();
    $status  = $consent ? 'queued' : 'no_consent';

    $id = Staffetta_Events::insert(self::row($event, $source, $ctx, $ref, 'server', $status));

    if (! $id || ! $consent) {
      return $id;
    }

    if ($async && function_exists('as_enqueue_async_action')) {
      as_enqueue_async_action(self::HOOK, [$id], self::GROUP);
    } else {
      self::send($id);
    }
    return $id;
  }

  /**
   * Riga del registro a partire da evento + contesto.
   */
  public static function row(array $event, string $source, array $ctx, string $ref, string $channel, string $status): array
  {
    $attr   = $ctx['attr'] ?? [];
    $custom = $event['custom_data'] ?? [];

    return [
      'event_name'   => (string) ($event['event_name'] ?? ''),
      'event_id'     => (string) ($event['event_id'] ?? ''),
      'channel'      => $channel,
      'source'       => $source,
      'object_ref'   => $ref,
      'status'       => $status,
      'value'        => isset($custom['value']) ? (float) $custom['value'] : null,
      'currency'     => isset($custom['currency']) ? substr(strtoupper((string) $custom['currency']), 0, 3) : '',
      'utm_source'   => $attr['source'] ?? '',
      'utm_medium'   => $attr['medium'] ?? '',
      'utm_campaign' => $attr['campaign'] ?? '',
      'utm_content'  => $attr['content'] ?? '',
      'utm_term'     => $attr['term'] ?? '',
      'utm_id'       => $attr['id'] ?? '',
      'has_fbclid'   => (! empty($attr['fbclid']) || ! empty($ctx['fbc'])) ? 1 : 0,
      'has_gclid'    => ! empty($attr['gclid']) ? 1 : 0,
      'referrer'     => $attr['ref'] ?? '',
      'landing'      => $attr['lp'] ?? '',
      'page'         => self::path((string) ($event['event_source_url'] ?? '')),
      'match_keys'   => implode(',', array_keys($event['user_data'] ?? [])),
      'payload'      => wp_json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    ];
  }

  /** Percorso della pagina, senza dominio né query string. */
  public static function path(string $url): string
  {
    if ($url === '') {
      return '';
    }
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    return mb_substr($path !== '' ? $path : '/', 0, 255);
  }

  /**
   * Invia una riga del registro a Meta (eseguito in background).
   */
  public static function send($id): void
  {
    $id  = (int) $id;
    $row = Staffetta_Events::get($id);
    if (! $row || in_array($row->status, ['sent', 'no_consent', 'browser'], true)) {
      return;
    }
    if ($row->channel === Staffetta_GA4::CHANNEL) {
      Staffetta_GA4::send_row($row);
      return;
    }

    $settings = Staffetta_Plugin::instance()->settings;
    $event    = json_decode((string) $row->payload, true);
    if (! is_array($event)) {
      Staffetta_Events::update($id, ['status' => 'error', 'error_message' => 'Payload illeggibile']);
      return;
    }

    if ($settings->get('dry_run') && $row->source !== 'test') {
      Staffetta_Events::update($id, ['status' => 'dry_run', 'error_message' => 'Non inviato: modalità dry-run attiva']);
      return;
    }

    $pixel_id = (string) $settings->get('pixel_id');
    $token    = (string) $settings->get('access_token');
    if ($pixel_id === '' || $token === '') {
      Staffetta_Events::update($id, ['status' => 'error', 'error_message' => 'Pixel ID o access token mancanti']);
      return;
    }

    $body      = ['data' => [$event]];
    $test_code = (string) $settings->get('test_event_code');
    // Durata e "di test" si scrivono insieme all'esito: una query sola.
    $extra = [];
    if ($test_code !== '') {
      $body['test_event_code'] = $test_code;
      $extra['is_test']        = 1;
      $row->is_test            = 1;
    }

    $body = apply_filters('staffetta_meta_payload', $body, $event);
    $body = apply_filters('swp_meta_payload', $body, $event); // compatibilità con la v0.1

    $version  = (string) ($settings->get('api_version') ?: Staffetta_Settings::API_VERSION);
    $url      = sprintf('https://graph.facebook.com/%s/%s/events', rawurlencode($version), rawurlencode($pixel_id));
    $attempts = (int) $row->attempts + 1;

    $start    = microtime(true);
    $response = wp_remote_post($url, [
      'timeout' => 10,
      'headers' => ['Content-Type' => 'application/json'],
      'body'    => wp_json_encode(array_merge($body, ['access_token' => $token])),
    ]);
    $extra['duration_ms'] = (int) round((microtime(true) - $start) * 1000);

    if (is_wp_error($response)) {
      self::fail($row, $attempts, 0, 'Connessione non riuscita: ' . self::mask($response->get_error_message(), $token), '', true, $extra);
      return;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $resp = json_decode((string) wp_remote_retrieve_body($response), true);
    $resp = is_array($resp) ? $resp : [];

    if ($code >= 200 && $code < 300) {
      $update = $extra + [
        'status'          => 'sent',
        'attempts'        => $attempts,
        'http_code'       => $code,
        'events_received' => isset($resp['events_received']) ? (int) $resp['events_received'] : null,
        'fbtrace_id'      => (string) ($resp['fbtrace_id'] ?? ''),
        'error_message'   => ! empty($resp['messages']) ? wp_json_encode($resp['messages']) : null,
        'sent_at'         => gmdate('Y-m-d H:i:s'),
      ];
      // I PageView sono tanti: arrivati a Meta, il payload (IP, browser) non serve più.
      if ($row->event_name === 'PageView') {
        $update['payload'] = null;
      }
      Staffetta_Events::update($id, $update);
      Staffetta_Stats::bump($row, true);
      return;
    }

    $err     = $resp['error'] ?? [];
    $message = trim(($err['error_user_title'] ?? '') . ' ' . ($err['error_user_msg'] ?? ''));
    if ($message === '') {
      $message = (string) ($err['message'] ?? ('Risposta HTTP ' . $code));
    }
    if (! empty($err['code'])) {
      $message .= ' (codice ' . $err['code'] . (! empty($err['error_subcode']) ? '/' . $err['error_subcode'] : '') . ')';
    }

    $retryable = $code >= 500 || $code === 429 || ! empty($err['is_transient']);
    self::fail($row, $attempts, $code, self::mask($message, $token), (string) ($err['fbtrace_id'] ?? ($resp['fbtrace_id'] ?? '')), $retryable, $extra);
  }

  /** Meta a volte ripete il token nel messaggio d'errore quando è malformato. */
  private static function mask(string $message, string $token): string
  {
    return $token !== '' ? str_replace($token, '***', $message) : $message;
  }

  /**
   * @param array $extra Altre colonne da scrivere nella stessa query (es. duration_ms).
   */
  public static function fail(object $row, int $attempts, int $code, string $message, string $trace, bool $retryable, array $extra = []): void
  {
    $id        = (int) $row->id;
    $can_retry = $retryable && $attempts < self::MAX_ATTEMPTS && function_exists('as_schedule_single_action') && $row->event_name !== 'PageView';

    Staffetta_Events::update($id, $extra + [
      'status'        => $can_retry ? 'retrying' : 'error',
      'attempts'      => $attempts,
      'http_code'     => $code ?: null,
      'fbtrace_id'    => $trace,
      'error_message' => $message,
    ]);

    if (! $can_retry) {
      Staffetta_Stats::bump($row, false);
    }

    if ($can_retry) {
      $delay = $attempts === 1 ? 5 * MINUTE_IN_SECONDS : 30 * MINUTE_IN_SECONDS;
      as_schedule_single_action(time() + $delay, self::HOOK, [$id], self::GROUP);
    }
  }

  /**
   * Rimanda un evento già registrato (pulsante "Invia di nuovo" in admin).
   */
  public static function resend(int $id): void
  {
    $row = Staffetta_Events::get($id);
    if (! $row || ! in_array($row->channel, ['server', Staffetta_GA4::CHANNEL], true) || $row->status === 'sent') {
      return;
    }
    Staffetta_Events::update($id, ['status' => 'queued', 'attempts' => 0]);
    self::send($id);
  }

  /**
   * Job accodati dalla v0.1 con il payload intero come argomento.
   */
  public static function send_legacy($payload): void
  {
    if (! is_array($payload) || empty($payload['event_name'])) {
      return;
    }
    $id = Staffetta_Events::insert(self::row($payload, 'woocommerce', [], '', 'server', 'queued'));
    if ($id) {
      self::send($id);
    }
  }
}
