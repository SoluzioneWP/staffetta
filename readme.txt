=== SWP Server Track ===
Contributors: soluzionewp
Tags: conversions api, server-side tracking, meta capi, woocommerce, facebook
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Invio server-side degli eventi di conversione alle piattaforme pubblicitarie. Primo modulo: WooCommerce Purchase verso Meta Conversions API.

== Description ==

SWP Server Track invia gli eventi di conversione direttamente dal server alle API delle piattaforme pubblicitarie, riducendo la perdita di dati dovuta ad ad blocker, ITP e restrizioni dei browser.

Modulo attuale (v0.1.0):

* Evento **Purchase** di WooCommerce inviato a **Meta Conversions API (CAPI)**.
* **Hashing SHA-256** dei dati identificativi (email, telefono) prima dell'invio.
* Raccolta dei parametri di match: IP, user agent, `_fbp`, `_fbc` (ricostruito da `fbclid`).
* Invio **asincrono** tramite Action Scheduler (non blocca il checkout).
* **Deduplicazione**: `event_id` stabile per ordine (salvato in order meta).
* Modalità **dry-run**: registra il payload senza inviarlo, per test senza credenziali.
* Pannello di **diagnostica** con gli ultimi eventi ed esiti.

In roadmap: Google (GA4 Measurement Protocol + Google Ads), altri eventi, Consent Mode v2, eventi personalizzati.

== Changelog ==

= 0.1.0 =
* Primo incremento: WooCommerce Purchase → Meta CAPI, hashing PII, invio asincrono, dry-run, diagnostica.
