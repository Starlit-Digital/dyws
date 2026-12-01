<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

umask(0077);
ini_set('serialize_precision', '-1');
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/../modules/dyws/php/StorageMigration.php';

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php server/migrate-storage.php SOURCE_CONFIG DESTINATION_CONFIG\n");
    exit(1);
}
try {
    $configs = [];
    foreach (array_slice($argv, 1) as $path) {
        if (!is_file($path)) throw new RuntimeException('Both private configuration files must already exist.');
        $config = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($config) || empty($config['database'])) throw new RuntimeException('Both configurations must define a database path.');
        $configs[] = $config;
    }
    $counts = \dyws\StorageMigration::run(...$configs);
    echo json_encode(['tables' => $counts, 'rows' => array_sum($counts)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
} catch (PDOException $error) {
    // Driver errors may include customer values or credentials.
    fwrite(STDERR, 'Database migration failed (SQLSTATE '.$error->getCode().').'.PHP_EOL);
    exit(1);
} catch (RuntimeException | JsonException $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
