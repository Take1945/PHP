<?php
/**
 * データベース接続設定
 *
 * Docker 環境では docker-compose.yml の環境変数が優先されます。
 * XAMPP などのローカル環境では下記のデフォルト値を環境に合わせて編集してください。
 */
return [
    'host'     => getenv('DB_HOST') ?: '127.0.0.1',
    'port'     => (int) (getenv('DB_PORT') ?: 3306),
    'database' => getenv('DB_NAME') ?: 'kemoguard',
    'username' => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    'charset'  => 'utf8mb4',
    'timezone' => '+09:00',
];
