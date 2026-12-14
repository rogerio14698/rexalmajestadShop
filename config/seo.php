<?php

// Valores SEO por defecto. Lo que se rellene en el panel (SEO > Perfil y buscadores) tiene prioridad sobre estas variables.
return [
    'profile_name' => env('SEO_PROFILE_NAME', 'Rexalmajestad'),
    'job_title' => env('SEO_JOB_TITLE'),
    'description' => env('SEO_DESCRIPTION'),
    'email' => env('SEO_EMAIL'),
    'telephone' => env('SEO_TELEPHONE'),
    'city' => env('SEO_CITY'),
    'region' => env('SEO_REGION'),
    'country' => env('SEO_COUNTRY'),
    'site_url' => env('SEO_SITE_URL'),
    // URL absoluta opcional; normalmente la imagen se elige en el panel.
    'image' => env('SEO_IMAGE'),
];
