<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'perenual' => [
        'key' => env('PERENUAL_API_KEY'),
        'status_cache_minutes' => env('PERENUAL_STATUS_CACHE_MINUTES', 15),
    ],

    'wikidata' => [
        'base_url' => env('WIKIDATA_API_BASE_URL', 'https://www.wikidata.org/w/api.php'),
    ],

    'wikipedia' => [
        'summary_base_url' => env('WIKIPEDIA_SUMMARY_BASE_URL', 'https://en.wikipedia.org/api/rest_v1/page/summary'),
        'sr_summary_base_url' => env('WIKIPEDIA_SR_SUMMARY_BASE_URL', 'https://sr.wikipedia.org/api/rest_v1/page/summary'),
        'hr_summary_base_url' => env('WIKIPEDIA_HR_SUMMARY_BASE_URL', 'https://hr.wikipedia.org/api/rest_v1/page/summary'),
        'search_base_url' => env('WIKIPEDIA_SEARCH_BASE_URL', 'https://en.wikipedia.org/w/api.php'),
        'sr_search_base_url' => env('WIKIPEDIA_SR_SEARCH_BASE_URL', 'https://sr.wikipedia.org/w/api.php'),
        'hr_search_base_url' => env('WIKIPEDIA_HR_SEARCH_BASE_URL', 'https://hr.wikipedia.org/w/api.php'),
        'summary_cache_minutes' => env('WIKIPEDIA_SUMMARY_CACHE_MINUTES', 10080),
    ],

    'gbif' => [
        'base_url' => env('GBIF_API_BASE_URL', 'https://api.gbif.org'),
        'match_cache_minutes' => env('GBIF_MATCH_CACHE_MINUTES', 10080),
    ],

];
