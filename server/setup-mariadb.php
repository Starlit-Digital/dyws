<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/bootstrap.php';

try {
    $path = realpath($argv[1] ?? dyws_config_path());
    if ($path === false || !is_file($path)) {
        throw new RuntimeException('Provide the path to the private DYWS configuration file.');
    }
    $config = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $options = \dyws\MariaDb::options($config);
    if ($options === null) {
        throw new RuntimeException('Set database_backend to mariadb in the private configuration.');
    }
    if (strlen($config['tracking_secret'] ?? '') < 32 || empty($config['tenant'])) {
        throw new RuntimeException('Set the tenant and tracking secret before initializing storage.');
    }
    \dyws\MariaDb::provision($options);
    [$effective] = dyws_bootstrap($path);
    if (empty($effective['manager_password_hash'])) {
        throw new RuntimeException('No administrator credential found. Check the private configuration.');
    }
    echo "DYWS MariaDB storage is ready.\n";
} catch (RuntimeException | JsonException $error) {
    fwrite(STDERR, ($error instanceof PDOException ? 'MariaDB schema setup failed. Check schema privileges and the server log.' : $error->getMessage()).PHP_EOL);
    exit(1);
}
