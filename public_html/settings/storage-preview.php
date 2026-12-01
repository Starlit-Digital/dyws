<?php
declare(strict_types=1);

require __DIR__.'/../admin/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

try {
    if (!dyws_admin_session($store)) throw new \dyws\ApiError('Sign in as the site administrator.',401);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new \dyws\ApiError('Use GET to preview storage.',405);
    $path = $config['storage_wizard_peer'] ?? '';
    if (!is_string($path) || !str_starts_with($path,'/') || !is_file($path) || !empty($config['demo_lockdown'])) {
        throw new \dyws\ApiError('The storage wizard is unavailable on this site.',404);
    }
    $direction = $_GET['direction'] ?? 'outgoing';
    if (!in_array($direction,['outgoing','incoming'],true)) throw new \dyws\ApiError('Choose a source database.',400);
    try {
        $peer = json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($peer)) throw new RuntimeException('Invalid peer configuration.');
        $final = ($_GET['check'] ?? '') === '1';
        $result = $direction === 'outgoing'
            ? \dyws\StorageMigration::preview($config,$peer,$final) : \dyws\StorageMigration::preview($peer,$config,$final);
    } catch (Throwable $error) {
        // Database errors and private configuration can contain credentials and customer values.
        throw new \dyws\ApiError('The databases could not be compared. Check the private storage configuration and try again.',503);
    }
    echo json_encode($result,JSON_THROW_ON_ERROR);
} catch (\dyws\ApiError $error) {
    http_response_code($error->http);
    echo json_encode(['error'=>$error->getMessage()],JSON_THROW_ON_ERROR);
}
