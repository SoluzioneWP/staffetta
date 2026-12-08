<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Tutor LMS (e-commerce nativo, qualunque gateway: Paddle, Stripe, PayPal…).
 *
 * - Purchase: quando un ordine passa a "paid" (di solito dal webhook del gateway),
 *   con il contesto del cliente salvato al momento del checkout.
 * - Purchase nel browser: sulla pagina "ordine completato", stesso event_id.
 * - CompleteRegistration: iscrizione a un corso gratuito.
 */
class Staffetta_Tutor_Collector
{
  const CTX_PREFIX = 'staffetta_ctx_tutor_';

  private Staffetta_Settings $settings;

  public function __construct(Staffetta_Settings $settings)
  {
    $this->settings = $settings;
  }

  public static function available(): bool
  {
    return function_exists('tutor_utils') && class_exists('\Tutor\Models\OrderModel');
  }

  public function hooks(): void
  {
    add_action('tutor_order_placed', [$this, 'on_order_placed'], 10, 1);
    add_action('tutor_order_payment_status_changed', [$this, 'on_payment_status_changed'], 10, 3);
    add_action('tutor_order_placement_success', [$this, 'on_success_page'], 10, 1);
    add_action('tutor_after_enrolled', [$this, 'on_enrolled'], 10, 3);
  }

  private function enabled(): bool
  {
    return $this->settings->get('enabled') && $this->settings->get('src_tutor');
  }

  /**
   * Checkout: salva il contesto del cliente per quando arriverà il webhook.
   */
  public function on_order_placed($order_data): void
  {
    if (! $this->enabled() || ! is_array($order_data) || empty($order_data['id'])) {
      return;
    }
    $order_id = (int) $order_data['id'];
    $user_id  = (int) ($order_data['user_id'] ?? 0);

    if (Staffetta_Identity::is_customer_request($user_id)) {
      set_transient(self::CTX_PREFIX . $order_id, Staffetta_Identity::capture(), 30 * DAY_IN_SECONDS);
    }

    // Ordini già pagati alla creazione (es. coupon 100%).
    if (($order_data['payment_status'] ?? '') === 'paid') {
      $this->purchase($order_id);
    }
  }

  public function on_payment_status_changed($order_id, $prev_status, $new_status): void
  {
    if ($this->enabled() && $new_status === 'paid') {
      $this->purchase((int) $order_id);
    }
  }

  private function order(int $order_id): ?object
  {
    if (! self::available()) {
      return null;
    }
    $order = (new \Tutor\Models\OrderModel())->get_order_by_id($order_id);
    return is_object($order) ? $order : null;
  }

  private function purchase(int $order_id): void
  {
    $event_id = Staffetta_Event_Builder::tutor_event_id($order_id);
    if (Staffetta_Events::exists($event_id, 'server')) {
      return;
    }

    $order = $this->order($order_id);
    if (! $order) {
      return;
    }

    $ctx = get_transient(self::CTX_PREFIX . $order_id);
    if (! is_array($ctx) || ! $ctx) {
      $ctx = Staffetta_Identity::is_customer_request((int) ($order->user_id ?? 0))
        ? Staffetta_Identity::capture()
        : ['consent' => Staffetta_Consent::required() ? 0 : 1];
    }

    $event = Staffetta_Event_Builder::tutor_purchase($order, $ctx);
    /* translators: %d: numero ordine Tutor */
    Staffetta_Dispatcher::track($event, 'tutor', $ctx, sprintf(__('Ordine Tutor #%d', 'staffetta'), $order_id));
  }

  /**
   * Pagina "ordine completato": Purchase dal browser con lo stesso event_id.
   */
  public function on_success_page($order_id): void
  {
    if (! $this->enabled() || ! Staffetta_Pixel::active()) {
      return;
    }
    $order = $this->order((int) $order_id);
    if (! $order || (int) ($order->user_id ?? 0) !== get_current_user_id()) {
      return;
    }

    $content_ids = [];
    foreach ((array) ($order->items ?? []) as $item) {
      $content_ids[] = (string) ($item->item_id ?? $item->id ?? '');
    }

    Staffetta_Pixel::add('Purchase', Staffetta_Event_Builder::tutor_event_id((int) $order_id), [
      'currency'     => Staffetta_Event_Builder::tutor_currency(),
      'value'        => (float) ($order->total_price ?? 0),
      'content_ids'  => array_values(array_filter($content_ids)),
      'content_type' => 'product',
    ], 'tutor', sprintf(__('Ordine Tutor #%d', 'staffetta'), (int) $order_id));
  }

  /**
   * Iscrizione a un corso gratuito. Le iscrizioni dei corsi a pagamento sono
   * già coperte dal Purchase.
   */
  public function on_enrolled($course_id, $user_id, $enrollment_id): void
  {
    if (! $this->enabled() || ! $this->settings->get('tutor_free_enroll')) {
      return;
    }
    $course_id     = (int) $course_id;
    $user_id       = (int) $user_id;
    $enrollment_id = (int) $enrollment_id;

    if (function_exists('tutor_utils') && tutor_utils()->is_course_purchasable($course_id)) {
      return;
    }
    // Iscrizioni fatte da un admin non sono conversioni del visitatore.
    if (! Staffetta_Identity::is_customer_request($user_id)) {
      return;
    }

    $ctx   = Staffetta_Identity::capture();
    $event = Staffetta_Event_Builder::tutor_enrollment($course_id, $user_id, $enrollment_id, $ctx);
    if (Staffetta_Events::exists($event['event_id'], 'server')) {
      return;
    }

    /* translators: %s: titolo del corso */
    $ref = sprintf(__('Iscrizione: %s', 'staffetta'), get_the_title($course_id));
    Staffetta_Dispatcher::track($event, 'tutor', $ctx, $ref);
    Staffetta_Pixel::defer($user_id, 'CompleteRegistration', $event['event_id'], $event['custom_data'], 'tutor', $ref);
  }
}
