<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Intercetta gli eventi WooCommerce e accoda l'invio server-side.
 * In questo modulo: Purchase.
 */
class SWP_ST_Woo_Collector
{
  private SWP_ST_Settings $settings;

  public function __construct(SWP_ST_Settings $settings)
  {
    $this->settings = $settings;
  }

  public function hooks(): void
  {
    add_action('woocommerce_payment_complete', [$this, 'on_purchase'], 10, 1);
    // Fallback per gateway che non lanciano payment_complete.
    add_action('woocommerce_order_status_completed', [$this, 'on_purchase'], 10, 1);
  }

  public function on_purchase($order_id): void
  {
    if (! $this->settings->get('enabled')) {
      return;
    }

    $order = wc_get_order($order_id);
    if (! $order instanceof WC_Order) {
      return;
    }

    // Evita il doppio invio dello stesso ordine.
    if ($order->get_meta('_swp_st_purchase_sent')) {
      return;
    }

    // TODO consent gate: qui, in un incremento successivo, si verificherà il
    // consenso marketing (wp-consent-api / Consent Mode v2) prima di procedere.

    // I dati identificativi vanno catturati ORA (richiesta del cliente),
    // non nel job asincrono. Il payload li porta con sé.
    $payload = SWP_ST_Event_Builder::purchase_from_order($order);

    $order->update_meta_data('_swp_st_purchase_sent', 1);
    $order->save();

    $this->enqueue($payload);
  }

  private function enqueue(array $payload): void
  {
    if (function_exists('as_enqueue_async_action')) {
      as_enqueue_async_action('swp_st_send_meta_capi', [$payload], 'swp-server-track');
    } else {
      // Fallback senza Action Scheduler: invio in linea.
      do_action('swp_st_send_meta_capi', $payload);
    }
  }
}
