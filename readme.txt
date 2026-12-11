=== Staffetta ===
Contributors: soluzionewp
Tags: conversions api, meta pixel, google analytics 4, server-side tracking, woocommerce, tutor lms
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.5.7
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Meta Pixel and Conversions API, passed hand to hand: every key event from browser and server, deduplicated, with a dashboard of results.

== Description ==

Ad blockers, cookie restrictions and iOS privacy rules mean your Meta Pixel misses a growing share of conversions. Staffetta sends each key event on two lanes: from the visitor's browser through the Pixel, and from your server through the Meta Conversions API. Both carry the same event ID, so Meta counts each event once.

= What it tracks =

* Page views, from the browser and from the server (the server copy needs the Pixel turned on)
* Leads from Elementor 4 forms (Elementor Pro)
* Purchases from WooCommerce and from Tutor LMS with any gateway, Paddle, Stripe and PayPal included
* The Tutor LMS buying journey: ViewContent on the course page, AddToCart, InitiateCheckout on the checkout page and AddPaymentInfo when the checkout is sent, each from browser and server with the same event ID
* Free course enrollments in Tutor LMS, as CompleteRegistration
* Google Analytics 4 ecommerce events for Tutor LMS and WooCommerce: view_item_list, view_item, add_to_cart, view_cart, begin_checkout and add_payment_info from the browser through the GA4 tag already on the site, purchase and refund from the server through the Measurement Protocol, tied to the visitor's GA4 session

Each source switches on only when its plugin is active on the site, so nothing fires where it should not.

= Better matching, more attributed results =

Staffetta sends customer data hashed with SHA-256: email, phone with international prefix, name, city, postcode, country and customer ID, plus IP address and browser. It also stores the Facebook click ID when the visitor clicks an ad, with the time of the click, and passes it with later events. Meta can then link more conversions to your ads.

= See what really happens =

A dashboard shows which events were sent, where they came from, which campaigns and UTM sources generated them, and how Meta answered. The Pages and Sources views count events per page and per UTM combination. The event log lets you filter, open any event, read Meta's response and send it again with one click.

= Privacy and reliability =

When the WP Consent API is active, the Pixel, the attribution cookies and the server events wait for the visitor's consent in the category you choose. Personal data is hashed before it leaves your site. When Action Scheduler is available (it ships with WooCommerce), events are sent in the background and temporary errors from Meta are retried up to three times.

== Changelog ==

= 0.5.7 =
* Prestazioni: le chiamate in background che partono a ogni visita (PageView dal server, eventi di Tutor, registro degli eventi del browser) non caricano più l'area di amministrazione di WordPress né gli admin_init degli altri plugin. Indirizzo e campi restano gli stessi, quindi funzionano anche le pagine in cache.
* Prestazioni: una query in meno a ogni pagina (la versione del database ora è caricata con le altre impostazioni) e due in meno a ogni pagina per gli utenti collegati (gli eventi del Pixel rimandati alla pagina dopo stanno nei dati dell'utente invece che in un transient).
* Prestazioni: ogni invio a Meta scrive l'esito con una sola query invece di due o tre; sui server LiteSpeed la risposta al browser si chiude prima dell'invio a Meta, come già con PHP-FPM.
* Prestazioni: nelle pagine di Tutor LMS carrello, pagina di checkout e prezzi dei corsi si leggono una volta sola per il Pixel e per GA4.
* Prestazioni nel browser: un solo timer per controllare le richieste uscite verso Meta e Google, e l'osservatore della pagina per l'aggiunta al carrello di Tutor è acceso solo dopo il clic sul pulsante.

= 0.5.6 =
* Pixel di Meta con il consenso richiesto: a chi aveva già accettato i cookie il Pixel a volte non mandava niente, né il PageView né gli altri eventi della pagina. Staffetta dava il consenso al Pixel prima che la libreria di Meta fosse caricata e quel consenso andava perso. Ora lo ripete appena la libreria è pronta. Il server mandava comunque gli eventi a Meta.
* Registro eventi: per le richieste del Pixel Staffetta aspetta fino a 10 secondi invece di 5 e riconosce anche quelle mandate in POST (indirizzi lunghi); prima risultavano "Richiesta non vista".

= 0.5.5 =
* GA4 con il tag di Staffetta e il consenso richiesto: la page_view parte solo quando il visitatore dà il consenso per GA4, anche sulla pagina in cui accetta. Prima partiva subito senza cookie e GA4 non la mostrava nei report, quindi la prima pagina di chi accettava andava persa.
* Registro eventi: il consenso di un evento GA4 è quello della richiesta partita davvero (parametro gcs), non quello di qualche secondo dopo. Un evento partito prima del clic su "Accetta" ora risulta senza consenso.
* Registro eventi: per le richieste GA4 Staffetta aspetta fino a 10 secondi invece di 5, perché gtag raggruppa gli eventi e a volte li manda dopo 5 secondi; prima risultavano "Richiesta non vista" anche se erano partiti.
* Registro eventi: con il consenso richiesto, una page_view assente risulta "Non partito" (manca il consenso per GA4) invece di "Partito dal browser".

= 0.5.4 =
* Registro eventi: quando di un'azione c'è solo la riga GA4 (es. visitatore senza consenso marketing), Meta · server e Meta · browser ora dicono "Non partito" invece di "Non previsto": view_item, begin_checkout e gli altri eventi GA4 hanno un evento Meta corrispondente.

= 0.5.3 =
* Nel registro ora ci sono anche PageView del Pixel e page_view di GA4 dal browser, con lo stesso event_id del PageView del server. Arrivano con la chiamata staf_pageview che c'era già: nessuna richiesta in più.
* Per ogni evento del browser Staffetta controlla che la richiesta a Meta (facebook.com/tr con l'event_id) o a Google (/g/collect) sia uscita davvero, guardando le richieste di rete della pagina; per GA4 vale anche event_callback di gtag. Se non la vede (ad blocker, pagina chiusa subito) la riga dice "Richiesta non vista".
* Destinazioni senza riga spiegate: Partito dal browser, Non previsto, Spento, Non partito.

= 0.5.2 =
* Registro eventi riorganizzato per azione: una riga per ogni acquisto, aggiunta al carrello, Lead… con le quattro destinazioni (Meta · server, Meta · browser, GA4 · server, GA4 · browser) e, aprendola, l'esito e la risposta di ognuna (HTTP, events_received, fbtrace_id, errore).
* Gli eventi passati al Pixel e a gtag dal browser (tranne PageView e page_view) ora finiscono nel registro, con lo stesso event_id dell'evento server della stessa azione. Acquisti e rimborsi GA4 sono legati all'ordine.
* Filtro "Canale" con le quattro destinazioni.

= 0.5.1 =
* Google Analytics 4 caricato da Staffetta ("Carica il tag GA4"), con page_view e misurazione avanzata dello stream, e Consent Mode a scelta: avanzato (predefinito: il tag parte sempre con i consensi "denied" e senza consenso manda solo segnali senza cookie) o di base (gtag.js caricato da staffetta.js solo dopo il consenso, come il Pixel). Complianz non blocca il tag di Staffetta.
* Il consenso statistiche aggiorna analytics_storage, quello marketing ad_storage, ad_user_data e ad_personalization.
* Impostazioni divise in schede: Generale (interruttore, dry-run, consenso, sorgenti, registro), Meta (nuovo interruttore che spegne Conversions API e Pixel, collegamento, Pixel, consenso) e Google Analytics 4 (interruttore, collegamento, tag, Consent Mode, consenso), ognuna con la sua prova.

= 0.5.0 =
* Google Analytics 4: eventi ecommerce raccomandati per Tutor LMS e WooCommerce. Dal browser, con il tag GA4 già presente (es. Site Kit) o caricato da Staffetta: view_item_list, view_item, add_to_cart, view_cart, begin_checkout, add_payment_info. Dal server, con il Measurement Protocol: purchase quando l'ordine è pagato (anche dal webhook di Paddle) e refund quando viene rimborsato, legati a client_id e sessione GA4 del cliente letti al checkout.
* Consenso GA4 con la WP Consent API, categoria a scelta (di default "statistics"), come per il Pixel.
* Impostazioni: nuova sezione Google Analytics 4 e pulsante "Prova GA4" (endpoint di debug). Registro: canale GA4 con filtro e nuovo invio.

= 0.4.2 =
* Consenso: staffetta.js si carica dopo lo script della WP Consent API e, se non lo trova ancora, ricontrolla il consenso a pagina caricata. Prima, dalla seconda pagina dopo "Accetta", il Pixel restava in pausa.
* Complianz: il codice base del Pixel non viene più bloccato quando Staffetta controlla il consenso (lo mette già in pausa e lo sblocca da sola). Prima, al clic su "Accetta", il Pixel poteva restare in pausa.

= 0.4.1 =
* Pixel: spento il PageView automatico che Meta manda quando la pagina cambia indirizzo senza ricaricarsi (es. il pagamento Paddle). Così su ogni pagina c'è un solo PageView, quello di Staffetta con il suo event_id.
* Tutor: la pagina che apre il pagamento dopo "Paga" non ripete l'InitiateCheckout.

= 0.4.0 =
* Tutor LMS: ViewContent sulla pagina del corso, AddToCart, InitiateCheckout sulla pagina di checkout e AddPaymentInfo all'invio del pagamento, dal Pixel e dal server con lo stesso event_id (funziona anche con le pagine in cache).
* Impostazioni: tra le sorgenti c'è la riga "PageView dal browser", accesa quando è acceso il Pixel.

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
