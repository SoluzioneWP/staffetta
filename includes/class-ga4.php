<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Google Analytics 4: eventi ecommerce raccomandati.
 *
 * - Dal browser, con il tag GA4 già presente nella pagina (Site Kit, tema,
 *   un altro plugin) o caricato da Staffetta: view_item_list, view_item,
 *   add_to_cart, view_cart, begin_checkout, add_payment_info. I dati dei
 *   prodotti/corsi li prepara il server (staffetta_js_config), staffetta.js
 *   li manda con gtag().
 * - Dal server, con il Measurement Protocol: purchase quando l'ordine è pagato
 *   (anche dal webhook del gateway, quando il cliente non è più sul sito) e
 *   refund quando viene rimborsato. Il client_id e la sessione GA4 del cliente
 *   si leggono dai cookie _ga al checkout, così l'acquisto resta legato alla
 *   sua visita e alla sorgente di traffico.
 *
 * Gli eventi partono solo con il consenso della categoria scelta per GA4
 * (di default "statistics"), con la stessa WP Consent API del Pixel.
 */
class Staffetta_GA4
{
  const CHANNEL        = 'ga4';
  const ENDPOINT       = 'https://www.google-analytics.com/mp/collect';
  const DEBUG_ENDPOINT = 'https://www.google-analytics.com/debug/mp/collect';
  const TUTOR_CTX      = 'staffetta_ga_tutor_';
  const WOO_META       = '_staffetta_ga';

  private static function settings(): Staffetta_Settings
  {
    return Staffetta_Plugin::instance()->settings;
  }

  public static function measurement_id(): string
  {
    return (string) self::settings()->get('ga4_measurement_id');
  }

  /** Eventi dal browser: basta il Measurement ID. */
  public static function browser_active(): bool
  {
    $s = self::settings();
    return $s->get('enabled') && $s->get('ga4_enabled') && self::measurement_id() !== '';
  }

  /** Eventi dal server: serve anche l'API secret del Measurement Protocol. */
  public static function server_active(): bool
  {
    return self::browser_active() && (string) self::settings()->get('ga4_api_secret') !== '';
  }

  public static function category(): string
  {
    return (string) (self::settings()->get('ga4_consent_category') ?: 'statistics');
  }

  /** Consenso per GA4 nella richiesta corrente. */
  public static function granted(): bool
  {
    if (! Staffetta_Consent::required()) {
      return true;
    }
    return (bool) wp_has_consent(self::category());
  }

  /** Consenso pubblicitario, passato a GA4 come ad_user_data / ad_personalization. */
  private static function ads_granted(): bool
  {
    if (! Staffetta_Consent::required()) {
      return true;
    }
    return (bool) wp_has_consent('marketing');
  }

  private static function skip_request(): bool
  {
    return is_admin() || is_preview() || isset($_GET['elementor-preview']); // phpcs:ignore WordPress.Security.NonceVerification
  }

  public static function hooks(): void
  {
    add_action('wp_head', [self::class, 'print_tag'], 2);
    add_filter('staffetta_js_config', [self::class, 'js_config'], 20, 2);
    add_filter('cmplz_whitelisted_script_tags', [self::class, 'complianz_whitelist']);

    if (Staffetta_Tutor_Collector::available()) {
      add_action('tutor_order_placed', [self::class, 'tutor_order_placed'], 20, 1);
      add_action('tutor_order_payment_status_changed', [self::class, 'tutor_status_changed'], 20, 3);
    }
    if (class_exists('WooCommerce')) {
      add_action('woocommerce_checkout_order_processed', [self::class, 'woo_capture'], 20, 1);
      add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'woo_capture'], 20, 1);
      add_action('woocommerce_payment_complete', [self::class, 'woo_purchase'], 20, 1);
      add_action('woocommerce_order_status_processing', [self::class, 'woo_purchase'], 20, 1);
      add_action('woocommerce_order_status_completed', [self::class, 'woo_purchase'], 20, 1);
      add_action('woocommerce_order_refunded', [self::class, 'woo_refund'], 20, 2);
    }
  }

  // --- Tag nel browser ---

  /** Consent Mode: "advanced" carica sempre il tag (segnali senza cookie prima del consenso), "basic" solo dopo. */
  public static function advanced(): bool
  {
    return self::settings()->get('ga4_consent_mode') !== 'basic';
  }

  /**
   * Carica il tag GA4 solo se richiesto: di solito c'è già (Site Kit) e
   * caricarlo due volte raddoppierebbe le visite. Il config manda la
   * page_view (e la misurazione avanzata impostata nello stream GA4).
   *
   * Con il consenso richiesto:
   * - Consent Mode avanzato: gtag.js parte subito con tutti i consensi
   *   "denied", quindi GA4 riceve solo segnali senza cookie finché il
   *   visitatore non accetta; staffetta.js aggiorna il consenso.
   * - Consent Mode di base: qui c'è solo la coda di gtag, gtag.js lo carica
   *   staffetta.js dopo il consenso, come il Pixel.
   * In tutti e due i casi il config non manda la page_view: la manda
   * staffetta.js quando arriva il consenso, anche sulla pagina in cui il
   * visitatore accetta. Una page_view senza cookie GA4 non la mostra nei
   * report, quindi la visita della prima pagina andrebbe persa.
   */
  public static function print_tag(): void
  {
    if (! self::browser_active() || ! self::settings()->get('ga4_load_tag') || self::skip_request()) {
      return;
    }
    $id       = self::measurement_id();
    $required = Staffetta_Consent::required();
    $src      = self::tag_src();
    ?>
<!-- Staffetta: Google Analytics 4 --><!--noptimize-->
<script data-noptimize="1">
window.StaffettaGA=<?php echo wp_json_encode($src); ?>;
window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}
<?php if ($required) : ?>
gtag('consent','default',{analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',wait_for_update:500});
<?php endif; ?>
gtag('js',new Date());
<?php if ($required) : ?>
gtag('config',<?php echo wp_json_encode($id); ?>,{send_page_view:false});
<?php else : ?>
gtag('config',<?php echo wp_json_encode($id); ?>);
<?php endif; ?>
</script>
<?php if (! $required || self::advanced()) : ?>
<script async data-noptimize="1" src="<?php echo esc_url($src); ?>"></script>
<?php endif; ?>
<!--/noptimize--><!-- /Staffetta -->
    <?php
  }

  private static function tag_src(): string
  {
    return 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode(self::measurement_id());
  }

  /**
   * Complianz non deve bloccare il tag di Staffetta: il consenso lo gestisce
   * già lei (Consent Mode avanzato, o gtag.js caricato solo al consenso).
   */
  public static function complianz_whitelist($tags)
  {
    if (! is_array($tags) || ! Staffetta_Consent::required() || ! self::settings()->get('ga4_load_tag')) {
      return $tags;
    }
    $tags[] = 'window.StaffettaGA';
    $tags[] = self::tag_src();
    return $tags;
  }

  /**
   * Dati per staffetta.js: che pagina è e che prodotti/corsi ci sono.
   */
  public static function js_config(array $cfg, bool $skip): array
  {
    if (! self::browser_active() || $skip) {
      return $cfg;
    }
    $ga = [
      'id'       => self::measurement_id(),
      'category' => self::category(),
      'load'     => (bool) self::settings()->get('ga4_load_tag'),
      'ads'      => 'marketing',
      'mode'     => self::advanced() ? 'advanced' : 'basic',
      'page'     => '',
      'currency' => '',
      'items'    => [],
      'catalog'  => (object) [],
      'platform' => '',
    ];

    if (self::settings()->get('src_tutor') && Staffetta_Tutor_Collector::available()) {
      $ga = self::tutor_page($ga);
    }
    if ($ga['page'] === '' && self::settings()->get('src_woocommerce') && class_exists('WooCommerce')) {
      $ga = self::woo_page($ga);
    }

    $ga['value'] = round(array_sum(array_map(static fn($i) => (float) ($i['price'] ?? 0) * (int) ($i['quantity'] ?? 1), $ga['items'])), 2);
    $cfg['ga4']  = $ga;
    return $cfg;
  }

  // --- Tutor LMS ---

  public static function tutor_item(int $course_id, int $index = -1): array
  {
    $item = [
      'item_id'   => (string) $course_id,
      'item_name' => html_entity_decode(get_the_title($course_id), ENT_QUOTES),
      'price'     => Staffetta_Event_Builder::tutor_course_price($course_id),
      'quantity'  => 1,
    ];
    $terms = get_the_terms($course_id, 'course-category');
    if (is_array($terms) && $terms) {
      $item['item_category'] = html_entity_decode($terms[0]->name, ENT_QUOTES);
    }
    if ($index >= 0) {
      $item['index'] = $index;
    }
    return $item;
  }

  private static function tutor_page_id(string $controller): int
  {
    $class = '\\Tutor\\Ecommerce\\' . $controller;
    return class_exists($class) && method_exists($class, 'get_page_id') ? (int) $class::get_page_id() : 0;
  }

  private static function tutor_cart(int $user_id): array
  {
    if (! $user_id || ! class_exists('\Tutor\Models\CartModel')) {
      return [];
    }
    $ids = [];
    foreach ((array) (new \Tutor\Models\CartModel())->get_cart_items($user_id, false) as $item) {
      $ids[] = (int) (is_object($item) ? ($item->ID ?? 0) : ($item['ID'] ?? 0));
    }
    return array_values(array_filter($ids));
  }

  private static function is_course(int $id): bool
  {
    return $id > 0 && get_post_type($id) === tutor()->course_post_type && get_post_status($id) === 'publish';
  }

  private static function tutor_page(array $ga): array
  {
    $type     = tutor()->course_post_type;
    $checkout = self::tutor_page_id('CheckoutController');
    $cart     = self::tutor_page_id('CartController');
    $ids      = [];

    if (is_singular($type)) {
      $ga['page'] = 'view_item';
      $ids        = [(int) get_queried_object_id()];
    } elseif (is_post_type_archive($type) || is_tax('course-category') || is_tax('course-tag')) {
      $ga['page'] = 'view_item_list';
      foreach ((array) ($GLOBALS['wp_query']->posts ?? []) as $post) {
        if ($post instanceof WP_Post && $post->post_type === $type) {
          $ids[] = (int) $post->ID;
        }
      }
      $term = is_tax() ? get_queried_object() : null;
      $ga['list'] = $term instanceof WP_Term ? html_entity_decode($term->name, ENT_QUOTES) : __('Corsi', 'staffetta');
    } elseif ($checkout && is_page($checkout) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
      // In POST è la pagina del pagamento (es. Paddle) dopo "Paga": begin_checkout è già partito.
      $ga['page'] = 'begin_checkout';
      $direct     = (int) ($_GET['course_id'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification
      $ids        = self::is_course($direct) ? [$direct] : self::tutor_cart(get_current_user_id());
    } elseif ($cart && is_page($cart)) {
      $ga['page'] = 'view_cart';
      $ids        = self::tutor_cart(get_current_user_id());
    }

    if ($ga['page'] === '') {
      return $ga;
    }
    $ga['platform'] = 'tutor';
    $ga['currency'] = Staffetta_Event_Builder::tutor_currency();
    $catalog        = [];
    foreach (array_values(array_unique($ids)) as $i => $id) {
      $item                   = self::tutor_item($id, $ga['page'] === 'view_item_list' ? $i : -1);
      $ga['items'][]          = $item;
      $catalog[(string) $id]  = $item;
    }
    // Per add_to_cart dai pulsanti della pagina (lista corsi o corso).
    $ga['catalog'] = (object) $catalog;
    return $ga;
  }

  /** Checkout Tutor: client_id e sessione GA4 del cliente, per il purchase del webhook. */
  public static function tutor_order_placed($order_data): void
  {
    if (! self::server_active() || ! self::settings()->get('src_tutor') || ! is_array($order_data) || empty($order_data['id'])) {
      return;
    }
    $order_id = (int) $order_data['id'];
    if (Staffetta_Identity::is_customer_request((int) ($order_data['user_id'] ?? 0))) {
      set_transient(self::TUTOR_CTX . $order_id, self::client(), 30 * DAY_IN_SECONDS);
    }
    if (($order_data['payment_status'] ?? '') === 'paid') {
      self::tutor_purchase($order_id);
    }
  }

  public static function tutor_status_changed($order_id, $prev_status, $new_status): void
  {
    if (! self::server_active() || ! self::settings()->get('src_tutor')) {
      return;
    }
    if ($new_status === 'paid') {
      self::tutor_purchase((int) $order_id);
    } elseif (in_array($new_status, ['refunded', 'partially-refunded'], true)) {
      self::tutor_refund((int) $order_id, (string) $new_status);
    }
  }

  private static function tutor_order(int $order_id): ?object
  {
    if (! class_exists('\Tutor\Models\OrderModel')) {
      return null;
    }
    $order = (new \Tutor\Models\OrderModel())->get_order_by_id($order_id);
    return is_object($order) ? $order : null;
  }

  private static function tutor_items(object $order): array
  {
    $items = [];
    foreach ((array) ($order->items ?? []) as $i => $row) {
      $course_id = (int) ($row->item_id ?? $row->id ?? 0);
      if (! $course_id) {
        continue;
      }
      $item = self::tutor_item($course_id);
      // Prezzo pagato per quel corso, se Tutor lo dà (sconti e coupon).
      foreach (['sale_price', 'regular_price'] as $k) {
        if (isset($row->$k) && is_numeric($row->$k) && (float) $row->$k > 0) {
          $item['price'] = (float) $row->$k;
          break;
        }
      }
      $item['index'] = (int) $i;
      $items[]       = $item;
    }
    return $items;
  }

  public static function tutor_purchase(int $order_id): void
  {
    $event_id = 'ga4_tutor_order_' . $order_id;
    if (Staffetta_Events::exists($event_id, self::CHANNEL)) {
      return;
    }
    $order = self::tutor_order($order_id);
    if (! $order) {
      return;
    }
    $client = get_transient(self::TUTOR_CTX . $order_id);
    if (! is_array($client) || ! $client) {
      $client = Staffetta_Identity::is_customer_request((int) ($order->user_id ?? 0)) ? self::client() : self::no_client();
    }

    $params = [
      'transaction_id' => (string) $order_id,
      'currency'       => Staffetta_Event_Builder::tutor_currency(),
      'value'          => round((float) ($order->total_price ?? 0), 2),
      'items'          => self::tutor_items($order),
    ];
    if (! empty($order->tax_amount) && is_numeric($order->tax_amount)) {
      $params['tax'] = round((float) $order->tax_amount, 2);
    }
    if (! empty($order->coupon_code)) {
      $params['coupon'] = (string) $order->coupon_code;
    }

    /* translators: %d: numero ordine Tutor */
    self::track('purchase', $event_id, $params, $client, 'tutor', sprintf(__('Ordine Tutor #%d', 'staffetta'), $order_id));
  }

  private static function tutor_refund(int $order_id, string $status): void
  {
    $order = self::tutor_order($order_id);
    if (! $order) {
      return;
    }
    $total  = round((float) ($order->total_price ?? 0), 2);
    $params = [
      'transaction_id' => (string) $order_id,
      'currency'       => Staffetta_Event_Builder::tutor_currency(),
    ];
    if ($status === 'refunded') {
      // Rimborso totale: per GA4 bastano transaction_id e valore.
      $params['value'] = $total;
      $event_id        = 'ga4_tutor_refund_' . $order_id;
    } else {
      $amount = 0.0;
      foreach (['refund_amount', 'refunded_amount'] as $k) {
        if (isset($order->$k) && is_numeric($order->$k)) {
          $amount = (float) $order->$k;
          break;
        }
      }
      if ($amount <= 0) {
        return; // senza importo un rimborso parziale sarebbe letto come totale
      }
      $params['value'] = round($amount, 2);
      $event_id        = 'ga4_tutor_refund_' . $order_id . '_' . (int) round($amount * 100);
    }
    if (Staffetta_Events::exists($event_id, self::CHANNEL)) {
      return;
    }
    /* translators: %d: numero ordine Tutor */
    self::track('refund', $event_id, $params, self::purchase_client('ga4_tutor_order_' . $order_id), 'tutor', sprintf(__('Rimborso ordine Tutor #%d', 'staffetta'), $order_id));
  }

  // --- WooCommerce ---

  /**
   * @param WC_Product|null $product
   */
  public static function woo_item($product, int $qty = 1, ?float $price = null, int $index = -1): array
  {
    if (! $product instanceof WC_Product) {
      return [];
    }
    $parent_id = $product->get_parent_id() ?: $product->get_id();
    $item      = [
      'item_id'   => (string) $product->get_id(),
      'item_name' => html_entity_decode(get_the_title($parent_id), ENT_QUOTES),
      'price'     => round($price ?? (float) wc_get_price_to_display($product), 2),
      'quantity'  => max(1, $qty),
    ];
    if ($product->is_type('variation')) {
      $item['item_variant'] = html_entity_decode(wc_get_formatted_variation($product, true, false, false), ENT_QUOTES);
    }
    $terms = get_the_terms($parent_id, 'product_cat');
    if (is_array($terms) && $terms) {
      $item['item_category'] = html_entity_decode($terms[0]->name, ENT_QUOTES);
    }
    if ($index >= 0) {
      $item['index'] = $index;
    }
    return $item;
  }

  private static function woo_page(array $ga): array
  {
    $items = [];
    if (function_exists('is_product') && is_product()) {
      $ga['page'] = 'view_item';
      $items[]    = self::woo_item(wc_get_product(get_queried_object_id()));
    } elseif ((function_exists('is_shop') && is_shop()) || is_tax('product_cat') || is_tax('product_tag')) {
      $ga['page'] = 'view_item_list';
      foreach ((array) ($GLOBALS['wp_query']->posts ?? []) as $i => $post) {
        if ($post instanceof WP_Post && $post->post_type === 'product') {
          $items[] = self::woo_item(wc_get_product($post->ID), 1, null, (int) $i);
        }
      }
      $term       = is_tax() ? get_queried_object() : null;
      $ga['list'] = $term instanceof WP_Term ? html_entity_decode($term->name, ENT_QUOTES) : __('Negozio', 'staffetta');
    } elseif (function_exists('is_cart') && is_cart()) {
      $ga['page'] = 'view_cart';
      $items      = self::woo_cart_items();
    } elseif (function_exists('is_checkout') && is_checkout() && ! is_wc_endpoint_url('order-received') && ! is_wc_endpoint_url('order-pay')) {
      $ga['page'] = 'begin_checkout';
      $items      = self::woo_cart_items();
      $coupons    = WC()->cart ? WC()->cart->get_applied_coupons() : [];
      if ($coupons) {
        $ga['coupon'] = implode(',', $coupons);
      }
    }
    if ($ga['page'] === '') {
      return $ga;
    }
    $ga['platform'] = 'woo';
    $ga['currency'] = get_woocommerce_currency();
    $ga['items']    = array_values(array_filter($items));
    $catalog        = [];
    foreach ($ga['items'] as $item) {
      $catalog[$item['item_id']] = array_diff_key($item, ['index' => 1, 'quantity' => 1]);
    }
    $ga['catalog'] = (object) $catalog;
    return $ga;
  }

  private static function woo_cart_items(): array
  {
    if (! function_exists('WC') || ! WC()->cart) {
      return [];
    }
    $items = [];
    foreach (WC()->cart->get_cart() as $line) {
      $qty     = (int) ($line['quantity'] ?? 1);
      $total   = (float) ($line['line_total'] ?? 0) + (float) ($line['line_tax'] ?? 0);
      $items[] = self::woo_item($line['data'] ?? null, $qty, $qty > 0 ? $total / $qty : null);
    }
    return $items;
  }

  /**
   * @param int|WC_Order $order
   */
  public static function woo_capture($order): void
  {
    if (! self::server_active()) {
      return;
    }
    $order = $order instanceof WC_Order ? $order : wc_get_order($order);
    if (! $order instanceof WC_Order) {
      return;
    }
    $order->update_meta_data(self::WOO_META, self::client());
    $order->save();
  }

  public static function woo_purchase($order_id): void
  {
    if (! self::server_active() || ! self::settings()->get('src_woocommerce')) {
      return;
    }
    $order = wc_get_order($order_id);
    if (! $order instanceof WC_Order || $order->get_status() === 'failed') {
      return;
    }
    $event_id = 'ga4_woo_order_' . $order->get_id();
    if (Staffetta_Events::exists($event_id, self::CHANNEL)) {
      return;
    }

    $client = $order->get_meta(self::WOO_META);
    if (! is_array($client) || ! $client) {
      $client = Staffetta_Identity::is_customer_request((int) $order->get_customer_id()) ? self::client() : self::no_client();
    }

    $items = [];
    $i     = 0;
    foreach ($order->get_items() as $line) {
      $qty  = (int) $line->get_quantity();
      $item = self::woo_item($line->get_product(), $qty, $qty > 0 ? (float) $order->get_line_total($line, true) / $qty : null, $i++);
      if ($item) {
        $items[] = $item;
      }
    }

    $params = [
      'transaction_id' => (string) $order->get_order_number(),
      'currency'       => $order->get_currency(),
      'value'          => round((float) $order->get_total(), 2),
      'tax'            => round((float) $order->get_total_tax(), 2),
      'shipping'       => round((float) $order->get_shipping_total(), 2),
      'items'          => $items,
    ];
    $coupons = $order->get_coupon_codes();
    if ($coupons) {
      $params['coupon'] = implode(',', $coupons);
    }

    /* translators: %s: numero ordine */
    self::track('purchase', $event_id, $params, $client, 'woocommerce', sprintf(__('Ordine #%s', 'staffetta'), $order->get_order_number()));
  }

  public static function woo_refund($order_id, $refund_id): void
  {
    if (! self::server_active() || ! self::settings()->get('src_woocommerce')) {
      return;
    }
    $order  = wc_get_order($order_id);
    $refund = wc_get_order($refund_id);
    if (! $order instanceof WC_Order || ! $refund instanceof WC_Order_Refund) {
      return;
    }
    $event_id = 'ga4_woo_refund_' . (int) $refund_id;
    if (Staffetta_Events::exists($event_id, self::CHANNEL)) {
      return;
    }

    $params = [
      'transaction_id' => (string) $order->get_order_number(),
      'currency'       => $order->get_currency(),
      'value'          => round((float) $refund->get_amount(), 2),
    ];
    // Rimborso parziale: GA4 vuole i prodotti rimborsati, se ci sono.
    $items = [];
    foreach ($refund->get_items() as $line) {
      $qty = abs((int) $line->get_quantity());
      if ($qty > 0) {
        $items[] = self::woo_item($line->get_product(), $qty, abs((float) $refund->get_line_total($line, true)) / $qty);
      }
    }
    $items = array_values(array_filter($items));
    if ($items) {
      $params['items'] = $items;
    }

    /* translators: %s: numero ordine */
    self::track('refund', $event_id, $params, self::purchase_client('ga4_woo_order_' . $order->get_id()), 'woocommerce', sprintf(__('Rimborso ordine #%s', 'staffetta'), $order->get_order_number()));
  }

  // --- Cliente GA4 (client_id, sessione, consenso) ---

  /**
   * Dai cookie della richiesta corrente: _ga (GA1.1.<id>.<ora>) e
   * _ga_<stream> (GS1.1.<sessione>… oppure GS2.1.s<sessione>$…).
   */
  public static function client(): array
  {
    $client = [
      'cid'     => '',
      'sid'     => '',
      'consent' => self::granted() ? 1 : 0,
      'ads'     => self::ads_granted() ? 1 : 0,
      'attr'    => Staffetta_Identity::attribution(),
      'ts'      => time(),
    ];
    $ga = isset($_COOKIE['_ga']) ? (string) wp_unslash($_COOKIE['_ga']) : ''; // phpcs:ignore
    if (preg_match('/^GA\d\.\d+\.(\d+\.\d+)$/', $ga, $m)) {
      $client['cid'] = $m[1];
    }
    $stream = '_ga_' . preg_replace('/^G-/', '', self::measurement_id());
    $gs     = isset($_COOKIE[$stream]) ? (string) wp_unslash($_COOKIE[$stream]) : ''; // phpcs:ignore
    if (preg_match('/^GS\d\.\d+\.s?(\d+)/', $gs, $m)) {
      $client['sid'] = $m[1];
    }
    return $client;
  }

  /** Nessun cliente presente (webhook, admin): niente sessione, consenso non noto. */
  private static function no_client(): array
  {
    return ['cid' => '', 'sid' => '', 'consent' => Staffetta_Consent::required() ? 0 : 1, 'ads' => 0, 'attr' => []];
  }

  /** client_id usato per il purchase, così il rimborso finisce sullo stesso utente. */
  private static function purchase_client(string $purchase_event_id): array
  {
    global $wpdb;
    $payload = $wpdb->get_var($wpdb->prepare(
      'SELECT payload FROM ' . Staffetta_Events::table() . ' WHERE event_id = %s AND channel = %s ORDER BY id DESC LIMIT 1',
      $purchase_event_id,
      self::CHANNEL
    ));
    $data = json_decode((string) $payload, true);
    // Il rimborso non riguarda il comportamento del visitatore: parte comunque.
    return ['cid' => (string) ($data['client_id'] ?? ''), 'sid' => '', 'consent' => 1, 'ads' => 0, 'attr' => []];
  }

  private static function random_cid(): string
  {
    return wp_rand(100000000, 2147483647) . '.' . time();
  }

  // --- Registro e invio ---

  /**
   * Registra un evento GA4 e ne accoda l'invio con il Measurement Protocol.
   */
  public static function track(string $name, string $event_id, array $params, array $client, string $source, string $ref): int
  {
    if (! self::server_active()) {
      return 0;
    }
    $consent = ! Staffetta_Consent::required() || ! empty($client['consent']);

    $params = array_filter($params, static fn($v) => $v !== '' && $v !== null && $v !== []);
    if (! empty($client['sid'])) {
      $params['session_id'] = (string) $client['sid'];
    }
    $params['engagement_time_msec'] = 1;

    $payload = [
      'client_id'        => ! empty($client['cid']) ? (string) $client['cid'] : self::random_cid(),
      'timestamp_micros' => (int) round(microtime(true) * 1000000),
      'consent'          => [
        'ad_user_data'       => ! empty($client['ads']) ? 'GRANTED' : 'DENIED',
        'ad_personalization' => ! empty($client['ads']) ? 'GRANTED' : 'DENIED',
      ],
      'events'           => [['name' => $name, 'params' => $params]],
    ];

    $event = [
      'event_name'  => $name,
      'event_id'    => $event_id,
      'custom_data' => array_intersect_key($params, ['value' => 1, 'currency' => 1]),
    ];
    $row            = Staffetta_Dispatcher::row($event, $source, ['attr' => $client['attr'] ?? []], $ref, self::CHANNEL, $consent ? 'queued' : 'no_consent');
    $row['payload'] = wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $id             = Staffetta_Events::insert($row);

    if (! $id || ! $consent) {
      return $id;
    }
    if (function_exists('as_enqueue_async_action')) {
      as_enqueue_async_action(Staffetta_Dispatcher::HOOK, [$id], Staffetta_Dispatcher::GROUP);
    } else {
      self::send_row(Staffetta_Events::get($id));
    }
    return $id;
  }

  /**
   * Invia una riga del registro a GA4. Il Measurement Protocol risponde
   * sempre 2xx senza dire se l'evento è valido: per controllarlo c'è il
   * pulsante di prova nelle impostazioni, che usa l'endpoint di debug.
   */
  public static function send_row(?object $row, bool $debug = false): void
  {
    if (! $row) {
      return;
    }
    $id       = (int) $row->id;
    $settings = self::settings();

    if (! $debug && $settings->get('dry_run') && $row->source !== 'test') {
      Staffetta_Events::update($id, ['status' => 'dry_run', 'error_message' => 'Non inviato: modalità dry-run attiva']);
      return;
    }
    $mid    = self::measurement_id();
    $secret = (string) $settings->get('ga4_api_secret');
    if ($mid === '' || $secret === '') {
      Staffetta_Events::update($id, ['status' => 'error', 'error_message' => 'Measurement ID o API secret di GA4 mancanti']);
      return;
    }
    $payload = json_decode((string) $row->payload, true);
    if (! is_array($payload)) {
      Staffetta_Events::update($id, ['status' => 'error', 'error_message' => 'Payload illeggibile']);
      return;
    }
    $payload = apply_filters('staffetta_ga4_payload', $payload, $row);

    $url      = add_query_arg(['measurement_id' => rawurlencode($mid), 'api_secret' => rawurlencode($secret)], $debug ? self::DEBUG_ENDPOINT : self::ENDPOINT);
    $attempts = (int) $row->attempts + 1;
    $start    = microtime(true);
    $response = wp_remote_post($url, [
      'timeout' => 10,
      'headers' => ['Content-Type' => 'application/json'],
      'body'    => wp_json_encode($payload),
    ]);
    Staffetta_Events::update($id, ['duration_ms' => (int) round((microtime(true) - $start) * 1000)]);

    if (is_wp_error($response)) {
      Staffetta_Dispatcher::fail($row, $attempts, 0, 'Connessione non riuscita: ' . str_replace($secret, '***', $response->get_error_message()), '', true);
      return;
    }
    $code = (int) wp_remote_retrieve_response_code($response);

    if ($code >= 200 && $code < 300) {
      $messages = [];
      if ($debug) {
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        foreach ((array) ($body['validationMessages'] ?? []) as $m) {
          $messages[] = trim(($m['fieldPath'] ?? '') . ': ' . ($m['description'] ?? ''), ': ');
        }
      }
      Staffetta_Events::update($id, [
        'status'          => $messages ? 'error' : 'sent',
        'attempts'        => $attempts,
        'http_code'       => $code,
        'events_received' => $messages ? 0 : 1,
        'error_message'   => $messages ? implode(' | ', $messages) : null,
        'sent_at'         => gmdate('Y-m-d H:i:s'),
      ]);
      return;
    }
    Staffetta_Dispatcher::fail($row, $attempts, $code, 'Risposta HTTP ' . $code . ' da GA4', '', $code >= 500 || $code === 429);
  }

  /** Pulsante "Prova GA4": un evento di test all'endpoint di debug, che valida il payload. */
  public static function test(): int
  {
    $payload = [
      'client_id'        => self::random_cid(),
      'timestamp_micros' => (int) round(microtime(true) * 1000000),
      'events'           => [[
        'name'   => 'purchase',
        'params' => [
          'transaction_id'       => 'staffetta_test_' . time(),
          'currency'             => 'EUR',
          'value'                => 1.0,
          'items'                => [['item_id' => 'test', 'item_name' => 'Staffetta test', 'price' => 1.0, 'quantity' => 1]],
          'engagement_time_msec' => 1,
        ],
      ]],
    ];
    $event = ['event_name' => 'purchase', 'event_id' => 'ga4_test_' . wp_generate_uuid4(), 'custom_data' => ['value' => 1.0, 'currency' => 'EUR']];
    $row   = Staffetta_Dispatcher::row($event, 'test', [], __('Prova GA4 (endpoint di debug, non registrato in GA4)', 'staffetta'), self::CHANNEL, 'queued');
    $row['payload'] = wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $row['is_test'] = 1;
    $id = Staffetta_Events::insert($row);
    self::send_row(Staffetta_Events::get($id), true);
    return $id;
  }
}
