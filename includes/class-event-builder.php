<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Costruisce gli eventi Meta (formato Conversions API) dalle varie sorgenti.
 */
class Staffetta_Event_Builder
{
  /**
   * Struttura comune. Senza user agent Meta non accetta action_source "website":
   * in quel caso (ordine creato dall'admin, webhook senza contesto) usiamo
   * "system_generated".
   */
  public static function base(string $name, string $event_id, array $user_data, array $custom_data, array $ctx, string $fallback_url = ''): array
  {
    $has_browser = ! empty($user_data['client_user_agent']);

    $event = [
      'event_name'    => $name,
      'event_time'    => time(),
      'event_id'      => $event_id,
      'action_source' => $has_browser ? 'website' : 'system_generated',
      'user_data'     => $user_data,
      'custom_data'   => array_filter($custom_data, static fn($v) => $v !== '' && $v !== null && $v !== []),
    ];

    if (! $event['custom_data']) {
      unset($event['custom_data']); // Meta vuole un oggetto, non una lista vuota
    }

    $url = ! empty($ctx['url']) ? $ctx['url'] : $fallback_url;
    if ($url !== '') {
      $event['event_source_url'] = $url;
    }

    return $event;
  }

  // --- WooCommerce ---

  public static function woo_purchase(WC_Order $order, array $ctx): array
  {
    $content_ids = [];
    $contents    = [];
    $num_items   = 0;
    foreach ($order->get_items() as $item) {
      $product_id = $item->get_variation_id() ?: $item->get_product_id();
      if (! $product_id) {
        continue;
      }
      $qty           = (int) $item->get_quantity();
      $num_items    += $qty;
      $content_ids[] = (string) $product_id;
      $contents[]    = [
        'id'         => (string) $product_id,
        'quantity'   => $qty,
        'item_price' => $qty > 0 ? round((float) $order->get_line_total($item, true) / $qty, 2) : 0,
      ];
    }

    $customer_id = (int) $order->get_customer_id();
    $user_data   = Staffetta_Identity::user_data([
      'email'       => $order->get_billing_email(),
      'phone'       => $order->get_billing_phone(),
      'first_name'  => $order->get_billing_first_name(),
      'last_name'   => $order->get_billing_last_name(),
      'city'        => $order->get_billing_city(),
      'state'       => $order->get_billing_state(),
      'zip'         => $order->get_billing_postcode(),
      'country'     => $order->get_billing_country(),
      'external_id' => $customer_id ? 'wp_' . $customer_id : strtolower((string) $order->get_billing_email()),
    ], $ctx);

    return self::base('Purchase', self::woo_event_id($order), $user_data, [
      'currency'     => $order->get_currency(),
      'value'        => (float) $order->get_total(),
      'content_ids'  => $content_ids,
      'contents'     => $contents,
      'content_type' => 'product',
      'num_items'    => $num_items,
      'order_id'     => (string) $order->get_order_number(),
    ], $ctx, $order->get_checkout_order_received_url());
  }

  /**
   * event_id stabile per ordine, condiviso fra server e Pixel. Legge anche la
   * chiave usata da SWP Server Track per non duplicare gli ordini già inviati.
   */
  public static function woo_event_id(WC_Order $order): string
  {
    foreach (['_staffetta_event_id', '_swp_st_event_id'] as $key) {
      $existing = $order->get_meta($key);
      if ($existing) {
        return (string) $existing;
      }
    }
    $event_id = wp_generate_uuid4();
    $order->update_meta_data('_staffetta_event_id', $event_id);
    $order->save();
    return $event_id;
  }

  // --- Tutor LMS ---

  public static function tutor_event_id(int $order_id): string
  {
    return 'tutor_order_' . $order_id;
  }

  /**
   * @param object $order Ordine da OrderModel::get_order_by_id().
   */
  public static function tutor_purchase(object $order, array $ctx): array
  {
    $content_ids = [];
    $names       = [];
    foreach ((array) ($order->items ?? []) as $item) {
      $course_id = (int) ($item->item_id ?? $item->id ?? 0);
      if ($course_id) {
        $content_ids[] = (string) $course_id;
        $names[]       = get_the_title($course_id);
      }
    }

    $student = $order->student ?? null;
    $billing = $student->billing_address ?? null;
    $user_id = (int) ($order->user_id ?? ($student->id ?? 0));

    $user_data = Staffetta_Identity::user_data([
      'email'       => $billing->email ?? ($student->email ?? ''),
      'phone'       => ($billing->phone ?? '') ?: ($student->phone ?? ''),
      'first_name'  => $billing->first_name ?? '',
      'last_name'   => $billing->last_name ?? '',
      'city'        => $billing->city ?? '',
      'state'       => $billing->state ?? '',
      'zip'         => $billing->zip_code ?? '',
      'country'     => $billing->country ?? '',
      'external_id' => $user_id ? 'wp_' . $user_id : '',
    ], $ctx);

    return self::base('Purchase', self::tutor_event_id((int) $order->id), $user_data, [
      'currency'     => self::tutor_currency(),
      'value'        => (float) ($order->total_price ?? 0),
      'content_ids'  => $content_ids,
      'content_name' => implode(', ', array_filter($names)),
      'content_type' => 'product',
      'num_items'    => count($content_ids),
      'order_id'     => (string) $order->id,
    ], $ctx, home_url('/'));
  }

  public static function tutor_enrollment(int $course_id, int $user_id, int $enrollment_id, array $ctx): array
  {
    $user = get_userdata($user_id);

    $user_data = Staffetta_Identity::user_data([
      'email'       => $user ? $user->user_email : '',
      'first_name'  => $user ? $user->first_name : '',
      'last_name'   => $user ? $user->last_name : '',
      'phone'       => (string) get_user_meta($user_id, 'phone_number', true),
      'external_id' => $user_id ? 'wp_' . $user_id : '',
    ], $ctx);

    return self::base('CompleteRegistration', 'tutor_enroll_' . $enrollment_id, $user_data, [
      'content_ids'  => [(string) $course_id],
      'content_name' => get_the_title($course_id),
      'status'       => 'enrolled',
      'currency'     => self::tutor_currency(),
      'value'        => 0,
    ], $ctx, (string) get_permalink($course_id));
  }

  /** Prezzo di vendita di un corso Tutor (lo sconto, se c'è, vince). */
  public static function tutor_course_price(int $course_id): float
  {
    static $prices = [];
    if (! function_exists('tutor_utils') || ! method_exists(tutor_utils(), 'get_raw_course_price')) {
      return 0.0;
    }
    if (! isset($prices[$course_id])) {
      $p                    = tutor_utils()->get_raw_course_price($course_id);
      $sale                 = (float) ($p->sale_price ?? 0);
      $prices[$course_id]   = $sale > 0 ? $sale : (float) ($p->regular_price ?? 0);
    }
    return $prices[$course_id];
  }

  /**
   * Eventi del percorso d'acquisto Tutor (ViewContent, AddToCart,
   * InitiateCheckout, AddPaymentInfo) su uno o più corsi.
   */
  public static function tutor_course_event(string $name, string $event_id, array $course_ids, array $ctx, array $extra = [], ?float $value = null): array
  {
    $course_ids = array_values(array_unique(array_filter(array_map('intval', $course_ids))));
    $names      = array_map('get_the_title', $course_ids);
    if ($value === null) {
      $value = array_sum(array_map([self::class, 'tutor_course_price'], $course_ids));
    }

    $user      = wp_get_current_user();
    $user_data = Staffetta_Identity::user_data([
      'email'       => $user->ID ? $user->user_email : '',
      'first_name'  => $user->ID ? $user->first_name : '',
      'last_name'   => $user->ID ? $user->last_name : '',
      'external_id' => $user->ID ? 'wp_' . $user->ID : '',
    ], $ctx);

    return self::base($name, $event_id, $user_data, array_merge([
      'currency'     => self::tutor_currency(),
      'value'        => round((float) $value, 2),
      'content_ids'  => array_map('strval', $course_ids),
      'content_name' => implode(', ', array_filter($names)),
      'content_type' => 'product',
      'num_items'    => count($course_ids),
    ], $extra), $ctx, $course_ids ? (string) get_permalink($course_ids[0]) : home_url('/'));
  }

  public static function tutor_currency(): string
  {
    $code = function_exists('tutor_utils') ? (string) tutor_utils()->get_option('currency_code', '') : '';
    return $code !== '' ? strtoupper($code) : 'EUR';
  }

  // --- PageView ---

  public static function pageview(string $event_id, array $ctx): array
  {
    return self::base('PageView', $event_id, Staffetta_Identity::user_data([], $ctx), [], $ctx, home_url('/'));
  }

  // --- Test ---

  public static function test(array $ctx): array
  {
    $user      = wp_get_current_user();
    $user_data = Staffetta_Identity::user_data([
      'email'       => $user->user_email ?? '',
      'external_id' => $user->ID ? 'wp_' . $user->ID : '',
    ], $ctx);

    return self::base('PageView', 'staffetta_test_' . wp_generate_uuid4(), $user_data, [], $ctx, home_url('/'));
  }
}
