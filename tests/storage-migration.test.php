<?php
declare(strict_types=1);

use dyws\{MariaDb, PaymentTrace, StatusHistory, StorageMigration};

require __DIR__.'/../server/bootstrap.php';
require_once __DIR__.'/../modules/dyws/php/StatusHistory.php';
require_once __DIR__.'/../plugins/booking/Booking.php';

$fixture = $argv[1] ?? '';
if ($fixture === '' || !is_file($fixture)) {
    fwrite(STDERR, "Usage: php tests/storage-migration.test.php /path/to/empty-mariadb-config.json\n");
    exit(1);
}
$maria = json_decode(file_get_contents($fixture), true, 512, JSON_THROW_ON_ERROR)['mariadb'];
$dir = sys_get_temp_dir().'/dyws-migrate-'.bin2hex(random_bytes(8));
mkdir($dir, 0700);

function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

function migrate(string $from, string $to, ?string $expectedError = null): array {
    $command = [PHP_BINARY, __DIR__.'/../server/migrate-storage.php', $from, $to];
    $process = proc_open($command, [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    foreach ($pipes as $pipe) fclose($pipe);
    $status = proc_close($process);
    if ($expectedError !== null) {
        check($status === 1 && str_contains($error, $expectedError), 'Wrong refusal: '.$error);
        return [];
    }
    check($status === 0, 'Migration failed: '.$error);
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

try {
    $catalog = dirname(__DIR__).'/examples/starlit-diner/catalog.json';
    $password = 'fictional-migration-admin';
    $config = [
        'database' => $dir.'/source.sqlite',
        'tenant' => 'migration-fixture',
        'catalog' => $catalog,
        'tracking_secret' => bin2hex(random_bytes(32)),
        'public_base_url' => 'http://127.0.0.1',
        'manager_password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'drivers' => ['driver-one'=>['name'=>'Fictional Driver','password_hash'=>password_hash('fictional-driver-password', PASSWORD_DEFAULT)]],
    ];
    $sqlitePath = $dir.'/sqlite.json';
    $mariaPath = $dir.'/maria.json';
    $roundTripPath = $dir.'/round-trip.json';
    file_put_contents($sqlitePath, json_encode($config, JSON_THROW_ON_ERROR));
    $mariaConfig = array_replace($config, [
        'database_backend'=>'mariadb', 'database'=>$dir.'/storage.anchor', 'mariadb'=>$maria,
    ]);
    $finalConfig = array_replace($config, ['database'=>$dir.'/restored.sqlite']);
    // The copies must derive credentials from the transferred tables.
    unset($mariaConfig['manager_password_hash'], $mariaConfig['drivers'], $finalConfig['manager_password_hash'], $finalConfig['drivers']);
    file_put_contents($mariaPath, json_encode($mariaConfig, JSON_THROW_ON_ERROR));
    file_put_contents($roundTripPath, json_encode($finalConfig, JSON_THROW_ON_ERROR));

    [, $source] = dyws_bootstrap($sqlitePath);
    $receipt = $source->create([
        'idempotencyKey'=>bin2hex(random_bytes(16)),
        'customer'=>['name'=>'Fictional Guest','phone'=>'7805550142'],
        'lines'=>[['id'=>'breakfast0','variant'=>'','quantity'=>1]],
        'fulfillment'=>'delivery','address'=>'100 Fictional Street',
    ]);
    $id = $receipt['id'];
    $source->payment($id, 'capture');
    $source->change($id, 'accepted', 'manager');
    $source->change($id, 'preparing', 'manager');
    $history = new StatusHistory($source);
    $history->apply($id, ['action'=>'undo','revision'=>$history->summary($id)['revision']]);
    $trace = new PaymentTrace($source);
    $trace->record('ordering', 'fixture', 'test', $id, ['subject'=>$id]);
    $source->execute('INSERT INTO locations(tenant,order_id,driver_id,latitude,longitude,accuracy,recorded_at) VALUES(?,?,?,?,?,?,?)',
        [$source->tenant,$id,'driver-one','53.123456789012345','-113.12345678901234','8.25',time()]);
    $source->execute('INSERT INTO sessions VALUES(?,?,?,?,?)', [str_repeat('a',64),$source->tenant,'driver','driver-one',time()+600]);
    // Create a parent with a key that sorts after its child.
    $source->execute('INSERT INTO integration_keys(id,tenant,token_hash,name,scopes_json,created_at,expires_at) VALUES(?,?,?,?,?,?,?)',
        ['z-parent',$source->tenant,str_repeat('b',64),'Migration parent','[]',time(),time()+600]);
    $source->execute('INSERT INTO integration_keys(id,tenant,token_hash,name,scopes_json,parent_id,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?)',
        ['a-child',$source->tenant,str_repeat('c',64),'Migration child','[]','z-parent',time(),time()+600]);
    $source->execute("INSERT INTO business_events(id,tenant,order_id,kind,source_id,payload_json,created_at) VALUES(900,?,?,'fixture','fixture','{}',0)", [$source->tenant,$id]);
    $source->execute('DELETE FROM business_events WHERE id=900');
    $source->execute("INSERT INTO drivers(tenant,id,name,password_hash) VALUES('other-tenant','other-driver','Other Tenant Driver','hash')");
    new \dyws\Plugins\Booking\Booking($config, $source);
    $source->execute('INSERT INTO appointments(tenant,id,request_key,fingerprint,service,starts_at,ends_at,customer_json,token_hash,status,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
        [$source->tenant,'appointment','request','fingerprint','main',time(),time()+600,'{}','token','confirmed',time()]);
    $accommodationSchema = __DIR__.'/../plugins/accommodation/schema.sql';
    $hasAccommodation = is_file($accommodationSchema);
    if ($hasAccommodation) {
        $source->db->exec(file_get_contents($accommodationSchema));
        $source->execute('INSERT INTO accommodation_photos VALUES(?,?,?)', [$source->tenant,'PHOTO-1',str_repeat('eA==',25000)]);
    }
    // A late unsupported table must cause rollback rather than silently dropping records.
    $source->db->exec('CREATE TABLE zz_unmapped (id INTEGER PRIMARY KEY); INSERT INTO zz_unmapped VALUES (1)');
    unset($history, $trace, $source);
    $before = hash_file('sha256', $config['database']);
    migrate($sqlitePath, $mariaPath, 'Destination has no schema for zz_unmapped');
    check(hash_file('sha256', $config['database']) === $before, 'Migration changed its SQLite source.');
    $target = MariaDb::connect($maria);
    check((int)$target->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0, 'Rejected copy left MariaDB records behind.');
    $source = new PDO('sqlite:'.$config['database']);
    $source->exec("DROP TABLE zz_unmapped; INSERT INTO events(tenant,order_id,status,actor,created_at)
        VALUES('migration-fixture','absent-order','placed','test',0)");
    $invalid = StorageMigration::preview($config,$mariaConfig,true);
    check(array_column($invalid['checks'],'passed','label')['Source foreign keys']===false, 'Final preview missed an orphaned source record.');
    migrate($sqlitePath, $mariaPath, 'MariaDB referential integrity verification failed for events');
    check((int)$target->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0, 'Foreign key failure left MariaDB records behind.');
    $source->exec("DELETE FROM events WHERE order_id='absent-order'");
    unset($source);

    $forward = migrate($sqlitePath, $mariaPath);
    check($forward['tables']['orders'] === 1 && $forward['tables']['drivers'] === 2, 'Forward copy missed order or multi tenant records.');
    check($forward['tables']['appointments'] === 1 && (!$hasAccommodation || $forward['tables']['accommodation_photos'] === 1), 'Forward copy missed plugin records.');
    migrate($sqlitePath, $mariaPath, 'Use an empty destination.');
    [$effective, $store] = dyws_bootstrap($mariaPath);
    check(password_verify($password, $effective['manager_password_hash']), 'MariaDB did not retain the administrator credential.');
    check($store->tracking($id, $receipt['trackingToken'])['summary']['total'] === $receipt['total'], 'MariaDB did not retain the tracking capability.');
    $store->change($id, 'preparing', 'manager');
    check($store->query('SELECT MAX(id) AS id FROM business_events')[0]['id'] > 900, 'MariaDB reused a deleted business event ID.');
    $store->execute("INSERT INTO business_events(id,tenant,order_id,kind,source_id,payload_json,created_at) VALUES(1200,?,?,'fixture','fixture','{}',0)", [$store->tenant,$id]);
    $store->execute('DELETE FROM business_events WHERE id=1200');
    [, $left] = dyws_bootstrap($sqlitePath);
    foreach ([[$left,'10',10],[$left,'2',2],[$left,'overlap',3],[$left,'same',4],[$store,'overlap',8],[$store,'same',4],[$store,'other-only',7]] as [$db,$key,$hits]) {
        $db->execute('INSERT INTO limits(bucket,hits,expires_at) VALUES(?,?,?)',[$key,$hits,123456789]);
    }
    $forwardPreview = StorageMigration::preview($config, $mariaConfig);
    $reversePreview = StorageMigration::preview($mariaConfig, $config);
    $rows = array_column($forwardPreview['tables'],null,'table');
    $reverseRows = array_column($reversePreview['tables'],null,'table');
    check($rows['limits']['sourceOnly']===2 && $rows['limits']['destinationOnly']===1 &&
        $rows['limits']['matching']===1 && $rows['limits']['different']===1, 'Independently populated limits comparison is inaccurate.');
    check($reverseRows['limits']['sourceOnly']===1 && $reverseRows['limits']['destinationOnly']===2 &&
        $reverseRows['limits']['different']===1, 'Reversing the comparison did not reverse the exclusive counts.');
    check($rows['orders']['different']===1 && $rows['drivers']['matching']===2, 'The preview missed changed orders or matching cross tenant records.');
    check(count($forwardPreview['blockers'])===1 && count($reversePreview['blockers'])===2, 'The preview must block both populated destinations.');
    check($left->query("SELECT hits FROM limits WHERE bucket='overlap'")[0]['hits']===3
        && $store->query("SELECT hits FROM limits WHERE bucket='overlap'")[0]['hits']===8, 'Preview changed a conflicting record.');
    $emptyPreview = StorageMigration::preview($mariaConfig,$finalConfig,true);
    check(!$emptyPreview['blockers'] && !file_exists($finalConfig['database']), 'Preview must leave an unused SQLite path untouched.');
    unset($left, $db);
    unset($store);
    $target->exec('CREATE TABLE zz_unmapped (id BIGINT PRIMARY KEY) ENGINE=InnoDB');
    $target->exec('INSERT INTO zz_unmapped VALUES (1)');
    migrate($mariaPath, $roundTripPath, 'Destination has no schema for zz_unmapped');
    check(!file_exists($finalConfig['database']), 'Rejected reverse copy published a partial SQLite database.');
    $target->exec('DROP TABLE zz_unmapped');
    $back = migrate($mariaPath, $roundTripPath);
    check($back['tables']['business_events'] === $forward['tables']['business_events']+1, 'Reverse copy duplicated or dropped journal entries.');
    migrate($mariaPath, $roundTripPath, 'Choose an unused absolute path');
    [$effective, $restored] = dyws_bootstrap($roundTripPath);
    check(password_verify($password, $effective['manager_password_hash']), 'Restored SQLite did not retain the administrator credential.');
    check($restored->get($id)['status'] === 'preparing', 'Restored SQLite missed the MariaDB update.');
    check($restored->query('SELECT name FROM drivers WHERE tenant=?', ['other-tenant'])[0]['name'] === 'Other Tenant Driver', 'Restored SQLite missed a secondary tenant.');
    if ($hasAccommodation) check(strlen($restored->query('SELECT encoded FROM accommodation_photos')[0]['encoded']) === 100000, 'A plugin payload was truncated.');
    $restored->change($id, 'ready', 'manager');
    check($restored->query('SELECT MAX(id) AS id FROM business_events')[0]['id'] === 1201, 'Restored triggers did not continue the business event journal.');
    echo "Storage migration and comparison passed in both directions, including independent and conflicting records, final checks and rollback.\n";
} finally {
    unset($restored, $store, $source, $target);
    foreach (glob($dir.'/*') as $file) if (is_file($file)) unlink($file);
    rmdir($dir);
}
