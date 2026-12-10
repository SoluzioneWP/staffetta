<?php

if (! defined('ABSPATH')) {
  exit;
}

/** @var array $s */
$opt  = Staffetta_Settings::OPTION;
$name = static fn(string $k) => esc_attr($opt . '[' . $k . ']');

$panels = [
  'general' => __('Generale', 'staffetta'),
  'meta'    => __('Meta (Pixel e Conversions API)', 'staffetta'),
  'ga4'     => __('Google Analytics 4', 'staffetta'),
];
$panel = sanitize_key($_GET['tab'] ?? 'general'); // phpcs:ignore WordPress.Security.NonceVerification
$panel = isset($panels[$panel]) ? $panel : 'general';
$show  = static fn(string $p) => $p === $panel ? '' : ' hidden';

$test_id = (int) ($_GET['stf_event'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification
$test    = $test_id ? Staffetta_Events::get($test_id) : null;

$categories = ['marketing', 'statistics', 'statistics-anonymous', 'preferences', 'functional'];

/** Stato di un canale per la pillola in testa alla sua scheda. */
$meta_state = ! $s['meta_enabled'] ? ['off', __('Spento', 'staffetta')]
  : ($s['pixel_id'] === '' || $s['access_token'] === '' ? ['warn', __('Mancano Pixel ID o token', 'staffetta')] : ['ok', __('Attivo', 'staffetta')]);
$ga4_state  = ! $s['ga4_enabled'] ? ['off', __('Spento', 'staffetta')]
  : ($s['ga4_measurement_id'] === '' ? ['warn', __('Manca il Measurement ID', 'staffetta')]
  : ($s['ga4_api_secret'] === '' ? ['warn', __('Senza API secret: solo eventi dal browser', 'staffetta')] : ['ok', __('Attivo', 'staffetta')]));

$checks = [
  [
    'ok'    => function_exists('as_enqueue_async_action'),
    'label' => __('Action Scheduler', 'staffetta'),
    'yes'   => __('Invii in background e nuovi tentativi automatici.', 'staffetta'),
    'no'    => __('Non trovato: gli eventi partono subito, senza nuovi tentativi (arriva con WooCommerce).', 'staffetta'),
  ],
  [
    'ok'    => class_exists('WooCommerce'),
    'label' => 'WooCommerce',
    'yes'   => __('Rilevato: eventi dagli ordini.', 'staffetta'),
    'no'    => __('Non attivo.', 'staffetta'),
  ],
  [
    'ok'    => Staffetta_Tutor_Collector::available(),
    'label' => 'Tutor LMS',
    'yes'   => __('Rilevato: percorso d’acquisto, ordini Tutor e iscrizioni ai corsi gratuiti.', 'staffetta'),
    'no'    => __('Non attivo.', 'staffetta'),
  ],
  [
    'ok'    => Staffetta_Elementor_Collector::available(),
    'label' => 'Elementor Pro',
    'yes'   => __('Rilevato: Lead dai form di Elementor 4.', 'staffetta'),
    'no'    => __('Non attivo.', 'staffetta'),
  ],
  [
    'ok'    => Staffetta_Consent::api_active(),
    'label' => 'WP Consent API',
    'yes'   => __('Attiva: Staffetta rispetta il consenso del visitatore.', 'staffetta'),
    'no'    => __('Non attiva: nessun controllo del consenso. Se usi un banner cookie, installa WP Consent API.', 'staffetta'),
  ],
];

$sources = [
  'src_woocommerce'   => ['WooCommerce', __('Meta: Purchase quando l’ordine è pagato. GA4: percorso d’acquisto dal browser, purchase e refund dal server.', 'staffetta')],
  'src_tutor'         => ['Tutor LMS', __('Meta: ViewContent, AddToCart, InitiateCheckout, AddPaymentInfo e Purchase (Paddle, Stripe, PayPal…). GA4: view_item_list, view_item, add_to_cart, view_cart, begin_checkout, add_payment_info, purchase e refund.', 'staffetta')],
  'tutor_free_enroll' => [__('Iscrizioni gratuite Tutor', 'staffetta'), __('Meta: CompleteRegistration quando qualcuno si iscrive a un corso gratuito.', 'staffetta')],
  'src_elementor'     => [__('Form di Elementor', 'staffetta'), __('Meta: Lead quando un form di Elementor 4 viene inviato con successo, dal server e dal Pixel.', 'staffetta')],
];
?>
<nav class="stf-subtabs" role="tablist" aria-label="<?php esc_attr_e('Sezioni delle impostazioni', 'staffetta'); ?>">
  <?php foreach ($panels as $key => $label) :
    $state = $key === 'meta' ? $meta_state : ($key === 'ga4' ? $ga4_state : null); ?>
    <a href="<?php echo esc_url(add_query_arg('tab', $key, admin_url('admin.php?page=' . Staffetta_Admin::SLUG . '-settings'))); ?>"
      class="stf-subtab<?php echo $key === $panel ? ' is-active' : ''; ?>" role="tab" data-panel="<?php echo esc_attr($key); ?>"
      aria-selected="<?php echo $key === $panel ? 'true' : 'false'; ?>">
      <?php echo esc_html($label); ?>
      <?php if ($state) : ?><span class="stf-dot stf-dot--<?php echo esc_attr($state[0]); ?>" title="<?php echo esc_attr($state[1]); ?>"></span><?php endif; ?>
    </a>
  <?php endforeach; ?>
</nav>

<div class="stf-settings">
  <form method="post" action="options.php" class="stf-settings__form">
    <?php settings_fields('staffetta-settings'); ?>

    <?php // ─── Generale ─────────────────────────────────────────────── ?>
    <div class="stf-panel" data-panel="general"<?php echo $show('general'); ?>>
      <section class="stf-card">
        <h2><?php esc_html_e('Invio', 'staffetta'); ?></h2>
        <label class="stf-switch"><input type="checkbox" name="<?php echo $name('enabled'); ?>" value="1" <?php checked($s['enabled'], 1); ?>>
          <span><strong><?php esc_html_e('Staffetta attiva', 'staffetta'); ?></strong> — <?php esc_html_e('interruttore generale: spento, non parte nulla né verso Meta né verso GA4', 'staffetta'); ?></span></label>
        <label class="stf-switch"><input type="checkbox" name="<?php echo $name('dry_run'); ?>" value="1" <?php checked($s['dry_run'], 1); ?>>
          <span><strong><?php esc_html_e('Dry-run', 'staffetta'); ?></strong> — <?php esc_html_e('gli eventi dal server (Conversions API e Measurement Protocol) restano nel registro e non partono; quelli dal browser partono normalmente', 'staffetta'); ?></span></label>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Consenso', 'staffetta'); ?></h2>
        <div class="stf-field">
          <label for="stf_consent"><?php esc_html_e('Controllo del consenso', 'staffetta'); ?></label>
          <select id="stf_consent" name="<?php echo $name('consent_mode'); ?>">
            <option value="auto" <?php selected($s['consent_mode'], 'auto'); ?>><?php esc_html_e('Usa la WP Consent API quando è attiva (consigliato)', 'staffetta'); ?></option>
            <option value="off" <?php selected($s['consent_mode'], 'off'); ?>><?php esc_html_e('Non controllare il consenso', 'staffetta'); ?></option>
          </select>
          <p class="description"><?php esc_html_e('La categoria di consenso richiesta si sceglie per ogni canale, nelle schede Meta e Google Analytics 4.', 'staffetta'); ?></p>
        </div>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Sorgenti di eventi', 'staffetta'); ?></h2>
        <p class="description stf-card__intro"><?php esc_html_e('Da dove nascono gli eventi. Ogni sorgente alimenta i canali accesi (Meta, GA4).', 'staffetta'); ?></p>
        <?php foreach ($sources as $key => [$title, $desc]) :
          $on = Staffetta_Settings::source_available($key);
          ?>
          <label class="stf-switch<?php echo $on ? '' : ' is-disabled'; ?>"><input type="checkbox" name="<?php echo $name($key); ?>" value="1" <?php checked($on && $s[$key], true); ?> <?php disabled(! $on); ?>>
            <span><strong><?php echo esc_html($title); ?></strong> — <?php echo esc_html($desc); ?>
            <?php if (! $on) : ?><em class="stf-off-note"><?php echo esc_html(sprintf(__('%s non è attivo su questo sito: sorgente spenta.', 'staffetta'), Staffetta_Settings::PLUGIN_SOURCES[$key])); ?></em><?php endif; ?></span></label>
        <?php endforeach; ?>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Registro', 'staffetta'); ?></h2>
        <div class="stf-field">
          <label for="stf_retention"><?php esc_html_e('Conserva gli eventi per (giorni)', 'staffetta'); ?></label>
          <input type="number" id="stf_retention" class="small-text" min="7" max="730" name="<?php echo $name('retention_days'); ?>" value="<?php echo esc_attr($s['retention_days']); ?>">
          <p class="description"><?php esc_html_e('Il registro contiene IP e browser dei clienti: tienilo solo per il tempo che serve.', 'staffetta'); ?></p>
        </div>
      </section>
    </div>

    <?php // ─── Meta ─────────────────────────────────────────────────── ?>
    <div class="stf-panel" data-panel="meta"<?php echo $show('meta'); ?>>
      <section class="stf-card stf-card--channel">
        <div class="stf-card__head">
          <h2><?php esc_html_e('Meta', 'staffetta'); ?></h2>
          <span class="stf-pill stf-pill--<?php echo esc_attr($meta_state[0]); ?>"><?php echo esc_html($meta_state[1]); ?></span>
        </div>
        <label class="stf-switch"><input type="checkbox" name="<?php echo $name('meta_enabled'); ?>" value="1" <?php checked($s['meta_enabled'], 1); ?>>
          <span><strong><?php esc_html_e('Invia gli eventi a Meta', 'staffetta'); ?></strong> — <?php esc_html_e('Conversions API dal server e, se acceso qui sotto, Meta Pixel nel browser, con lo stesso event_id per la deduplica', 'staffetta'); ?></span></label>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Collegamento', 'staffetta'); ?></h2>
        <div class="stf-field">
          <label for="stf_pixel_id"><?php esc_html_e('Pixel ID (ID del dataset)', 'staffetta'); ?></label>
          <input type="text" id="stf_pixel_id" inputmode="numeric" class="regular-text" name="<?php echo $name('pixel_id'); ?>" value="<?php echo esc_attr($s['pixel_id']); ?>">
        </div>
        <div class="stf-field">
          <label for="stf_token"><?php esc_html_e('Access token della Conversions API', 'staffetta'); ?></label>
          <input type="password" id="stf_token" class="regular-text" name="<?php echo $name('access_token'); ?>" value="" autocomplete="new-password"
            placeholder="<?php echo $s['access_token'] !== '' ? esc_attr__('Token salvato: lascia vuoto per non cambiarlo', 'staffetta') : esc_attr__('Incolla il token', 'staffetta'); ?>">
          <?php if ($s['access_token'] !== '') : ?>
            <label class="stf-inline"><input type="checkbox" name="<?php echo $name('access_token_clear'); ?>" value="1"> <?php esc_html_e('Cancella il token salvato', 'staffetta'); ?></label>
          <?php endif; ?>
          <p class="description"><?php esc_html_e('Events Manager → il tuo dataset → Impostazioni → Conversions API → Genera token di accesso.', 'staffetta'); ?></p>
        </div>
        <div class="stf-field">
          <label for="stf_test_code"><?php esc_html_e('Test Event Code', 'staffetta'); ?></label>
          <input type="text" id="stf_test_code" class="regular-text" name="<?php echo $name('test_event_code'); ?>" value="<?php echo esc_attr($s['test_event_code']); ?>">
          <p class="description"><?php esc_html_e('Solo durante le prove: gli eventi compaiono in Events Manager → Test Events. Svuotalo quando vai in produzione.', 'staffetta'); ?></p>
        </div>
        <div class="stf-field">
          <label for="stf_api"><?php esc_html_e('Versione Graph API', 'staffetta'); ?></label>
          <input type="text" id="stf_api" style="width:110px" name="<?php echo $name('api_version'); ?>" value="<?php echo esc_attr($s['api_version']); ?>">
        </div>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Pixel nel browser', 'staffetta'); ?></h2>
        <label class="stf-switch"><input type="checkbox" name="<?php echo $name('pixel_browser'); ?>" value="1" <?php checked($s['pixel_browser'], 1); ?>>
          <span><strong><?php esc_html_e('Carica Meta Pixel', 'staffetta'); ?></strong> — <?php esc_html_e('PageView su ogni pagina e gli stessi eventi del server con lo stesso event_id, così Meta li deduplica', 'staffetta'); ?></span></label>
        <label class="stf-switch"><input type="checkbox" name="<?php echo $name('pixel_advanced'); ?>" value="1" <?php checked($s['pixel_advanced'], 1); ?>>
          <span><strong><?php esc_html_e('Advanced matching', 'staffetta'); ?></strong> — <?php esc_html_e('per gli utenti loggati passa al Pixel email, nome e ID cliente hashati', 'staffetta'); ?></span></label>
        <label class="stf-switch"><input type="checkbox" name="<?php echo $name('src_pageview'); ?>" value="1" <?php checked($s['src_pageview'], 1); ?>>
          <span><strong><?php esc_html_e('PageView anche dal server', 'staffetta'); ?></strong> — <?php esc_html_e('ogni visita parte anche dalla Conversions API, con lo stesso event_id del Pixel (serve il Pixel acceso)', 'staffetta'); ?></span></label>
        <p class="description stf-warn"><?php esc_html_e('Accendi il Pixel solo se non è già caricato da un altro plugin, dal tema o da Google Tag Manager: altrimenti i PageView vengono contati due volte.', 'staffetta'); ?></p>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Consenso per Meta', 'staffetta'); ?></h2>
        <div class="stf-field">
          <label for="stf_category"><?php esc_html_e('Categoria richiesta', 'staffetta'); ?></label>
          <select id="stf_category" name="<?php echo $name('consent_category'); ?>">
            <?php foreach ($categories as $k) : ?>
              <option value="<?php echo esc_attr($k); ?>" <?php selected($s['consent_category'], $k); ?>><?php echo esc_html($k); ?></option>
            <?php endforeach; ?>
          </select>
          <p class="description"><?php esc_html_e('Senza consenso il Pixel resta bloccato, i cookie di attribuzione non vengono scritti e l’evento server compare nel registro come “Senza consenso”, senza partire.', 'staffetta'); ?></p>
        </div>
      </section>
    </div>

    <?php // ─── Google Analytics 4 ───────────────────────────────────── ?>
    <div class="stf-panel" data-panel="ga4"<?php echo $show('ga4'); ?>>
      <section class="stf-card stf-card--channel">
        <div class="stf-card__head">
          <h2><?php esc_html_e('Google Analytics 4', 'staffetta'); ?></h2>
          <span class="stf-pill stf-pill--<?php echo esc_attr($ga4_state[0]); ?>"><?php echo esc_html($ga4_state[1]); ?></span>
        </div>
        <label class="stf-switch"><input type="checkbox" name="<?php echo $name('ga4_enabled'); ?>" value="1" <?php checked($s['ga4_enabled'], 1); ?>>
          <span><strong><?php esc_html_e('Invia gli eventi a GA4', 'staffetta'); ?></strong> — <?php esc_html_e('dal browser view_item_list, view_item, add_to_cart, view_cart, begin_checkout e add_payment_info; dal server purchase e refund (Tutor LMS e WooCommerce)', 'staffetta'); ?></span></label>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Collegamento', 'staffetta'); ?></h2>
        <div class="stf-field">
          <label for="stf_ga4_id"><?php esc_html_e('Measurement ID', 'staffetta'); ?></label>
          <input type="text" id="stf_ga4_id" class="regular-text" placeholder="G-XXXXXXXXXX" name="<?php echo $name('ga4_measurement_id'); ?>" value="<?php echo esc_attr($s['ga4_measurement_id']); ?>">
          <p class="description"><?php esc_html_e('GA4 → Amministrazione → Stream di dati → il tuo stream web.', 'staffetta'); ?></p>
        </div>
        <div class="stf-field">
          <label for="stf_ga4_secret"><?php esc_html_e('API secret del Measurement Protocol', 'staffetta'); ?></label>
          <input type="password" id="stf_ga4_secret" class="regular-text" name="<?php echo $name('ga4_api_secret'); ?>" value="" autocomplete="new-password"
            placeholder="<?php echo $s['ga4_api_secret'] !== '' ? esc_attr__('Secret salvato: lascia vuoto per non cambiarlo', 'staffetta') : esc_attr__('Incolla il secret', 'staffetta'); ?>">
          <?php if ($s['ga4_api_secret'] !== '') : ?>
            <label class="stf-inline"><input type="checkbox" name="<?php echo $name('ga4_api_secret_clear'); ?>" value="1"> <?php esc_html_e('Cancella il secret salvato', 'staffetta'); ?></label>
          <?php endif; ?>
          <p class="description"><?php esc_html_e('Stream di dati → il tuo stream web → Segreti API di Measurement Protocol → Crea. Senza secret partono solo gli eventi dal browser, non purchase e refund.', 'staffetta'); ?></p>
        </div>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Tag nel browser', 'staffetta'); ?></h2>
        <label class="stf-switch"><input type="checkbox" name="<?php echo $name('ga4_load_tag'); ?>" value="1" <?php checked($s['ga4_load_tag'], 1); ?>>
          <span><strong><?php esc_html_e('Carica il tag GA4', 'staffetta'); ?></strong> — <?php esc_html_e('page view, misurazione avanzata dello stream ed eventi ecommerce da un solo tag. Spento, Staffetta usa il tag già presente sul sito (Site Kit, tema).', 'staffetta'); ?></span></label>
        <div class="stf-field">
          <label for="stf_ga4_mode"><?php esc_html_e('Consent Mode', 'staffetta'); ?></label>
          <select id="stf_ga4_mode" name="<?php echo $name('ga4_consent_mode'); ?>">
            <option value="advanced" <?php selected($s['ga4_consent_mode'], 'advanced'); ?>><?php esc_html_e('Avanzato: il tag parte sempre, senza consenso manda solo segnali senza cookie', 'staffetta'); ?></option>
            <option value="basic" <?php selected($s['ga4_consent_mode'], 'basic'); ?>><?php esc_html_e('Di base: il tag parte solo dopo il consenso, come il Pixel', 'staffetta'); ?></option>
          </select>
          <p class="description"><?php esc_html_e('Vale solo con “Carica il tag GA4” acceso. Con l’avanzato GA4 stima le visite e le conversioni di chi non accetta.', 'staffetta'); ?></p>
        </div>
        <?php if (defined('GOOGLESITEKIT_VERSION')) : ?>
          <p class="description stf-warn"><?php esc_html_e('Site Kit è attivo: se accendi “Carica il tag GA4”, spegni in Site Kit → Impostazioni → Analytics il posizionamento del tag, senza disattivare Site Kit. Altrimenti le visite vengono contate due volte.', 'staffetta'); ?></p>
        <?php else : ?>
          <p class="description stf-warn"><?php esc_html_e('Accendilo solo se il tag GA4 non è già caricato da un altro plugin, dal tema o da Google Tag Manager: altrimenti le visite vengono contate due volte.', 'staffetta'); ?></p>
        <?php endif; ?>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Consenso per GA4', 'staffetta'); ?></h2>
        <div class="stf-field">
          <label for="stf_ga4_category"><?php esc_html_e('Categoria richiesta', 'staffetta'); ?></label>
          <select id="stf_ga4_category" name="<?php echo $name('ga4_consent_category'); ?>">
            <?php foreach ($categories as $k) : ?>
              <option value="<?php echo esc_attr($k); ?>" <?php selected($s['ga4_consent_category'], $k); ?>><?php echo esc_html($k); ?></option>
            <?php endforeach; ?>
          </select>
          <p class="description"><?php esc_html_e('Senza questo consenso purchase e refund restano nel registro come “Senza consenso”. Gli eventi dal browser seguono il Consent Mode scelto qui sopra. Il consenso marketing sblocca anche la parte pubblicitaria di Google.', 'staffetta'); ?></p>
        </div>
      </section>
    </div>

    <div class="stf-save"><?php submit_button(__('Salva impostazioni', 'staffetta'), 'primary', 'submit', false); ?></div>
  </form>

  <aside class="stf-settings__side">
    <div class="stf-panel" data-panel="general"<?php echo $show('general'); ?>>
      <section class="stf-card">
        <h2><?php esc_html_e('Stato del sito', 'staffetta'); ?></h2>
        <ul class="stf-checks">
          <?php foreach ($checks as $c) : ?>
            <li class="<?php echo $c['ok'] ? 'is-ok' : 'is-off'; ?>">
              <span class="stf-checks__icon" aria-hidden="true"><?php echo $c['ok'] ? '✓' : '–'; ?></span>
              <div><strong><?php echo esc_html($c['label']); ?></strong><br><span><?php echo esc_html($c['ok'] ? $c['yes'] : $c['no']); ?></span></div>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Svuota il registro', 'staffetta'); ?></h2>
        <p><?php esc_html_e('Cancella tutti gli eventi registrati. Non tocca nulla su Meta né su GA4.', 'staffetta'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('<?php echo esc_js(__('Cancellare tutto il registro eventi?', 'staffetta')); ?>');">
          <?php wp_nonce_field('staffetta_purge'); ?>
          <input type="hidden" name="action" value="staffetta_purge">
          <button class="button button-link-delete"><?php esc_html_e('Svuota registro', 'staffetta'); ?></button>
        </form>
      </section>
    </div>

    <div class="stf-panel" data-panel="meta"<?php echo $show('meta'); ?>>
      <section class="stf-card" id="stf-test">
        <h2><?php esc_html_e('Prova il collegamento', 'staffetta'); ?></h2>
        <p><?php esc_html_e('Manda subito a Meta un evento PageView con il Test Event Code, anche in dry-run, e mostra la risposta.', 'staffetta'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
          <?php wp_nonce_field('staffetta_test_event'); ?>
          <input type="hidden" name="action" value="staffetta_test_event">
          <button class="button button-primary" <?php disabled($s['pixel_id'] === '' || $s['access_token'] === ''); ?>><?php esc_html_e('Invia evento di test', 'staffetta'); ?></button>
        </form>
        <?php if ($test && $test->channel !== 'ga4') : ?>
          <div class="stf-test-result">
            <?php echo Staffetta_Admin::status_badge($test->status); // phpcs:ignore ?>
            <dl>
              <dt>HTTP</dt><dd><?php echo esc_html($test->http_code ?: '—'); ?></dd>
              <dt>events_received</dt><dd><?php echo esc_html($test->events_received ?? '—'); ?></dd>
              <dt>fbtrace_id</dt><dd><code><?php echo esc_html($test->fbtrace_id ?: '—'); ?></code></dd>
              <?php if ($test->error_message) : ?><dt><?php esc_html_e('Messaggio', 'staffetta'); ?></dt><dd class="stf-error-text"><?php echo esc_html($test->error_message); ?></dd><?php endif; ?>
            </dl>
          </div>
        <?php endif; ?>
      </section>
    </div>

    <div class="stf-panel" data-panel="ga4"<?php echo $show('ga4'); ?>>
      <section class="stf-card" id="stf-test-ga4">
        <h2><?php esc_html_e('Prova GA4', 'staffetta'); ?></h2>
        <p><?php esc_html_e('Manda un purchase di prova all’endpoint di debug di GA4, che controlla Measurement ID, API secret e formato senza registrare nulla nei report.', 'staffetta'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
          <?php wp_nonce_field('staffetta_test_ga4'); ?>
          <input type="hidden" name="action" value="staffetta_test_ga4">
          <button class="button button-primary" <?php disabled($s['ga4_measurement_id'] === '' || $s['ga4_api_secret'] === ''); ?>><?php esc_html_e('Prova GA4', 'staffetta'); ?></button>
        </form>
        <?php if ($test && $test->channel === 'ga4') : ?>
          <div class="stf-test-result">
            <?php echo Staffetta_Admin::status_badge($test->status, $test->channel); // phpcs:ignore ?>
            <dl>
              <dt>HTTP</dt><dd><?php echo esc_html($test->http_code ?: '—'); ?></dd>
              <?php if ($test->error_message) : ?><dt><?php esc_html_e('Messaggio', 'staffetta'); ?></dt><dd class="stf-error-text"><?php echo esc_html($test->error_message); ?></dd><?php endif; ?>
            </dl>
          </div>
        <?php endif; ?>
      </section>

      <section class="stf-card">
        <h2><?php esc_html_e('Controlla in GA4', 'staffetta'); ?></h2>
        <p><?php esc_html_e('Gli eventi dal browser si vedono in GA4 → Amministrazione → DebugView con Tag Assistant aperto; purchase e refund nel registro di Staffetta (canale GA4) e, dopo qualche ora, nei report Monetizzazione.', 'staffetta'); ?></p>
      </section>
    </div>
  </aside>
</div>

<script>
(function () {
  // Schede senza ricaricare la pagina: tutti i campi restano nello stesso form,
  // così il salvataggio non perde le impostazioni delle altre schede.
  var tabs = document.querySelectorAll('.stf-subtab');
  var referer = document.querySelector('.stf-settings__form input[name="_wp_http_referer"]');
  function show(key) {
    tabs.forEach(function (t) {
      var on = t.dataset.panel === key;
      t.classList.toggle('is-active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    document.querySelectorAll('.stf-panel').forEach(function (p) { p.hidden = p.dataset.panel !== key; });
    var url = new URL(location.href);
    url.searchParams.set('tab', key);
    ['stf_notice', 'stf_event', 'settings-updated'].forEach(function (k) { url.searchParams.delete(k); });
    history.replaceState(null, '', url);
    if (referer) {
      var r = new URL(referer.value, location.origin);
      r.searchParams.set('tab', key);
      referer.value = r.pathname + r.search;
    }
  }
  tabs.forEach(function (t) {
    t.addEventListener('click', function (e) { e.preventDefault(); show(t.dataset.panel); });
  });
})();
</script>
