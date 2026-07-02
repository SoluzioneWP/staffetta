<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Costruisce i payload degli eventi a partire dagli oggetti WooCommerce.
 */
class SWP_ST_Event_Builder
{
  /**
   * Payload evento Purchase da un ordine WooCommerce.
   */
  public static function purchase_from_order(WC_Order $order): array
  {
    $content_ids = [];
    foreach ($order->get_items() as $item) {
      $product_id = $item->get_product_id();
      if ($product_id) {
        $content_ids[] = (string) $product_id;
      }
    }

    $user_data = array_filter([
      'em'                => SWP_ST_Identity::hash_email((string) $order->get_billing_email()),
      'ph'                => SWP_ST_Identity::hash_phone((string) $order->get_billing_phone()),
      'client_ip_address' => SWP_ST_Identity::client_ip(),
      'client_user_agent' => SWP_ST_Identity::user_agent(),
      'fbc'               => SWP_ST_Identity::fbc(),
      'fbp'               => SWP_ST_Identity::fbp(),
    ], static fn($v) => $v !== '' && $v !== null);

    $event = [
      'event_name'       => 'Purchase',
      'event_time'       => time(),
      'event_id'         => self::event_id_for_order($order),
      'action_source'    => 'website',
      'event_source_url' => $order->get_checkout_order_received_url(),
      'user_data'        => $user_data,
      'custom_data'      => [
        'currency'     => $order->get_currency(),
        'value'        => (float) $order->get_total(),
        'content_ids'  => $content_ids,
        'content_type' => 'product',
        'order_id'     => $order->get_id(),
      ],
    ];

    return $event;
  }

  /**
   * event_id stabile per ordine: generato una volta e salvato in order meta,
   * così da poter deduplicare con il Pixel browser (integrazione futura).
   */
  public static function event_id_for_order(WC_Order $order): string
  {
    $existing = $order->get_meta('_swp_st_event_id');
    if ($existing) {
      return (string) $existing;
    }
    $event_id = wp_generate_uuid4();
    $order->update_meta_data('_swp_st_event_id', $event_id);
    $order->save();
    return $event_id;
  }
}
