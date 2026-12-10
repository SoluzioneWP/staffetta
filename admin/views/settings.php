<?php

if (! defined('ABSPATH')) {
  exit;
}

/** @var array $s */
$opt  = Staffetta_Settings::OPTION;
$name = static fn(string $k) => esc_attr($opt . '[' . $k . ']');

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
    'yes'   => __('Rilevato: Purchase dagli ordini.', 'staffetta'),
    'no'    => __('Non attivo.', 'staffetta'),
  ],
  [
    'ok'    => Staffetta_Tutor_Collector::available(),
    'label' => 'Tutor LMS',
    'yes'   => __('Rilevato: Purchase dagli ordini Tutor e iscrizioni ai corsi gratuiti.', 'staffetta'),
    'no'    => __('Non attivo.', 'staffetta'),
  ],
  [
    'ok'    => Staffetta_Elementor_Collector::available(),
    'label' => 'Elementor Pro',
    'yes'   => __('Rilevato: Lead dai form di Elementor 4.', 'staffetta'),
    'no'    => __('Non attivo.', 'staffetta'),
  ],
  [
    'ok'    => defined('GOOGLESITEKIT_VERSION'),
    'label' => 'Site Kit by Google',
    'yes'   => __('Attivo: se carica lui il tag GA4, Staffetta lo usa per gli eventi dal browser; se accendi “Carica il tag GA4”, spegni in Site Kit “Posiziona il tag”.', 'staffetta'),
    'no'    => __('Non attivo: se il tag GA4 non è caricato da altri, accendi “Carica il tag GA4”.', 'staffetta'),
  ],
  [
    'ok'    => Staffetta_Consent::api_active(),
    'label' => 'WP Consent API',
    'yes'   => __('Attiva: Staffetta rispetta il consenso del visitatore.', 'staffetta'),
    'no'    => __('Non attiva: nessun controllo del consenso. Se usi un banner cookie, installa WP Consent API.', 'staffetta'),
  ],
];
?>
<div class="stf-settings">
  <form method="post" action="options.php" class="stf-settings__form">
    <?php settings_fields('staffetta-settings'); ?>

    <section class="stf-card">
      <h2><?php esc_html_e('Collegamento con Meta', 'staffetta'); ?></h2>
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
      <h2><?php esc_html_e('Invio', 'staffetta'); ?></h2>
      <label class="stf-switch"><input type="checkbox" name="<?php echo $name('enabled'); ?>" value="1" <?php checked($s['enabled'], 1); ?>>
        <span><strong><?php esc_html_e('Attivo', 'staffetta'); ?></strong> — <?php esc_html_e('registra e invia gli eventi', 'staffetta'); ?></span></label>
      <label class="stf-switch"><input type="checkbox" name="<?php echo $name('dry_run'); ?>" value="1" <?php checked($s['dry_run'], 1); ?>>
        <span><strong><?php esc_html_e('Dry-run', 'staffetta'); ?></strong> — <?php esc_html_e('registra gli eventi nel registro ma non li invia a Meta', 'staffetta'); ?></span></label>
    </section>

    <section class="stf-card">
      <h2><?php esc_html_e('Pixel nel browser', 'staffetta'); ?></h2>
      <label class="stf-switch"><input type="checkbox" name="<?php echo $name('pixel_browser'); ?>" value="1" <?php checked($s['pixel_browser'], 1); ?>>
        <span><strong><?php esc_html_e('Carica Meta Pixel', 'staffetta'); ?></strong> — <?php esc_html_e('PageView su ogni pagina e gli stessi eventi del server con lo stesso event_id, così Meta li deduplica', 'staffetta'); ?></span></label>
      <label class="stf-switch"><input type="checkbox" name="<?php echo $name('pixel_advanced'); ?>" value="1" <?php checked($s['pixel_advanced'], 1); ?>>
        <span><strong><?php esc_html_e('Advanced matching', 'staffetta'); ?></strong> — <?php esc_html_e('per gli utenti loggati passa al Pixel email, nome e ID cliente hashati', 'staffetta'); ?></span></label>
      <p class="description stf-warn"><?php esc_html_e('Attivalo solo se il Pixel non è già caricato da un altro plugin, dal tema o da Google Tag Manager: altrimenti i PageView vengono contati due volte.', 'staffetta'); ?></p>
    </section>


    <section class="stf-card">
      <h2><?php esc_html_e('Google Analytics 4', 'staffetta'); ?></h2>
      <label class="stf-switch"><input type="checkbox" name="<?php echo $name('ga4_enabled'); ?>" value="1" <?php checked($s['ga4_enabled'], 1); ?>>
        <span><strong><?php esc_html_e('Invia gli eventi ecommerce a GA4', 'staffetta'); ?></strong> — <?php esc_html_e('dal browser view_item_list, view_item, add_to_cart, view_cart, begin_checkout e add_payment_info; dal server purchase e refund (Tutor LMS e WooCommerce)', 'staffetta'); ?></span></label>
      <div class="stf-field">
        <label for="stf_ga4_id"><?php esc_html_e('Measurement ID', 'staffetta'); ?></label>
        <input type="text" id="stf_ga4_id" class="regular-text" placeholder="G-XXXXXXXXXX" name="<?php echo $name('ga4_measurement_id'); ?>" value="<?php echo esc_attr($s['ga4_measurement_id']); ?>">
        <p class="description"><?php esc_html_e('Lo stesso del tag già presente sul sito (Site Kit): GA4 → Amministrazione → Stream di dati → il tuo stream web.', 'staffetta'); ?></p>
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
      <div class="stf-field">
        <label for="stf_ga4_category"><?php esc_html_e('Categoria di consenso per GA4', 'staffetta'); ?></label>
        <select id="stf_ga4_category" name="<?php echo $name('ga4_consent_category'); ?>">
          <?php foreach (['statistics', 'statistics-anonymous', 'marketing', 'preferences', 'functional'] as $k) : ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($s['ga4_consent_category'], $k); ?>><?php echo esc_html($k); ?></option>
          <?php endforeach; ?>
        </select>
        <p class="description"><?php esc_html_e('Come per il Pixel: senza questo consenso gli eventi GA4 non partono e il purchase compare nel registro come “Senza consenso”. Vale solo con la WP Consent API attiva.', 'staffetta'); ?></p>
      </div>
      <div class="stf-field">
        <label for="stf_ga4_mode"><?php esc_html_e('Consent Mode (solo con “Carica il tag GA4”)', 'staffetta'); ?></label>
        <select id="stf_ga4_mode" name="<?php echo $name('ga4_consent_mode'); ?>">
          <option value="advanced" <?php selected($s['ga4_consent_mode'], 'advanced'); ?>><?php esc_html_e('Avanzato: il tag parte sempre, senza consenso manda solo segnali senza cookie', 'staffetta'); ?></option>
          <option value="basic" <?php selected($s['ga4_consent_mode'], 'basic'); ?>><?php esc_html_e('Di base: il tag parte solo dopo il consenso, come il Pixel', 'staffetta'); ?></option>
        </select>
        <p class="description"><?php esc_html_e('Con l’avanzato GA4 stima le visite e le conversioni di chi non accetta. Purchase e refund dal server partono comunque solo con il consenso.', 'staffetta'); ?></p>
      </div>
      <label class="stf-switch"><input type="checkbox" name="<?php echo $name('ga4_load_tag'); ?>" value="1" <?php checked($s['ga4_load_tag'], 1); ?>>
        <span><strong><?php esc_html_e('Carica il tag GA4', 'staffetta'); ?></strong> — <?php esc_html_e('page view, misurazione avanzata dello stream ed eventi ecommerce da un solo tag, con il Consent Mode scelto qui sopra. Se il tag lo carica già Site Kit, spegni lì “Posiziona il tag” (Site Kit → Impostazioni → Analytics), senza disattivare Site Kit: altrimenti le visite vengono contate due volte', 'staffetta'); ?></span></label>
    </section>

    <section class="stf-card">
      <h2><?php esc_html_e('Consenso', 'staffetta'); ?></h2>
      <div class="stf-field">
        <label for="stf_consent"><?php esc_html_e('Controllo del consenso', 'staffetta'); ?></label>
        <select id="stf_consent" name="<?php echo $name('consent_mode'); ?>">
          <option value="auto" <?php selected($s['consent_mode'], 'auto'); ?>><?php esc_html_e('Usa la WP Consent API quando è attiva (consigliato)', 'staffetta'); ?></option>
          <option value="off" <?php selected($s['consent_mode'], 'off'); ?>><?php esc_html_e('Non controllare il consenso', 'staffetta'); ?></option>
        </select>
      </div>
      <div class="stf-field">
        <label for="stf_category"><?php esc_html_e('Categoria richiesta', 'staffetta'); ?></label>
        <select id="stf_category" name="<?php echo $name('consent_category'); ?>">
          <?php foreach (['marketing' => 'marketing', 'statistics' => 'statistics', 'statistics-anonymous' => 'statistics-anonymous', 'preferences' => 'preferences', 'functional' => 'functional'] as $k => $label) : ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($s['consent_category'], $k); ?>><?php echo esc_html($label); ?></option>
          <?php endforeach; ?>
        </select>
        <p class="description"><?php esc_html_e('Senza consenso il Pixel resta bloccato, i cookie di attribuzione non vengono scritti e l’evento server compare nel registro come “Senza consenso”, senza partire.', 'staffetta'); ?></p>
      </div>
    </section>

    <section class="stf-card">
      <h2><?php esc_html_e('Sorgenti di eventi', 'staffetta'); ?></h2>
      <?php
      $sources = [
        'src_woocommerce'   => ['WooCommerce', __('Purchase quando l’ordine è pagato', 'staffetta')],
        'src_tutor'         => ['Tutor LMS', __('ViewContent sulla pagina del corso, AddToCart, InitiateCheckout al checkout, AddPaymentInfo all’invio del pagamento e Purchase quando l’ordine è pagato (Paddle, Stripe, PayPal…), dal server e dal Pixel', 'staffetta')],
        'tutor_free_enroll' => [__('Iscrizioni gratuite Tutor', 'staffetta'), __('CompleteRegistration quando qualcuno si iscrive a un corso gratuito', 'staffetta')],
        'src_elementor'     => [__('Form di Elementor', 'staffetta'), __('Lead quando un form di Elementor 4 viene inviato con successo, dal server e dal Pixel', 'staffetta')],
      ];
      foreach ($sources as $key => [$title, $desc]) :
        $on = Staffetta_Settings::source_available($key);
        ?>
        <label class="stf-switch<?php echo $on ? '' : ' is-disabled'; ?>"><input type="checkbox" name="<?php echo $name($key); ?>" value="1" <?php checked($on && $s[$key], true); ?> <?php disabled(! $on); ?>>
          <span><strong><?php echo esc_html($title); ?></strong> — <?php echo esc_html($desc); ?>
          <?php if (! $on) : ?><em class="stf-off-note"><?php echo esc_html(sprintf(__('%s non è attivo su questo sito: sorgente spenta.', 'staffetta'), Staffetta_Settings::PLUGIN_SOURCES[$key])); ?></em><?php endif; ?></span></label>
      <?php endforeach; ?>
      <?php $pv_on = $s['enabled'] && $s['pixel_browser'] && $s['pixel_id'] !== ''; ?>
      <div class="stf-switch stf-switch--info<?php echo $pv_on ? '' : ' is-disabled'; ?>">
        <span class="stf-state" aria-hidden="true"><?php echo $pv_on ? '✓' : '–'; ?></span>
        <span><strong><?php esc_html_e('PageView dal browser', 'staffetta'); ?></strong> — <?php esc_html_e('parte su ogni pagina quando è acceso “Carica Meta Pixel” (sezione Pixel nel browser)', 'staffetta'); ?>
          <em class="stf-off-note"><?php echo $pv_on ? esc_html__('Acceso: il Pixel è attivo.', 'staffetta') : esc_html__('Spento: accendi il Pixel e inserisci il Pixel ID.', 'staffetta'); ?></em></span>
      </div>
      <label class="stf-switch"><input type="checkbox" name="<?php echo $name('src_pageview'); ?>" value="1" <?php checked($s['src_pageview'], 1); ?>>
        <span><strong><?php esc_html_e('PageView dal server', 'staffetta'); ?></strong> — <?php esc_html_e('ogni visita parte anche dal server, con lo stesso event_id del Pixel (serve il Pixel attivo)', 'staffetta'); ?></span></label>
    </section>

    <section class="stf-card">
      <h2><?php esc_html_e('Registro', 'staffetta'); ?></h2>
      <div class="stf-field">
        <label for="stf_retention"><?php esc_html_e('Conserva gli eventi per (giorni)', 'staffetta'); ?></label>
        <input type="number" id="stf_retention" class="small-text" min="7" max="730" name="<?php echo $name('retention_days'); ?>" value="<?php echo esc_attr($s['retention_days']); ?>">
        <p class="description"><?php esc_html_e('Il registro contiene IP e browser dei clienti: tienilo solo per il tempo che serve.', 'staffetta'); ?></p>
      </div>
    </section>

    <div class="stf-save"><?php submit_button(__('Salva impostazioni', 'staffetta'), 'primary', 'submit', false); ?></div>
  </form>

  <aside class="stf-settings__side">
    <section class="stf-card" id="stf-test">
      <h2><?php esc_html_e('Prova il collegamento', 'staffetta'); ?></h2>
      <p><?php esc_html_e('Manda subito a Meta un evento PageView con il Test Event Code, anche in dry-run, e mostra la risposta.', 'staffetta'); ?></p>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('staffetta_test_event'); ?>
        <input type="hidden" name="action" value="staffetta_test_event">
        <button class="button button-primary" <?php disabled($s['pixel_id'] === '' || $s['access_token'] === ''); ?>><?php esc_html_e('Invia evento di test', 'staffetta'); ?></button>
      </form>
      <?php
      $test_id = (int) ($_GET['stf_event'] ?? 0);
      $test    = $test_id ? Staffetta_Events::get($test_id) : null;
      if ($test && $test->channel !== 'ga4') : ?>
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
      <p><?php esc_html_e('Cancella tutti gli eventi registrati. Non tocca nulla su Meta.', 'staffetta'); ?></p>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('<?php echo esc_js(__('Cancellare tutto il registro eventi?', 'staffetta')); ?>');">
        <?php wp_nonce_field('staffetta_purge'); ?>
        <input type="hidden" name="action" value="staffetta_purge">
        <button class="button button-link-delete"><?php esc_html_e('Svuota registro', 'staffetta'); ?></button>
      </form>
    </section>
  </aside>
</div>
