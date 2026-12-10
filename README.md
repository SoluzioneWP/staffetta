# Staffetta: Meta Pixel and Conversions API, passed hand to hand

Ad blockers, cookie restrictions and iOS privacy rules mean your Meta Pixel misses a growing share of conversions. Staffetta sends each key event on two lanes: from the visitor's browser through the Pixel, and from your server through the Meta Conversions API. Both carry the same event ID, so Meta counts each event once.

## What it tracks

- Page views, from the browser and from the server (the server copy needs the Pixel turned on)
- Leads from Elementor 4 forms (Elementor Pro)
- Purchases from WooCommerce and from Tutor LMS with any gateway, Paddle, Stripe and PayPal included
- The Tutor LMS buying journey: ViewContent on the course page, AddToCart, InitiateCheckout on the checkout page and AddPaymentInfo when the checkout is sent, each from browser and server with the same event ID
- Free course enrollments in Tutor LMS, as CompleteRegistration
- Google Analytics 4 ecommerce events for Tutor LMS and WooCommerce: view_item_list, view_item, add_to_cart, view_cart, begin_checkout and add_payment_info from the browser through the GA4 tag already on the site, purchase and refund from the server through the Measurement Protocol, tied to the visitor's GA4 session

Each source switches on only when its plugin is active on the site, so nothing fires where it should not.

## Better matching, more attributed results

Staffetta sends customer data hashed with SHA-256: email, phone with international prefix, name, city, postcode, country and customer ID, plus IP address and browser. It also stores the Facebook click ID when the visitor clicks an ad, with the time of the click, and passes it with later events. Meta can then link more conversions to your ads.

## See what really happens

A dashboard shows which events were sent, where they came from, which campaigns and UTM sources generated them, and how Meta answered. The Pages and Sources views count events per page and per UTM combination. The event log groups every action (a purchase, an add to cart, a lead) with its four destinations, Meta server and browser and GA4 server and browser, and shows for each one whether it left and what came back (HTTP code, events_received, fbtrace_id, errors). Browser events, page views included, are checked against the page's own network requests, so the log tells whether the request to Meta or Google really left the visitor's browser. Failed server events can be sent again with one click.

## Privacy and reliability

When the WP Consent API is active, the Pixel, the attribution cookies and the server events wait for the visitor's consent in the category you choose. Personal data is hashed before it leaves your site. When Action Scheduler is available (it ships with WooCommerce), events are sent in the background and temporary errors from Meta are retried up to three times.

## Requirements

- WordPress 6.0 or later, PHP 8.1 or later
- A Meta Pixel (dataset) ID and a Conversions API access token
- Optional: WooCommerce, Tutor LMS, Elementor Pro, WP Consent API
- For Google Analytics 4: the measurement ID and, for purchases and refunds, a Measurement Protocol API secret

## Changelog

See the changelog in [readme.txt](readme.txt).
