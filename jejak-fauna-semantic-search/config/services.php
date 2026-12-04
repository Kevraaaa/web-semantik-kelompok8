<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'rdf' => [
        'dataset_path' => env('RDF_DATASET_PATH', base_path('dataset/fauna_kalimantan.ttl')),
        'ontology_path' => env('RDF_ONTOLOGY_PATH', base_path('dataset/JejakFauna_Ontology_Final.owl')),
        'python_binary' => env('RDF_PYTHON_BINARY', 'python'),
        'script_path' => env('RDF_SCRIPT_PATH', base_path('scripts/rdf_semantic.py')),
        'timeout' => (int) env('RDF_TIMEOUT', 30),
    ],

    'fuseki' => [
        'enabled' => filter_var(env('FUSEKI_ENABLED', false), FILTER_VALIDATE_BOOL),
        'url' => env('FUSEKI_URL', 'http://localhost:3030'),
        'dataset' => env('FUSEKI_DATASET', 'jejak-fauna'),
        'query_endpoint' => env('FUSEKI_QUERY_ENDPOINT', '/query'),
        'timeout' => (int) env('FUSEKI_TIMEOUT', 10),
    ],

];
