=== Staffetta ===
Contributors: soluzionewp
Tags: conversions api, meta pixel, server-side tracking, woocommerce, tutor lms, elementor
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.3.1
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Eventi di conversione a Meta dal server (Conversions API) e dal browser (Pixel), deduplicati, con dashboard di provenienza ed esito.

== Description ==

Staffetta passa gli eventi a Meta su due corsie, server e browser, con lo stesso event_id: Meta tiene un solo evento e recupera le conversioni perse per ad blocker e restrizioni dei browser.

* **Sorgenti**: WooCommerce (Purchase), Tutor LMS con qualunque gateway, Paddle compreso (Purchase e iscrizione ai corsi gratuiti come CompleteRegistration), form di Elementor 4 (Lead) e PageView dal server.
* **Pixel nel browser** (opzionale) con PageView e gli stessi eventi del server, eventi automatici spenti, advanced matching per gli utenti loggati.
* **PageView dal server** con lo stesso event_id del Pixel, mandato in background dal browser: funziona anche con le pagine in cache.
* **Pagine e Provenienza**: contatori giornalieri per pagina e per combinazione di UTM, con il tasso di conversione sulle visite.
* **Match quality**: email, telefono con prefisso internazionale, nome, cognome, città, provincia, CAP, paese, ID cliente (tutti hashati SHA-256), IP, browser, _fbp e _fbc con l'orario reale del clic.
* **Consenso**: con la WP Consent API attiva, Pixel, cookie di attribuzione ed eventi server partono solo con il consenso della categoria scelta.
* **Attribuzione**: salva utm_*, fbclid, referrer e pagina d'arrivo (ultimo tocco, funziona anche con la cache di pagina) e li collega a ogni evento.
* **Affidabilità**: invio in background con Action Scheduler e fino a 3 tentativi per gli errori temporanei di Meta.
* **Dashboard**: eventi al giorno, esito di Meta, tipi di evento, sorgenti, traffico, campagne con acquisti e valore, qualità del match, errori più frequenti.
* **Registro eventi** filtrabile con risposta di Meta (fbtrace_id), provenienza, dati di match e payload; pulsante per inviare di nuovo.
* **Evento di test** dalla pagina impostazioni, modalità dry-run, conservazione dei dati configurabile.

== Changelog ==

= 0.3.1 =
* Le sorgenti WooCommerce, Tutor LMS e form di Elementor restano spente, e non si possono accendere, finché il loro plugin non è attivo sul sito.

= 0.3.0 =
* Unite le funzioni di Staffetta 0.9: Lead dai form di Elementor 4, PageView dal server con sendBeacon, Pixel con eventi automatici spenti, pagine "Pagine" e "Provenienza (UTM)".
* Importazione automatica dei dati della 0.9: impostazioni (Pixel e server restano accesi), log degli invii nel registro eventi, contatori per pagina e per UTM. Le tabelle della 0.9 restano come copia.
* Il registro tiene gli ultimi 20.000 PageView e ne toglie IP e browser dopo l'invio; i contatori restano per tutto il periodo di conservazione.
* Gli UTM degli eventi vengono dall'indirizzo della pagina o, se mancano, dall'ultima campagna d'arrivo; riconosce anche gclid.
* Registro: tempo di risposta di Meta, eventi di test segnati a parte (non entrano nei contatori).
* Graph API predefinita v27.0.

= 0.2.0 =
* Rinominato da SWP Server Track a Staffetta (impostazioni migrate in automatico).
* Pixel nel browser con deduplica, Tutor LMS, consenso, match quality, attribuzione campagne, nuovi tentativi, nuovo backend con dashboard e registro eventi.
* Corretto: il contesto (IP, browser, cookie) ora è quello del cliente salvato al checkout, non quello dell'admin o del webhook.
* Corretto: _fbc porta l'orario del clic e non quello dell'acquisto.
* Graph API predefinita v26.0.

= 0.1.0 =
* Primo incremento: WooCommerce Purchase → Meta CAPI, hashing PII, invio asincrono, dry-run, diagnostica.
