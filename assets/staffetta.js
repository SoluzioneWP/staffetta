/**
 * Staffetta – attribuzione, consenso, PageView dal server e Lead dei form.
 *
 * - All'arrivo da una campagna salva utm_*, fbclid, gclid, referrer e pagina
 *   d'atterraggio nel cookie "stf_attr" (ultimo tocco) e scrive _fbc con l'ora
 *   del clic. Crea _fbp se manca, così c'è già per gli eventi del server.
 * - Manda al server il PageView con lo stesso event_id del Pixel (sendBeacon):
 *   funziona anche con le pagine servite dalla cache.
 * - Form di Elementor 4: aggiunge al form event_id, _fbp e _fbc e, se l'invio
 *   riesce, manda il Lead al Pixel con lo stesso event_id del server.
 * - Tutor LMS: ViewContent sulla pagina del corso, AddToCart quando un corso
 *   entra nel carrello, InitiateCheckout sulla pagina di checkout e
 *   AddPaymentInfo all'invio del checkout, dal Pixel e dal server con lo
 *   stesso event_id.
 * - Google Analytics 4: view_item_list, view_item, add_to_cart, view_cart,
 *   begin_checkout e add_payment_info con gtag() (Tutor LMS e WooCommerce),
 *   con il consenso della categoria scelta per GA4. purchase e refund partono
 *   dal server (Measurement Protocol).
 * - Dice al registro di Staffetta quali eventi ha passato al Pixel e a gtag
 *   (tranne PageView e page_view), con lo stesso event_id dell'evento server.
 * - Con la WP Consent API attiva fa tutto questo solo dopo il consenso.
 */
(function () {
  'use strict';

  var cfg = window.StaffettaCfg || {};
  var category = cfg.category || 'marketing';
  var days = cfg.days || 90;
  var granted = false;
  var pvSent = false;

  function hasConsent() {
    if (!cfg.consentRequired) return true;
    if (typeof window.wp_has_consent === 'function') return window.wp_has_consent(category);
    return false;
  }

  function setCookie(name, value, d, shared) {
    var expires = new Date(Date.now() + d * 864e5).toUTCString();
    // _fbp e _fbc valgono per tutto il dominio, come li scrive il Pixel di Meta.
    var domain = shared ? ';domain=.' + location.hostname.replace(/^www\./, '') : '';
    document.cookie = name + '=' + encodeURIComponent(value) + ';expires=' + expires +
      ';path=/' + domain + ';SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '');
  }

  function getCookie(name) {
    var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.$?*|{}()[\]\\/+^]/g, '\\$&') + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : '';
  }

  function newId() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'stf-' + Date.now() + '-' + Math.random().toString(36).slice(2, 12);
  }

  /**
   * Stessa azione, stesso event_id: il Pixel e GA4 dal browser usano lo stesso
   * id dell'evento server, così il registro li mostra insieme.
   */
  var actionIds = {};

  function actionId(key) {
    if (!actionIds[key]) actionIds[key] = newId();
    return actionIds[key];
  }

  /**
   * Registro di Staffetta: il Pixel e gtag mandano gli eventi dal browser,
   * il server non li vede. Glielo si dice in background, senza aspettare.
   */
  function logBrowser(channel, name, id, params, source, consent) {
    if (!cfg.log || !navigator.sendBeacon || !id) return;
    var data = new FormData();
    data.append('action', 'staf_browser_log');
    data.append('staf_channel', channel);
    data.append('staf_name', name);
    data.append('staf_event_id', id);
    data.append('staf_source', source || '');
    data.append('staf_consent', consent ? '1' : '0');
    data.append('staf_params', JSON.stringify(params || {}).slice(0, 8000));
    data.append('referrer', location.href);
    navigator.sendBeacon(cfg.log, data);
  }

  function capture() {
    var params = new URLSearchParams(location.search);
    var attr = {};
    var fromCampaign = false;

    ['source', 'medium', 'campaign', 'content', 'term', 'id'].forEach(function (k) {
      var v = params.get('utm_' + k);
      if (v) { attr[k] = v.slice(0, 150); fromCampaign = true; }
    });

    var fbclid = params.get('fbclid');
    if (fbclid) { attr.fbclid = fbclid.slice(0, 500); fromCampaign = true; }
    var gclid = params.get('gclid') || params.get('gbraid') || params.get('wbraid');
    if (gclid) { attr.gclid = gclid.slice(0, 500); fromCampaign = true; }

    // _fbc dal clic sull'annuncio, anche se il Pixel è bloccato; nuovo clic = nuovo _fbc.
    if (fbclid && getCookie('_fbc').split('.').slice(3).join('.') !== fbclid) {
      setCookie('_fbc', 'fb.1.' + Date.now() + '.' + fbclid, days, true);
    }
    // _fbp: se manca lo creiamo qui (il Pixel lo riusa).
    if (!getCookie('_fbp')) {
      setCookie('_fbp', 'fb.1.' + Date.now() + '.' + Math.floor(1e9 + Math.random() * 9e9), days, true);
    }

    var refHost = '';
    try { refHost = document.referrer ? new URL(document.referrer).hostname : ''; } catch (e) { refHost = ''; }
    var external = refHost && refHost !== location.hostname;

    // Navigazione interna o accesso diretto: si tiene l'ultima provenienza nota.
    if (!fromCampaign && !external) return;

    if (external) attr.ref = refHost.slice(0, 150);
    attr.lp = location.pathname.slice(0, 150);
    attr.ts = Math.floor(Date.now() / 1000);

    setCookie('stf_attr', JSON.stringify(attr), days, false);
  }

  function sendPageView() {
    if (pvSent || !cfg.ajax || !window.StaffettaPV || !navigator.sendBeacon) return;
    pvSent = true;
    var data = new FormData();
    data.append('action', 'staf_pageview');
    data.append('staf_event_id', window.StaffettaPV);
    data.append('staf_fbp', getCookie('_fbp'));
    data.append('staf_fbc', getCookie('_fbc'));
    data.append('referrer', location.href);
    navigator.sendBeacon(cfg.ajax, data);
  }

  // ── Google Analytics 4 ────────────────────────────────────────────────────
  var ga = cfg.ga4 || null;
  var gaGranted = false;

  function gaHasConsent() {
    if (!cfg.consentRequired) return true;
    if (typeof window.wp_has_consent === 'function') return window.wp_has_consent(ga.category);
    return false;
  }

  var gaQueue = [];
  var gaWaiting = false;

  /**
   * Il tag GA4 può arrivare dopo Staffetta (es. sbloccato dal banner cookie
   * insieme al consenso): gli eventi aspettano gtag() fino a 15 secondi.
   */
  function gaSend(entry) {
    window.gtag('event', entry.name, entry.params);
    var p = {};
    for (var k in entry.params) if (k !== 'send_to' && Object.prototype.hasOwnProperty.call(entry.params, k)) p[k] = entry.params[k];
    logBrowser('ga4_web', entry.name, entry.id, p, ga.platform === 'woo' ? 'woocommerce' : ga.platform, gaGranted);
  }

  function gaFlush() {
    if (typeof window.gtag === 'function') {
      while (gaQueue.length) gaSend(gaQueue.shift());
      gaWaiting = false;
      return;
    }
    gaWaiting = true;
    var tries = 0;
    var timer = setInterval(function () {
      tries++;
      if (typeof window.gtag === 'function' || tries > 30) {
        clearInterval(timer);
        if (typeof window.gtag === 'function') {
          while (gaQueue.length) gaSend(gaQueue.shift());
        } else {
          gaQueue = [];
        }
        gaWaiting = false;
      }
    }, 500);
  }

  /**
   * Con il tag di Staffetta in Consent Mode avanzato gli eventi partono anche
   * prima del consenso: gtag li manda senza cookie finché il visitatore non
   * accetta. Negli altri casi aspettano il consenso.
   */
  function gaCanSend() {
    return gaGranted || (ga && ga.load && ga.mode === 'advanced');
  }

  function gaEvent(name, params, id) {
    if (!ga || !gaCanSend()) return;
    var p = { send_to: ga.id };
    for (var k in params) if (Object.prototype.hasOwnProperty.call(params, k)) p[k] = params[k];
    gaQueue.push({ name: name, params: p, id: id || newId() });
    if (!gaWaiting) gaFlush();
  }

  function gaItems(items) {
    var value = 0;
    items.forEach(function (i) { value += (Number(i.price) || 0) * (Number(i.quantity) || 1); });
    return { currency: ga.currency, value: Math.round(value * 100) / 100, items: items };
  }

  function gaPageParams() {
    var p = gaItems(ga.items || []);
    if (ga.coupon) p.coupon = ga.coupon;
    return p;
  }

  /** Prodotto o corso della pagina, con il prezzo preparato dal server. */
  function gaItem(id, qty) {
    var base = (ga && ga.catalog && ga.catalog[String(id)]) || { item_id: String(id) };
    var item = {};
    for (var k in base) if (Object.prototype.hasOwnProperty.call(base, k) && k !== 'index') item[k] = base[k];
    item.quantity = qty || 1;
    return item;
  }

  function gaAddToCart(id, qty, eventId) {
    if (!ga || !id) return;
    gaEvent('add_to_cart', gaItems([gaItem(id, qty)]), eventId);
  }

  function gaPage() {
    if (!ga || !ga.page) return;
    var p = gaPageParams();
    if (ga.page === 'view_item_list') {
      p = { item_list_name: ga.list || '', items: ga.items || [] };
      if (!p.items.length) return;
    } else if (!p.items.length) {
      return;
    }
    // Stesso event_id di ViewContent e InitiateCheckout del Pixel.
    gaEvent(ga.page, p, ga.page === 'view_item' ? actionId('view') : (ga.page === 'begin_checkout' ? actionId('checkout') : null));
  }

  /** Consenso pubblicitario per Google (ad_storage, ad_user_data, ad_personalization). */
  function gaAds(allowed) {
    if (!ga || !ga.load || !cfg.consentRequired || typeof window.gtag !== 'function') return;
    var v = allowed ? 'granted' : 'denied';
    window.gtag('consent', 'update', { ad_storage: v, ad_user_data: v, ad_personalization: v });
  }

  var gaPageSent = false;

  function gaPageOnce() {
    if (gaPageSent) return;
    gaPageSent = true;
    gaPage();
  }

  function gaGrant() {
    if (!ga || gaGranted) return;
    gaGranted = true;
    // Tag caricato da Staffetta: consenso aggiornato e, in Consent Mode di
    // base, gtag.js caricato solo ora.
    if (ga.load && cfg.consentRequired && typeof window.gtag === 'function') {
      window.gtag('consent', 'update', { analytics_storage: 'granted' });
      if (typeof window.wp_has_consent === 'function' && window.wp_has_consent(ga.ads || 'marketing')) gaAds(true);
      if (window.StaffettaGA && !document.querySelector('script[src^="https://www.googletagmanager.com/gtag/js"]')) {
        var s = document.createElement('script');
        s.async = true;
        s.src = window.StaffettaGA;
        document.head.appendChild(s);
      }
    }
    gaPageOnce();
  }

  function gaPaymentInfo(method, eventId) {
    if (!ga || !method || method === 'free' || ga.page !== 'begin_checkout') return;
    var p = gaPageParams();
    p.payment_type = method;
    gaEvent('add_payment_info', p, eventId);
  }

  // WooCommerce: aggiunte al carrello (AJAX dalle liste e form del prodotto)
  // e invio del checkout.
  if (ga && ga.platform === 'woo') {
    if (window.jQuery) {
      window.jQuery(document.body).on('added_to_cart', function (e, fragments, hash, $button) {
        if (!$button || !$button.data) return;
        gaAddToCart($button.data('product_id'), Number($button.data('quantity')) || 1);
      });
    }
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || !form.classList) return;
      if (form.classList.contains('cart') && !form.closest('.woocommerce-cart-form')) {
        var variation = form.querySelector('input[name="variation_id"]');
        var product = form.querySelector('[name="add-to-cart"]');
        var qty = form.querySelector('input[name="quantity"]');
        var id = (variation && Number(variation.value)) ? variation.value : (product && product.value);
        gaAddToCart(id, qty ? Number(qty.value) || 1 : 1);
      } else if (form.classList.contains('checkout')) {
        var m = form.querySelector('input[name="payment_method"]:checked');
        gaPaymentInfo(m && m.value);
      }
    }, true);
  }

  // ── Tutor LMS ─────────────────────────────────────────────────────────────
  var tutor = cfg.tutor || null;
  var tutorGa = ga && ga.platform === 'tutor';

  function track(name, data, id, source) {
    if (cfg.pixel && typeof window.fbq === 'function') {
      window.fbq('track', name, data || {}, { eventID: id });
      logBrowser('browser', name, id, data, source || 'tutor', true);
    }
  }

  function tutorData(course) {
    var d = tutor.data || {};
    if (course && String(course) !== String(tutor.course) && tutor.page !== 'checkout') {
      return { content_ids: [String(course)], content_type: 'product', currency: d.currency };
    }
    return d;
  }

  function tutorEvent(name, course, id) {
    if (!tutor || !granted) return;
    id = id || newId();
    track(name, tutorData(course), id);
    if (!tutor.ajax || !navigator.sendBeacon) return;
    var data = new FormData();
    data.append('action', 'staf_event');
    data.append('staf_name', name);
    data.append('staf_event_id', id);
    data.append('staf_course', course || '');
    data.append('staf_fbp', getCookie('_fbp'));
    data.append('staf_fbc', getCookie('_fbc'));
    data.append('referrer', location.href);
    navigator.sendBeacon(tutor.ajax, data);
  }

  function tutorPage() {
    if (!tutor) return;
    if (tutor.page === 'course' && tutor.course) tutorEvent('ViewContent', tutor.course, actionId('view'));
    if (tutor.page === 'checkout') tutorEvent('InitiateCheckout', 0, actionId('checkout'));
  }

  if (tutor || tutorGa) {
    // AddToCart: Tutor sostituisce il pulsante con "Vedi carrello" quando
    // l'aggiunta riesce; il server controlla che il corso sia davvero nel carrello.
    var pending = null;
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('.tutor-native-add-to-cart') : null;
      if (btn && btn.dataset.courseId) pending = { course: btn.dataset.courseId, until: Date.now() + 20000 };
    }, true);
    if (typeof MutationObserver === 'function') {
      new MutationObserver(function () {
        if (!pending) return;
        if (Date.now() > pending.until) { pending = null; return; }
        if (document.querySelector('[data-cy="tutor-native-view-cart"]')) {
          var course = pending.course;
          pending = null;
          var cartId = newId();
          tutorEvent('AddToCart', course, cartId);
          gaAddToCart(course, 1, cartId);
        }
      }).observe(document.documentElement, { childList: true, subtree: true });
    }

    // AddPaymentInfo: all'invio del checkout l'event_id va nel form, così
    // l'evento del server (creato con l'ordine) ha lo stesso del Pixel.
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || form.id !== 'tutor-checkout-form') return;
      var method = form.querySelector('[name="payment_method"]:checked') || form.querySelector('[name="payment_method"]');
      if (!method || !method.value || method.value === 'free') return;
      var id = newId();
      gaPaymentInfo(method.value, id);
      if (!granted || !tutor) return;
      var field = form.querySelector('input[name="staf_api_id"]');
      if (!field) {
        field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'staf_api_id';
        form.appendChild(field);
      }
      field.value = id;
      track('AddPaymentInfo', tutor.data || {}, id);
    }, true);
  }

  function grant() {
    if (granted) return;
    granted = true;
    capture();
    if (cfg.pixel && cfg.consentRequired && typeof window.fbq === 'function') {
      window.fbq('consent', 'grant');
    }
    sendPageView();
    tutorPage();
  }

  // Se wp-consent-api.js non è ancora caricato, wp_has_consent non esiste:
  // si riprova a DOMContentLoaded e a load prima di aspettare il clic sul banner.
  function checkConsent() {
    if (!granted && hasConsent()) grant();
    if (ga && !gaGranted && gaHasConsent()) gaGrant();
  }

  checkConsent();
  // Consent Mode avanzato: l'evento della pagina parte subito, senza cookie
  // finché non c'è il consenso.
  if (ga && !gaGranted && gaCanSend()) gaPageOnce();
  if ((!granted || (ga && !gaGranted)) && cfg.consentRequired && typeof window.wp_has_consent !== 'function') {
    document.addEventListener('DOMContentLoaded', checkConsent);
    window.addEventListener('load', checkConsent);
  }

  document.addEventListener('wp_listen_for_consent_change', function (e) {
    var changed = (e && e.detail) || {};
    if (changed[category] === 'allow') grant();
    if (ga && changed[ga.category] === 'allow') gaGrant();
    if (ga && gaGranted && changed[ga.ads || 'marketing']) gaAds(changed[ga.ads || 'marketing'] === 'allow');
  });

  // ── Form di Elementor 4 ───────────────────────────────────────────────────
  if (!cfg.forms) return;

  var ids = typeof WeakMap === 'function' ? new WeakMap() : null;

  document.addEventListener('elementor/atomic-form/before-submit', function (e) {
    if (!ids || !e.detail || typeof e.detail.addFields !== 'function') return;
    var id = newId();
    ids.set(e.target, id);
    e.detail.addFields({ staf_event_id: id, staf_fbp: getCookie('_fbp'), staf_fbc: getCookie('_fbc') });
  });

  document.addEventListener('elementor/atomic-form/submit-success', function (e) {
    if (!ids) return;
    var id = ids.get(e.target);
    ids.delete(e.target);
    if (!id || (e.detail && e.detail.agentInvoked)) return;
    if (cfg.pixel && typeof window.fbq === 'function') {
      window.fbq('track', 'Lead', {}, { eventID: id });
      logBrowser('browser', 'Lead', id, {}, 'elementor', true);
    }
  });
})();
