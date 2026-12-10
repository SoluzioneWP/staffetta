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

  // ── Tutor LMS ─────────────────────────────────────────────────────────────
  var tutor = cfg.tutor || null;

  function track(name, data, id) {
    if (cfg.pixel && typeof window.fbq === 'function') {
      window.fbq('track', name, data || {}, { eventID: id });
    }
  }

  function tutorData(course) {
    var d = tutor.data || {};
    if (course && String(course) !== String(tutor.course) && tutor.page !== 'checkout') {
      return { content_ids: [String(course)], content_type: 'product', currency: d.currency };
    }
    return d;
  }

  function tutorEvent(name, course) {
    if (!tutor || !granted) return;
    var id = newId();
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
    if (tutor.page === 'course' && tutor.course) tutorEvent('ViewContent', tutor.course);
    if (tutor.page === 'checkout') tutorEvent('InitiateCheckout', 0);
  }

  if (tutor) {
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
          tutorEvent('AddToCart', course);
        }
      }).observe(document.documentElement, { childList: true, subtree: true });
    }

    // AddPaymentInfo: all'invio del checkout l'event_id va nel form, così
    // l'evento del server (creato con l'ordine) ha lo stesso del Pixel.
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!granted || !form || form.id !== 'tutor-checkout-form') return;
      var method = form.querySelector('[name="payment_method"]:checked') || form.querySelector('[name="payment_method"]');
      if (!method || !method.value || method.value === 'free') return;
      var id = newId();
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
  }

  checkConsent();
  if (!granted && cfg.consentRequired && typeof window.wp_has_consent !== 'function') {
    document.addEventListener('DOMContentLoaded', checkConsent);
    window.addEventListener('load', checkConsent);
  }

  document.addEventListener('wp_listen_for_consent_change', function (e) {
    var changed = (e && e.detail) || {};
    if (changed[category] === 'allow') grant();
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
    }
  });
})();
