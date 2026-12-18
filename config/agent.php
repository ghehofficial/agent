<?php

return [
    // Brand comes only from here
    'name' => env('AGENT_NAME', 'Ghelys Agent'),
    'by' => env('AGENT_BY', 'by Ghelys'),

    // Off switches (admin can also flip these in the database)
    'enabled' => (bool) env('AGENT_ENABLED', true),
    'demo_enabled' => (bool) env('AGENT_DEMO_ENABLED', true),

    'models' => [
        'claude-opus-5-5' => 'Claude Opus 5.5',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
        'claude-haiku-5-5' => 'Claude Haiku 5.5',
    ],
    'efforts' => ['low', 'medium', 'high'],
    'default_model' => env('AGENT_MODEL', 'claude-opus-5-5'),
    'default_effort' => env('AGENT_EFFORT', 'medium'),

    // Free demo runs on this key, on sample systems only
    'demo_key' => env('ANTHROPIC_DEMO_KEY'),
    'demo_model' => env('AGENT_DEMO_MODEL', 'claude-opus-5-5'),
    'demo_effort' => env('AGENT_DEMO_EFFORT', 'low'),
    'demo_runs_per_day' => (int) env('AGENT_DEMO_RUNS', 10),
    'demo_runs_per_ip' => (int) env('AGENT_DEMO_RUNS_IP', 30),

    'max_steps' => (int) env('AGENT_MAX_STEPS', 20),
    'max_tokens' => 8000,
    'tool_result_limit' => 8000,

    // Outbound guard: never call these, whatever a user types
    // Built-in hosts always apply; the env only adds more
    'blocked_hosts' => array_values(array_unique(array_filter(array_merge(
        ['ghelys.com', 'doclys.net', 'magnio.net', 'localhost'],
        array_map('trim', explode(',', (string) env('AGENT_BLOCKED_HOSTS', ''))),
    )))),
    'blocked_ips' => array_filter(array_map('trim', explode(',', (string) env('AGENT_BLOCKED_IPS', '')))),

    // Ready-made connectors may call only these hosts
    'connector_hosts' => [
        'whatsapp' => ['graph.facebook.com'],
        'ghl' => ['services.leadconnectorhq.com'],
        'sheets' => ['sheets.googleapis.com', 'oauth2.googleapis.com'],
        'shopify' => ['*.myshopify.com'],
    ],
    'meta_graph_version' => env('META_GRAPH_VERSION', 'v23.0'),
    'shopify_api_version' => env('SHOPIFY_API_VERSION', '2025-10'),

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],
];
