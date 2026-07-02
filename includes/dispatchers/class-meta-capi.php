<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Invio di un evento alla Meta Conversions API.
 */
class SWP_ST_Meta_CAPI
{
  private SWP_ST_Settings $settings;

  public function __construct(SWP_ST_Settings $settings)
  {
    $this->settings = $settings;
  }

  public function send(array $event): void
  {
    $pixel_id = (string) $this->settings->get('pixel_id');
    $token    = (string) $this->settings->get('access_token');
    $version  = $this->settings->get('api_version') ?: 'v21.0';
    $dry_run  = (bool) $this->settings->get('dry_run');
    $logger   = new SWP_ST_Logger();

    $body = ['data' => [$event]];

    $test_code = $this->settings->get('test_event_code');
    if (! empty($test_code)) {
      $body['test_event_code'] = $test_code;
    }

    // Filtro per modificare il payload prima dell'invio (custom events, ecc.).
    $body = apply_filters('swp_meta_payload', $body, $event);

    // Dry-run o credenziali mancanti: logga il payload (token NON incluso) e termina.
    if ($dry_run || $pixel_id === '' || $token === '') {
      $logger->log([
        'channel'  => 'meta_capi',
        'mode'     => $dry_run ? 'dry-run' : 'missing-credentials',
        'event'    => $event['event_name'] ?? '',
        'event_id' => $event['event_id'] ?? '',
        'payload'  => $body,
        'result'   => $dry_run ? 'non inviato (dry-run)' : 'non inviato (pixel_id/token mancanti)',
      ]);
      return;
    }

    $url                  = sprintf('https://graph.facebook.com/%s/%s/events', $version, $pixel_id);
    $body['access_token'] = $token;

    $response = wp_remote_post($url, [
      'timeout' => 8,
      'headers' => ['Content-Type' => 'application/json'],
      'body'    => wp_json_encode($body),
    ]);

    if (is_wp_error($response)) {
      $logger->log([
        'channel'  => 'meta_capi',
        'mode'     => 'live',
        'event'    => $event['event_name'] ?? '',
        'event_id' => $event['event_id'] ?? '',
        'result'   => 'errore: ' . $response->get_error_message(),
      ]);
      return;
    }

    $code = wp_remote_retrieve_response_code($response);
    $resp = json_decode(wp_remote_retrieve_body($response), true);

    $logger->log([
      'channel'         => 'meta_capi',
      'mode'            => 'live',
      'event'           => $event['event_name'] ?? '',
      'event_id'        => $event['event_id'] ?? '',
      'http_code'       => $code,
      'events_received' => is_array($resp) ? ($resp['events_received'] ?? null) : null,
      'fbtrace_id'      => is_array($resp) ? ($resp['fbtrace_id'] ?? null) : null,
      'error'           => is_array($resp) ? ($resp['error'] ?? null) : null,
      'result'          => ($code >= 200 && $code < 300) ? 'inviato' : 'risposta HTTP ' . $code,
    ]);
  }
}
