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
 * - Percorso d'acquisto, dal Pixel e dal server con lo stesso event_id:
 *   ViewContent (pagina del corso), AddToCart (aggiunta al carrello),
 *   InitiateCheckout (pagina di checkout), AddPaymentInfo (invio del checkout).
 *   staffetta.js genera l'event_id, lo passa al Pixel e lo manda al server in
 *   background: funziona anche con le pagine in cache. Il server ricava corsi
 *   e prezzi da solo, non si fida dei valori del browser.
 */
class Staffetta_Tutor_Collector
{
  const CTX_PREFIX = 'staffetta_ctx_tutor_';
  const ACTION     = 'staf_event';
  const FUNNEL     = ['ViewContent', 'AddToCart', 'InitiateCheckout'];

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
    add_filter('staffetta_js_config', [$this, 'js_config'], 10, 2);
    add_action('wp_ajax_' . self::ACTION, [$this, 'handle_funnel']);
    add_action('wp_ajax_nopriv_' . self::ACTION, [$this, 'handle_funnel']);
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
      $this->add_payment_info($order_id, $order_data);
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

  // --- Percorso d'acquisto ---

  /** Pagina di checkout di Tutor (letta una volta per richiesta). */
  public static function checkout_page_id(): int
  {
    static $id = null;
    if ($id === null) {
      $id = class_exists('\Tutor\Ecommerce\CheckoutController') ? (int) \Tutor\Ecommerce\CheckoutController::get_page_id() : 0;
    }
    return $id;
  }

  /** Dati per staffetta.js: che pagina è e dove mandare gli eventi. */
  public function js_config(array $cfg, bool $skip): array
  {
    if (! $this->enabled() || $skip) {
      return $cfg;
    }
    $page   = '';
    $course = 0;
    $ids    = [];
    if (is_singular(tutor()->course_post_type)) {
      $page   = 'course';
      $course = (int) get_queried_object_id();
      $ids    = [$course];
    } elseif (self::is_checkout_page() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
      // In POST è la pagina che apre il pagamento (es. Paddle) dopo "Paga":
      // l'InitiateCheckout è già partito, qui non si ripete.
      $page   = 'checkout';
      $direct = (int) ($_GET['course_id'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification
      $ids    = self::is_course($direct) ? [$direct] : self::cart_course_ids(get_current_user_id());
    }
    // Stessi dati del server, per il Pixel: valore, valuta e corsi.
    $data = [
      'content_ids'  => array_map('strval', $ids),
      'content_type' => 'product',
      'currency'     => Staffetta_Event_Builder::tutor_currency(),
    ];
    if ($ids) {
      $data['value']     = round(array_sum(array_map([Staffetta_Event_Builder::class, 'tutor_course_price'], $ids)), 2);
      $data['num_items'] = count($ids);
    }
    $cfg['tutor'] = [
      'page'   => $page,
      'course' => $course,
      'data'   => $data,
      'ajax'   => $this->settings->get('access_token') !== '' ? admin_url('admin-ajax.php') : '',
    ];
    return $cfg;
  }

  public static function is_checkout_page(): bool
  {
    $id = self::checkout_page_id();
    return $id > 0 && is_page($id);
  }

  /**
   * Corsi nel carrello dell'utente collegato. Servono sia al Pixel sia a GA4
   * nella stessa pagina: la query al carrello si fa una volta sola.
   */
  public static function cart_course_ids(int $user_id): array
  {
    static $carts = [];
    if (! $user_id || ! class_exists('\Tutor\Models\CartModel')) {
      return [];
    }
    if (! isset($carts[$user_id])) {
      $ids = [];
      foreach ((array) (new \Tutor\Models\CartModel())->get_cart_items($user_id, false) as $item) {
        $ids[] = (int) (is_object($item) ? ($item->ID ?? 0) : ($item['ID'] ?? 0));
      }
      $carts[$user_id] = array_values(array_filter($ids));
    }
    return $carts[$user_id];
  }

  public static function is_course(int $id): bool
  {
    return $id > 0 && get_post_type($id) === tutor()->course_post_type && get_post_status($id) === 'publish';
  }

  /**
   * ViewContent, AddToCart e InitiateCheckout chiamati in background dalla
   * pagina, con lo stesso event_id già usato dal Pixel.
   */
  public function handle_funnel(): void
  {
    status_header(204);
    $name  = Staffetta_Identity::post('staf_name');
    $valid = $this->enabled()
      && $this->settings->get('access_token') !== ''
      && in_array($name, self::FUNNEL, true)
      && Staffetta_Pageview_Collector::valid_request()
      && Staffetta_Consent::granted();
    if (! $valid) {
      exit;
    }

    $url     = esc_url_raw(Staffetta_Identity::post('referrer'));
    $user_id = get_current_user_id();
    $course  = (int) Staffetta_Identity::post('staf_course');
    $ids     = [];

    if ($name === 'ViewContent') {
      $ids = self::is_course($course) ? [$course] : [];
    } elseif ($name === 'AddToCart') {
      // Vale solo se il corso è davvero finito nel carrello, una volta all'ora.
      $key = 'staffetta_atc_' . $user_id . '_' . $course;
      if (self::is_course($course) && $user_id && \Tutor\Models\CartModel::is_course_in_user_cart($user_id, $course) && ! get_transient($key)) {
        set_transient($key, 1, HOUR_IN_SECONDS);
        $ids = [$course];
      }
    } else {
      // Checkout: "compra ora" con ?course_id=, altrimenti il carrello.
      $query = [];
      parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
      $direct = (int) ($query['course_id'] ?? 0);
      $ids    = self::is_course($direct) ? [$direct] : self::cart_course_ids($user_id);
    }

    if (! $ids) {
      exit;
    }

    $ctx   = Staffetta_Identity::capture_page($url, [
      'staf_fbp' => Staffetta_Identity::post('staf_fbp'),
      'staf_fbc' => Staffetta_Identity::post('staf_fbc'),
    ]);
    $event = Staffetta_Event_Builder::tutor_course_event($name, Staffetta_Identity::post('staf_event_id'), $ids, $ctx);
    if (Staffetta_Events::exists($event['event_id'], 'server')) {
      exit;
    }

    Staffetta_Plugin::finish_request();
    Staffetta_Dispatcher::track($event, 'tutor', $ctx, self::ref($ids), false);
    exit;
  }

  private static function ref(array $ids): string
  {
    return implode(', ', array_filter(array_map('get_the_title', $ids)));
  }

  /**
   * AddPaymentInfo: il cliente ha inviato il checkout con un metodo di
   * pagamento ed è stato creato l'ordine. L'event_id arriva dal form (lo ha
   * già usato il Pixel); se manca, il Pixel lo manda alla pagina successiva.
   */
  private function add_payment_info(int $order_id, array $order_data): void
  {
    $method = sanitize_key(Staffetta_Identity::post('payment_method'));
    $total  = (float) ($order_data['total_price'] ?? 0);
    if ($method === '' || $method === 'free' || $total <= 0) {
      return;
    }

    $ids = [];
    foreach ((array) ($order_data['items'] ?? []) as $item) {
      $item  = (array) $item;
      $ids[] = (int) ($item['item_id'] ?? 0);
    }
    $ids = array_values(array_filter($ids));
    if (! $ids) {
      $order = $this->order($order_id);
      foreach ((array) ($order->items ?? []) as $item) {
        $ids[] = (int) ($item->item_id ?? $item->id ?? 0);
      }
      $ids = array_values(array_filter($ids));
    }

    $posted   = Staffetta_Identity::event_id(Staffetta_Identity::post('staf_api_id'));
    $event_id = $posted !== '' ? $posted : 'tutor_api_' . $order_id;
    if (Staffetta_Events::exists($event_id, 'server')) {
      return;
    }

    $ctx   = Staffetta_Identity::capture();
    $event = Staffetta_Event_Builder::tutor_course_event('AddPaymentInfo', $event_id, $ids, $ctx, [
      'order_id'       => (string) $order_id,
      'payment_method' => $method,
    ], $total);
    /* translators: %d: numero ordine Tutor */
    $ref = sprintf(__('Ordine Tutor #%d', 'staffetta'), $order_id);
    Staffetta_Dispatcher::track($event, 'tutor', $ctx, $ref);

    if ($posted === '') {
      Staffetta_Pixel::defer(get_current_user_id(), 'AddPaymentInfo', $event_id, $event['custom_data'] ?? [], 'tutor', $ref);
    }
  }
}
