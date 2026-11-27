<?php
declare(strict_types=1);

$envValue = static function (string $name, string $default = ''): string {
    $file = getenv($name . '_FILE');
    if (is_string($file) && $file !== '') {
        $value = @file_get_contents($file);
        if ($value === false) {
            throw new RuntimeException($name . '_FILE cannot be read.');
        }
        return rtrim($value, "\r\n");
    }

    $value = getenv($name);
    return is_string($value) ? $value : $default;
};
$stationEmail = getenv('STATION_EMAIL') ?: '';

return [
    'app' => [
        'name' => getenv('APP_NAME') ?: 'Paper QSL Desk',
        'url' => rtrim(getenv('APP_URL') ?: 'http://localhost:8080', '/'),
        'env' => strtolower(getenv('APP_ENV') ?: 'production'),
        'timezone' => getenv('APP_TIMEZONE') ?: 'Asia/Shanghai',
        'require_https' => filter_var(getenv('APP_REQUIRE_HTTPS') ?: 'true', FILTER_VALIDATE_BOOL),
        'trust_proxy' => filter_var(getenv('APP_TRUST_PROXY') ?: 'false', FILTER_VALIDATE_BOOL),
        'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', getenv('APP_TRUSTED_PROXIES') ?: '')))),
        'key' => $envValue('APP_KEY'),
        'admin_user' => getenv('APP_ADMIN_USER') ?: 'admin',
        'admin_password' => $envValue('APP_ADMIN_PASSWORD'),
        'admin_password_hash' => $envValue('APP_ADMIN_PASSWORD_HASH'),
    ],
    'station' => [
        'callsign' => strtoupper(getenv('STATION_CALLSIGN') ?: 'BI1ABC'),
        'operator' => getenv('STATION_OPERATOR') ?: 'Operator Name',
        'address' => str_replace('\\n', "\n", getenv('STATION_ADDRESS') ?: '请在 .env 中设置寄卡地址'),
        'grid' => getenv('STATION_GRID') ?: 'None',
        'qth' => getenv('STATION_QTH') ?: '请在 .env 中设置台址',
        'postal_code' => getenv('STATION_POSTAL_CODE') ?: '',
        'dxcc' => getenv('STATION_DXCC') ?: '',
        'bands' => getenv('STATION_BANDS') ?: '',
        'modes' => getenv('STATION_MODES') ?: '',
        'country' => getenv('STATION_COUNTRY') ?: '中国 · P.R.China',
        'email' => $stationEmail,
        'public_url' => rtrim(getenv('STATION_PUBLIC_URL') ?: 'https://qsl.example.com/', '/') . '/',
    ],
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'name' => getenv('DB_NAME') ?: 'qsl_station',
        'user' => getenv('DB_USER') ?: 'qsl_user',
        'password' => $envValue('DB_PASSWORD'),
        'ssl_ca' => getenv('DB_SSL_CA') ?: '',
        'ssl_verify_server_cert' => filter_var(getenv('DB_SSL_VERIFY_SERVER_CERT') ?: 'true', FILTER_VALIDATE_BOOL),
    ],
    'smtp' => [
        'host' => getenv('SMTP_HOST') ?: '',
        'port' => (int) (getenv('SMTP_PORT') ?: 587),
        'encryption' => strtolower(getenv('SMTP_ENCRYPTION') ?: 'tls'),
        'username' => getenv('SMTP_USERNAME') ?: '',
        'password' => $envValue('SMTP_PASSWORD'),
        'from_email' => getenv('SMTP_FROM_EMAIL') ?: $stationEmail,
        'from_name' => getenv('SMTP_FROM_NAME') ?: 'Paper QSL Desk',
        'admin_email' => getenv('SMTP_ADMIN_EMAIL') ?: $stationEmail,
    ],
    'reminders' => [
        'domestic_days' => max(1, (int) (getenv('QSL_DOMESTIC_REMINDER_DAYS') ?: 7)),
        'international_days' => max(1, (int) (getenv('QSL_INTERNATIONAL_REMINDER_DAYS') ?: 30)),
    ],
];

