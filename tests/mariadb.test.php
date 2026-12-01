<?php
declare(strict_types=1);

use dyws\{MariaDb, PaymentTrace, StatusHistory};

require __DIR__.'/../server/bootstrap.php';
require_once __DIR__.'/../modules/dyws/php/StatusHistory.php';
require_once __DIR__.'/../plugins/order-reporting/PdfArchive.php';

$path = $argv[1] ?? '';
if ($path === '' || !is_file($path)) {
    fwrite(STDERR, "Usage: php tests/mariadb.test.php /path/to/disposable-config.json\n");
    exit(1);
}
$config = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
if (MariaDb::options($config) === null) {
    throw new RuntimeException('The test requires a disposable MariaDB installation.');
}

function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

[$config, $store] = dyws_bootstrap($path);
check($store->usesMariaDb(), 'The normal bootstrap must select MariaDB.');
check(MariaDb::options(['database' => $config['database']]) === null, 'SQLite remains the default.');
check(password_verify('disposable-test-password', $config['manager_password_hash']), 'The configured test administrator must be available on the first request.');

$body = [
    'idempotencyKey' => bin2hex(random_bytes(16)),
    'customer' => ['name' => 'Fictional MariaDB Guest', 'phone' => '7805550142'],
    'lines' => [['id' => 'breakfast0', 'variant' => '', 'quantity' => 1]],
    'fulfillment' => 'delivery',
    'address' => '100 Fictional Street',
];
$receipt = $store->create($body);
$id = $receipt['id'];
[, $otherRequest] = dyws_bootstrap($path);
check($otherRequest->create($body) === $receipt, 'Order and idempotency key must survive a new connection.');
check($store->get($id)['delivery_address_id'] !== null, 'The order must keep its saved destination.');

$history = new StatusHistory($store);
$store->change($id, 'accepted', 'manager');
$store->change($id, 'preparing', 'manager');
$store->change($id, 'ready', 'manager');
$update = $history->apply($id, ['action' => 'undo', 'revision' => $history->summary($id)['revision']]);
check($update['order']['status'] === 'preparing', 'The status edit must write its journal and restore the previous step.');
$store->payment($id, 'capture');
$store->payment($id, 'refund');
$reports = $store->reports(time() - 60, time() + 60);
check(is_int($reports['orderedValue']) && is_int($reports['averagePreparationSeconds']), 'Report totals and preparation duration must be numeric.');
check($reports['netCollected'] === 0, 'The demo capture and refund must reconcile.');
$events = $store->query('SELECT kind FROM business_events WHERE tenant=? AND order_id=? ORDER BY id', [$store->tenant, $id]);
check($events[0]['kind'] === 'order.placed' && in_array('order.state', array_column($events, 'kind'), true), 'Business events must be written by database triggers.');

$trace = new PaymentTrace($store);
$trace->record('accommodation', 'fixture', 'test', $id, ['subject' => $id]);
check(count($trace->accommodationActivity($id)) === 1, 'The payment trace must be readable.');
try {
    $store->execute('DELETE FROM payment_processing_trace WHERE tenant=? AND subject=?', [$store->tenant, $id]);
    throw new RuntimeException('The payment trace must reject deletion.');
} catch (PDOException $error) {
    check($error->getCode() === '45000', 'The trace immutability trigger must reject deletion.');
}

$bucket = 'mariadb-test-'.$id;
$store->transaction(function () use ($store, $bucket): void {
    $store->execute('INSERT INTO limits(bucket,hits,expires_at) VALUES(?,1,?)', [$bucket, time()+60]);
    try {
        $store->transaction(function () use ($store, $bucket): void {
            $store->execute('UPDATE limits SET hits=2 WHERE bucket=?', [$bucket]);
            throw new LogicException('Roll back the savepoint.');
        });
    } catch (LogicException) {
        check($store->query('SELECT hits FROM limits WHERE bucket=?', [$bucket])[0]['hits'] === 1, 'The nested savepoint must roll back without losing the outer write.');
    }
});
check($otherRequest->query('SELECT hits FROM limits WHERE bucket=?', [$bucket])[0]['hits'] === 1, 'The outer transaction must commit.');
$archive = new \dyws\Plugins\OrderReporting\PdfArchive($store, $config);
foreach (['2026-11-07T17:00:00-07:00', '2026-11-07T22:00:00+00:00'] as $index => $date) {
    $store->execute('INSERT INTO report_pdf_archive VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)', [
        $store->tenant, md5($id.$index), 'MariaFixture', $date, 'fixture.pdf', 'overview',
        '2026-11-01', '2026-11-07', 'CAD', 'pickup', '{}', str_repeat('a',64), 1,
    ]);
}
check($archive->search(['q'=>'mariafixture'])['items'][0]['created_at']==='2026-11-07T17:00:00-07:00', 'PDF searches must ignore case and order timestamps across offsets.');
check($archive->search(['q'=>'%'])['total']===0, 'PDF search must treat wildcard characters literally.');
echo "MariaDB bootstrap, order lifecycle, reports, journals and transactions passed.\n";
