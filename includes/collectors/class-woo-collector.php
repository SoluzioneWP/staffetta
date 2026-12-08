<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * WooCommerce: Purchase dal server (CAPI) e dal browser (Pixel) con lo stesso event_id.
 */
class Staffetta_Woo_Collector
{
  const CTX_META  = '_staffetta_ctx';
  const SENT_META = '_staffetta_purchase_sent';

  private Staffetta_Settings $settings;

  public function __construct(Staffetta_Settings $settings)
  {
    $this->settings = $settings;
  }

  public function hooks(): void
  {
    // Il contesto del cliente si cattura al checkout, quando è lui a fare la richiesta.
    add_action('woocommerce_checkout_order_processed', [$this, 'capture_context'], 10, 1);
    add_action('woocommerce_store_api_checkout_order_processed', [$this, 'capture_context'], 10, 1);

    add_action('woocommerce_payment_complete', [$this, 'on_purchase'], 10, 1);
    // Fallback per gateway che non lanciano payment_complete (bonifico, contrassegno…).
    add_action('woocommerce_order_status_processing', [$this, 'on_purchase'], 10, 1);
    add_action('woocommerce_order_status_completed', [$this, 'on_purchase'], 10, 1);

    add_action('woocommerce_thankyou', [$this, 'on_thankyou'], 10, 1);
  }

  /**
   * @param int|WC_Order $order
   */
  public function capture_context($order): void
  {
    $order = $order instanceof WC_Order ? $order : wc_get_order($order);
    if (! $order instanceof WC_Order) {
      return;
    }
    $order->update_meta_data(self::CTX_META, Staffetta_Identity::capture());
    $order->save();
  }

  /**
   * Contesto salvato al checkout; se manca, quello attuale solo se la richiesta
   * viene dal cliente. Mai IP e browser di un admin o di un webhook.
   */
  private function context(WC_Order $order): array
  {
    $ctx = $order->get_meta(self::CTX_META);
    if (is_array($ctx) && $ctx) {
      return $ctx;
    }
    if (Staffetta_Identity::is_customer_request((int) $order->get_customer_id())) {
      return Staffetta_Identity::capture();
    }
    return ['consent' => Staffetta_Consent::required() ? 0 : 1];
  }

  public function on_purchase($order_id): void
  {
    if (! $this->settings->get('enabled') || ! $this->settings->get('src_woocommerce')) {
      return;
    }

    $order = wc_get_order($order_id);
    if (! $order instanceof WC_Order || $order->get_status() === 'failed') {
      return;
    }

    // Evita il doppio invio (anche degli ordini già inviati dalla v0.1).
    if ($order->get_meta(self::SENT_META) || $order->get_meta('_swp_st_purchase_sent')) {
      return;
    }

    $ctx   = $this->context($order);
    $event = Staffetta_Event_Builder::woo_purchase($order, $ctx);

    $order->update_meta_data(self::SENT_META, 1);
    $order->save();

    /* translators: %s: numero ordine */
    Staffetta_Dispatcher::track($event, 'woocommerce', $ctx, sprintf(__('Ordine #%s', 'staffetta'), $order->get_order_number()));
  }

  public function on_thankyou($order_id): void
  {
    if (! $this->settings->get('src_woocommerce') || ! Staffetta_Pixel::active()) {
      return;
    }
    $order = wc_get_order($order_id);
    if (! $order instanceof WC_Order || $order->get_status() === 'failed') {
      return;
    }

    if (! $order->get_meta(self::CTX_META)) {
      $this->capture_context($order);
    }

    $content_ids = [];
    foreach ($order->get_items() as $item) {
      $content_ids[] = (string) ($item->get_variation_id() ?: $item->get_product_id());
    }

    Staffetta_Pixel::add('Purchase', Staffetta_Event_Builder::woo_event_id($order), [
      'currency'     => $order->get_currency(),
      'value'        => (float) $order->get_total(),
      'content_ids'  => array_values(array_filter($content_ids)),
      'content_type' => 'product',
    ], 'woocommerce', sprintf(__('Ordine #%s', 'staffetta'), $order->get_order_number()));
  }
}
