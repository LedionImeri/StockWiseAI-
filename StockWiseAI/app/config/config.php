<?php
/**
 * StockWise AI – main configuration.
 * Do NOT put secrets here: this file is committed to Git.
 * Secrets (xAI API key, DB password) go in app/config/config.local.php (ignored by Git)
 * or in environment variables (XAI_API_KEY, STOCKWISE_DB_PASSWORD).
 */
declare(strict_types=1);

$config = [
    'app' => [
        'name'             => 'StockWise AI',
        'demo_name'        => 'StockWise Demo Warehouse',
        'env'              => 'development',   // 'production' hides error details
        'timezone'         => 'Europe/Tirane',
        'currency'         => '€',
        'base_url'         => '/StockWiseAI',   // URL path of the project on the web server
        'session_name'     => 'stockwise_sid',
        'session_lifetime' => 7200,             // seconds of inactivity before logout
        'per_page'         => 15,
    ],
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'stockwise_ai',
        'user'     => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],
    'grok' => [
        'api_key'  => '',                        // set in config.local.php or env XAI_API_KEY
        // Current xAI docs (docs.grok.com) use https://api.grok.com/v1; https://api.x.ai/v1 also works.
        'base_url' => 'https://api.grok.com/v1',
        'model'    => 'grok-4.7',                // flagship model per docs.grok.com/docs/models
        'fallback_models' => ['grok-4.6', 'grok-4.5', 'grok-4.3'],
        'timeout'  => 120,
        'temperature'        => 0.3,
        'max_output_tokens'  => 3000,
        'rate_limit_per_hour'=> 60,              // app-side limit per user
        'verify_ssl'         => true,
    ],
    'security' => [
        'login_max_attempts'   => 5,
        'login_window_minutes' => 15,
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $overrides = require $local;
    if (is_array($overrides)) {
        $config = array_replace_recursive($config, $overrides);
    }
}
if (getenv('XAI_API_KEY')) {
    $config['grok']['api_key'] = (string) getenv('XAI_API_KEY');
}
if (getenv('STOCKWISE_DB_PASSWORD') !== false) {
    $config['db']['password'] = (string) getenv('STOCKWISE_DB_PASSWORD');
}

return $config;
