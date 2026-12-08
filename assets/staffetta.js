/**
 * Staffetta – attribuzione e consenso nel browser.
 *
 * - All'arrivo da una campagna salva utm_*, fbclid, referrer e pagina d'atterraggio
 *   nel cookie "stf_attr" (ultimo tocco), e scrive _fbc con l'ora del clic.
 * - Funziona anche con le pagine servite dalla cache.
 * - Con la WP Consent API attiva scrive i cookie e sblocca il Pixel solo dopo
 *   il consenso della categoria scelta.
 */
(function () {
  'use strict';

  var cfg = window.StaffettaCfg || {};
  var category = cfg.category || 'marketing';
  var days = cfg.days || 90;
  var done = false;

  function hasConsent() {
    if (!cfg.consentRequired) return true;
    if (typeof window.wp_has_consent === 'function') return window.wp_has_consent(category);
    return false;
  }

  function setCookie(name, value, d) {
    var expires = new Date(Date.now() + d * 864e5).toUTCString();
    document.cookie = name + '=' + encodeURIComponent(value) + ';expires=' + expires +
      ';path=/;SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '');
  }

  function getCookie(name) {
    var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.$?*|{}()[\]\\/+^]/g, '\\$&') + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : '';
  }

  function capture() {
    if (done) return;
    done = true;

    var params = new URLSearchParams(location.search);
    var attr = {};
    var fromCampaign = false;

    ['source', 'medium', 'campaign', 'content', 'term', 'id'].forEach(function (k) {
      var v = params.get('utm_' + k);
      if (v) { attr[k] = v.slice(0, 150); fromCampaign = true; }
    });

    var fbclid = params.get('fbclid');
    if (fbclid) { attr.fbclid = fbclid.slice(0, 500); fromCampaign = true; }

    var refHost = '';
    try { refHost = document.referrer ? new URL(document.referrer).hostname : ''; } catch (e) { refHost = ''; }
    var external = refHost && refHost !== location.hostname;

    // Navigazione interna o accesso diretto: si tiene l'ultima provenienza nota.
    if (!fromCampaign && !external) return;

    if (external) attr.ref = refHost.slice(0, 150);
    attr.lp = location.pathname.slice(0, 150);
    attr.ts = Math.floor(Date.now() / 1000);

    setCookie('stf_attr', JSON.stringify(attr), days);

    if (fbclid && !getCookie('_fbc')) {
      setCookie('_fbc', 'fb.1.' + Date.now() + '.' + fbclid, days);
    }
  }

  function grant() {
    capture();
    if (cfg.pixel && cfg.consentRequired && typeof window.fbq === 'function') {
      window.fbq('consent', 'grant');
    }
  }

  if (hasConsent()) {
    grant();
  }

  document.addEventListener('wp_listen_for_consent_change', function (e) {
    var changed = (e && e.detail) || {};
    if (changed[category] === 'allow') grant();
  });
})();
