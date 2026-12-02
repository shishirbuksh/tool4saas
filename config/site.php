<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | AdSense Publisher ID
    |--------------------------------------------------------------------------
    | Used for the `google-adsense-account` verification meta tag, the
    | adsbygoogle.js loader and the `ads.txt` record. Set `ADSENSE_CLIENT`
    | in .env to override; the public production publisher ID is the fallback
    | so a missing env var can never silently disable monetization.
    */
    'adsense_client' => (string) env('ADSENSE_CLIENT', 'ca-pub-6310719489589992'),

    /*
    |--------------------------------------------------------------------------
    | Google Analytics 4 Measurement ID
    |--------------------------------------------------------------------------
    | Example: G-XXXXXXXXXX. Analytics is only rendered when this is set, and
    | it loads under Google Consent Mode v2 (denied by default) until the
    | visitor makes a choice in the consent banner. The site's existing GA4
    | property is the default so production records traffic even if the .env
    | value is not copied; override it with GA_ID at any time.
    */
    'ga_id' => (string) env('GA_ID', 'G-JD0HNN61MF'),

    /*
    |--------------------------------------------------------------------------
    | Google Funding Choices (AdSense CMP) Message ID
    |--------------------------------------------------------------------------
    | Required to serve ads to EEA/UK visitors in a Google-policy-compliant
    | way. Copy the value from AdSense → Privacy & messaging → your GDPR
    | message. When empty, the Funding Choices loader is omitted and the
    | built-in consent banner still gates analytics + ad personalization.
    */
    'funding_choices_id' => (string) env('FUNDING_CHOICES_ID', ''),
];
