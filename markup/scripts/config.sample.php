<?php
/**
 * Sample configuration for api_keys.php.
 *
 * Do NOT commit real secrets. Copy this file to `config.php` on the server
 * (config.php is git-ignored) or, preferably, provide these values through
 * environment variables so they never touch the filesystem.
 *
 * Required environment variables:
 *   SALESDRIVE_API_KEY  - Salesdrive form handler API key
 *   DILOVOD_API_KEY     - Dilovod API key
 *   TELEGRAM_BOT_TOKEN  - Telegram bot token used for error notifications
 *   TELEGRAM_CHAT_ID    - Telegram chat id that receives error notifications
 */

return [
    'salesdrive_api_key' => getenv('SALESDRIVE_API_KEY') ?: '',
    'dilovod_api_key'    => getenv('DILOVOD_API_KEY') ?: '',
    'telegram_bot_token' => getenv('TELEGRAM_BOT_TOKEN') ?: '',
    'telegram_chat_id'   => getenv('TELEGRAM_CHAT_ID') ?: '',
    'salesdrive_url'     => getenv('SALESDRIVE_URL') ?: 'https://test-work.salesdrive.me/handler/',
    'dilovod_url'        => getenv('DILOVOD_URL') ?: 'https://api.dilovod.ua',
];
