<?php
declare(strict_types=1);
namespace dyws;

use PDO;
use RuntimeException;

/** Copy an offline DYWS database between supported engines with a verified destination. */
final class StorageMigration {
    public static function renderWizard(): void {
        require __DIR__.'/views/storage-wizard.php';
    }

    public static function run(array $sourceConfig, array $targetConfig): array {
        $sourceMaria = MariaDb::options($sourceConfig);
        $targetMaria = MariaDb::options($targetConfig);
        if (($sourceMaria === null) === ($targetMaria === null)) {
            throw new RuntimeException('Select SQLite on one side and MariaDB on the other.');
        }
        $tenant = $sourceConfig['tenant'] ?? '';
        if ($tenant === '' || $tenant !== ($targetConfig['tenant'] ?? null)) {
            throw new RuntimeException('Both configurations must identify the same primary tenant.');
        }

        $secret = $sourceConfig['tracking_secret'] ?? null;
        $targetSecret = $targetConfig['tracking_secret'] ?? null;
        if (!is_string($secret) || strlen($secret) < 32 || !is_string($targetSecret) || !hash_equals($secret, $targetSecret)) {
            throw new RuntimeException('Retain the same tracking secret in both private configurations.');
        }

        $source = $sourceMaria === null ? self::openSqlite($sourceConfig['database']) : MariaDb::connect($sourceMaria);
        if ($sourceMaria !== null) self::requireInnoDb($source);
        $stage = null;
        try {
            if ($targetMaria === null) {
                $path = $targetConfig['database'];
                if (!is_string($path) || !str_starts_with($path, '/') || !is_dir(dirname($path)) || file_exists($path) || is_link($path)) {
                    throw new RuntimeException('Choose an unused absolute path for the new SQLite file.');
                }
                $stage = tempnam(dirname($path), '.dyws-migrate-');
                if ($stage === false) throw new RuntimeException('Could not stage the new SQLite database.');
                $target = self::initializeSqlite($stage, $tenant);
            } else {
                $target = MariaDb::connect($targetMaria, true);
                self::requireInnoDb($target);
                self::requireEmpty($target, true);
                MariaDb::provision($targetMaria);
                $target = MariaDb::connect($targetMaria);
            }

            if ($sourceMaria !== null || $targetMaria !== null) {
                $buffered = class_exists(\Pdo\Mysql::class)
                    ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
                ($sourceMaria !== null ? $source : $target)->setAttribute($buffered, false);
            }
            $source->exec($sourceMaria === null ? 'BEGIN' : 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
            $result = self::copy($source, $sourceMaria !== null, $target, $targetMaria !== null, $tenant);
            $source->exec('ROLLBACK');
            if ($stage !== null) {
                $target->exec('PRAGMA wal_checkpoint(TRUNCATE)');
                $target->query('PRAGMA journal_mode=DELETE')->fetchColumn();
                unset($target);
                if (!link($stage, $path)) throw new RuntimeException('Could not publish the new SQLite file without replacing an existing file.');
            }
            return $result;
        } finally {
            unset($target, $source);
            if (is_string($stage)) {
                foreach ([$stage, $stage.'-wal', $stage.'-shm', $stage.'-journal'] as $file) {
                    if (is_file($file)) unlink($file);
                }
            }
        }
    }

    /** Snapshot both databases without initializing an empty destination or exposing record values. */
    public static function preview(array $sourceConfig, array $targetConfig, bool $final = false): array {
        $sourceMaria = MariaDb::options($sourceConfig);
        $targetMaria = MariaDb::options($targetConfig);
        if (($sourceMaria === null) === ($targetMaria === null)) {
            throw new RuntimeException('Configure one SQLite database and one MariaDB database.');
        }
        $source = self::previewConnection($sourceConfig, $sourceMaria);
        if ($source === null) throw new RuntimeException('The source SQLite file does not exist.');
        $target = self::previewConnection($targetConfig, $targetMaria);
        $leftTables = self::tables($source, $sourceMaria !== null);
        $rightTables = $target ? self::tables($target, $targetMaria !== null) : [];
        $bundled = null;
        $bundledTables = [];
        $names = array_unique([...$leftTables, ...$rightTables]);
        sort($names);
        $tables = [];
        $totals = ['source'=>0,'destination'=>0,'sourceOnly'=>0,'destinationOnly'=>0,'matching'=>0,'different'=>0];
        $blockers = [];
        foreach ($names as $name) {
            $left = in_array($name, $leftTables, true);
            $right = in_array($name, $rightTables, true);
            $quoted = self::identifier($name);
            $leftCount = $left ? (int)$source->query("SELECT COUNT(*) FROM $quoted")->fetchColumn() : 0;
            $rightCount = $right ? (int)$target->query("SELECT COUNT(*) FROM $quoted")->fetchColumn() : 0;
            $row = ['table'=>$name,'source'=>$leftCount,'destination'=>$rightCount,
                'sourceOnly'=>$leftCount,'destinationOnly'=>$rightCount,'matching'=>0,'different'=>0,'compatible'=>true];
            if ($left && $right) {
                $columns = self::columns($source, $sourceMaria !== null, $name);
                $otherColumns = self::columns($target, $targetMaria !== null, $name);
                $keys = self::primaryKey($source, $sourceMaria !== null, $name);
                $otherKeys = self::primaryKey($target, $targetMaria !== null, $name);
                $row['compatible'] = !array_diff($columns, $otherColumns) && !array_diff($otherColumns, $columns) && $keys === $otherKeys;
                if ($row['compatible'] && $leftCount && $rightCount) {
                    $row = array_replace($row, self::compareRows($source, $target, $quoted, $columns, $keys));
                }
            } elseif ($left && $leftCount) {
                if ($bundled === null) {
                    $bundled = self::initializeSqlite(':memory:', (string)($sourceConfig['tenant'] ?? ''));
                    $bundledTables = self::tables($bundled, false);
                }
                $columns = self::columns($source, $sourceMaria !== null, $name);
                $expected = in_array($name, $bundledTables, true) ? self::columns($bundled, false, $name) : [];
                $row['compatible'] = $expected && !array_diff($columns, $expected) && !array_diff($expected, $columns);
            }
            if (!$row['compatible']) {
                $blockers['schema'] = 'A source table needs a compatible destination schema.';
                $row['sourceOnly'] = $row['destinationOnly'] = $row['matching'] = $row['different'] = null;
            }
            foreach ($totals as $key => &$total) $total += $row[$key] ?? 0;
            unset($total);
            $tables[] = $row;
        }
        if (!in_array('orders',$leftTables,true) || !in_array('business_events',$leftTables,true)) {
            $blockers['source'] = 'The source database needs an initialized DYWS schema.';
        } elseif ($sourceMaria !== null) {
            try {
                $version = (int)$source->query('SELECT version FROM dyws_storage WHERE id=1')->fetchColumn();
                if ($version !== 1) $blockers['source'] = 'The source MariaDB schema needs updating.';
            } catch (\PDOException $error) {
                if (($error->errorInfo[1] ?? null) !== 1146) throw $error;
                $blockers['source'] = 'The source MariaDB schema needs initializing.';
            }
        }
        if ($totals['destination']) $blockers['destination'] = 'The destination already has records. The transfer requires an empty destination.';
        if ($targetMaria === null && $target) $blockers['path'] = 'The destination SQLite file already exists. Choose a new file path for the transfer.';
        $secret = $sourceConfig['tracking_secret'] ?? null;
        if (($sourceConfig['tenant'] ?? '') === '' || ($sourceConfig['tenant'] ?? null) !== ($targetConfig['tenant'] ?? null) ||
            !is_string($secret) || strlen($secret) < 32 || !hash_equals($secret, (string)($targetConfig['tracking_secret'] ?? ''))) {
            $blockers['identity'] = 'Both configurations must retain the same primary tenant and tracking secret.';
        }
        if ($final && !isset($blockers['source'])) {
            try {
                self::validateReferences($source, $sourceMaria !== null);
            } catch (\PDOException $error) {
                throw $error;
            } catch (RuntimeException) {
                $blockers['integrity'] = 'Some source records refer to missing records. Repair the source database before transfer.';
            }
        }
        $checks = [
            ['label'=>'Source schema initialized', 'passed'=>!isset($blockers['source'])],
            ['label'=>'Destination available', 'passed'=>!isset($blockers['destination']) && !isset($blockers['path'])],
            ['label'=>'Compatible tables and columns', 'passed'=>!isset($blockers['schema'])],
            ['label'=>'Same primary tenant and tracking secret', 'passed'=>!isset($blockers['identity'])],
        ];
        if ($final && !isset($blockers['source'])) $checks[] = ['label'=>'Source foreign keys', 'passed'=>!isset($blockers['integrity'])];
        return ['source'=>$sourceMaria === null?'SQLite':'MariaDB','destination'=>$targetMaria === null?'SQLite':'MariaDB',
            'tables'=>$tables,'totals'=>$totals,'checks'=>$checks,'blockers'=>array_values($blockers),'checkedAt'=>gmdate(DATE_ATOM)];
    }

    private static function previewConnection(array $config, ?array $maria): ?PDO {
        if ($maria === null) {
            $path = $config['database'] ?? '';
            if (!is_string($path) || !str_starts_with($path, '/') || !is_dir(dirname($path))) {
                throw new RuntimeException('The SQLite configuration needs an absolute path in an existing private directory.');
            }
            if (!is_file($path)) {
                if (file_exists($path) || is_link($path)) throw new RuntimeException('The SQLite path is unavailable.');
                return null;
            }
            $db = self::openSqlite($path);
            $db->exec('BEGIN');
            return $db;
        }
        $db = MariaDb::connect($maria, true);
        self::requireInnoDb($db);
        $attribute = class_exists(\Pdo\Mysql::class) ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $db->setAttribute($attribute, false);
        $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        return $db;
    }

    private static function compareRows(PDO $source, PDO $target, string $table, array $columns, array $keys): array {
        $fields = implode(',', array_map(self::identifier(...), $columns));
        $keys = $keys ?: $columns;
        $order = implode(',', array_map(self::identifier(...), $keys));
        $left = $source->query("SELECT $fields FROM $table ORDER BY $order");
        $right = $target->query("SELECT $fields FROM $table ORDER BY $order");
        $a = $left->fetch();
        $b = $right->fetch();
        $counts = ['sourceOnly'=>0,'destinationOnly'=>0,'matching'=>0,'different'=>0];
        while ($a !== false || $b !== false) {
            $comparison = $a === false ? 1 : ($b === false ? -1 : self::compareKeys($a, $b, $keys));
            if ($comparison < 0) {
                $counts['sourceOnly']++;
                $a = $left->fetch();
            } elseif ($comparison > 0) {
                $counts['destinationOnly']++;
                $b = $right->fetch();
            } else {
                $counts[$a === $b ? 'matching' : 'different']++;
                $a = $left->fetch();
                $b = $right->fetch();
            }
        }
        return $counts;
    }

    private static function compareKeys(array $a, array $b, array $keys): int {
        foreach ($keys as $key) {
            if ($a[$key] === $b[$key]) continue;
            if ($a[$key] === null || $b[$key] === null) return $a[$key] === null ? -1 : 1;
            $comparison = is_string($a[$key]) && is_string($b[$key])
                ? strcmp($a[$key], $b[$key]) : ($a[$key] <=> $b[$key]);
            if ($comparison !== 0) return $comparison;
        }
        return 0;
    }

    private static function openSqlite(string $path): PDO {
        if (!is_file($path)) throw new RuntimeException('The SQLite source database does not exist.');
        $attribute = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS;
        $readOnly = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READONLY : PDO::SQLITE_OPEN_READONLY;
        return new PDO('sqlite:'.$path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            $attribute => $readOnly,
        ]);
    }

    private static function initializeSqlite(string $stage, string $tenant): PDO {
        $plugins = dirname(__DIR__, 3).'/plugins';
        require_once __DIR__.'/OrderArchive.php';
        require_once __DIR__.'/StatusHistory.php';
        require_once $plugins.'/booking/Booking.php';
        require_once $plugins.'/order-reporting/PdfArchive.php';
        require_once $plugins.'/order-reporting/ReportEmail.php';
        $original = $GLOBALS['dyws_config'] ?? null;
        $GLOBALS['dyws_config'] = ['tracking_secret' => bin2hex(random_bytes(32))];
        try {
            $store = new Store($stage, [], $tenant);
        } finally {
            if ($original === null) unset($GLOBALS['dyws_config']);
            else $GLOBALS['dyws_config'] = $original;
        }
        new StatusHistory($store);
        new OrderArchive($store);
        new PaymentTrace($store);
        new Plugins\Booking\Booking(['database' => $stage], $store);
        new Plugins\OrderReporting\PdfArchive($store, ['database' => $stage]);
        new Plugins\OrderReporting\ReportEmail($store, []);
        $store->db->exec(file_get_contents(__DIR__.'/accounts.sql'));
        foreach (['accommodation', 'openstreetmap', 'order-printer'] as $plugin) {
            $schema = $plugins.'/'.$plugin.'/schema.sql';
            if (is_file($schema)) $store->db->exec(file_get_contents($schema));
        }
        return $store->db;
    }

    private static function identifier(string $name): string {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /** Exclude engine bookkeeping, which is handled independently. */
    private static function tables(PDO $database, bool $maria): array {
        $sql = $maria
            ? "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' AND table_name<>'dyws_storage'"
            : "SELECT name FROM sqlite_schema WHERE type='table' AND substr(name,1,7)<>'sqlite_'";
        return $database->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function requireInnoDb(PDO $database): void {
        $table = $database->query("SELECT table_name FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_type='BASE TABLE' AND engine<>'InnoDB'")->fetchColumn();
        if ($table !== false) throw new RuntimeException('MariaDB migration requires InnoDB for table '.$table.'.');
    }

    private static function requireEmpty(PDO $database, bool $maria): void {
        foreach (self::tables($database, $maria) as $name) {
            if ($database->query('SELECT 1 FROM '.self::identifier($name).' LIMIT 1')->fetchColumn()) {
                throw new RuntimeException('Destination contains records in '.$name.'. Use an empty destination.');
            }
        }
    }

    /** Copy only persisted columns. Generated columns are recomputed by the target engine. */
    private static function columns(PDO $database, bool $maria, string $table): array {
        if ($maria) {
            $query = $database->prepare("SELECT column_name FROM information_schema.columns
                WHERE table_schema=DATABASE() AND table_name=? AND is_generated='NEVER' ORDER BY ordinal_position");
            $query->execute([$table]);
            return $query->fetchAll(PDO::FETCH_COLUMN);
        }
        $rows = $database->query('PRAGMA table_xinfo('.self::identifier($table).')')->fetchAll();
        return array_column(array_filter($rows, fn(array $column): bool => $column['hidden'] === 0), 'name');
    }

    private static function copy(PDO $source, bool $fromMaria, PDO $target, bool $toMaria, string $tenant): array {
        if ($toMaria) {
            $target->exec('SET FOREIGN_KEY_CHECKS=0, @dyws_storage_copy=1');
            MariaDb::beginWrite($target);
        } else {
            $target->exec('PRAGMA foreign_keys=OFF');
            $target->exec('BEGIN IMMEDIATE');
            foreach (['placed', 'order', 'refund', 'checkout'] as $trigger) {
                $target->exec('DROP TRIGGER dyws_business_'.$trigger);
            }
        }
        try {
            self::requireEmpty($target, $toMaria);
            $destination = self::tables($target, $toMaria);
            $sourceTables = self::tables($source, $fromMaria);
            $counts = $verification = [];
            foreach ($sourceTables as $table) {
                if (!in_array($table, $destination, true)) {
                    if (!$source->query('SELECT 1 FROM '.self::identifier($table).' LIMIT 1')->fetchColumn()) continue;
                    throw new RuntimeException('Destination has no schema for '.$table.'.');
                }
                $columns = self::columns($source, $fromMaria, $table);
                $targetColumns = self::columns($target, $toMaria, $table);
                if (array_diff($columns, $targetColumns) || array_diff($targetColumns, $columns)) {
                    throw new RuntimeException('Column mismatch for '.$table.'. Update both schemas before retrying.');
                }
                [$counts[$table], $verification[$table]] = self::copyTable($source, $fromMaria, $target, $table, $columns);
            }
            self::preserveBusinessSequence($source, $fromMaria, $target, $toMaria, $tenant);
            self::validateReferences($target, $toMaria);
            foreach ($verification as $table => [$select, $expected]) {
                $actual = hash_init('sha256');
                $read = $target->query($select);
                while (($row = $read->fetch(PDO::FETCH_NUM)) !== false) hash_update($actual, serialize($row));
                if ($expected !== hash_final($actual)) {
                    throw new RuntimeException('Destination content verification failed for '.$table.'.');
                }
            }
            foreach (array_diff($destination, $sourceTables) as $table) {
                if ($target->query('SELECT 1 FROM '.self::identifier($table).' LIMIT 1')->fetchColumn()) {
                    throw new RuntimeException('Unexpected destination records in '.$table.'.');
                }
            }
            if (!$toMaria) $target->exec(file_get_contents(__DIR__.'/business-events.sql'));
            $target->exec('COMMIT');
            ksort($counts);
            return $counts;
        } catch (\Throwable $error) {
            if (!$toMaria || $target->inTransaction()) $target->exec('ROLLBACK');
            throw $error;
        }
    }

    private static function copyTable(PDO $source, bool $fromMaria, PDO $target, string $table, array $columns): array {
        $name = self::identifier($table);
        $fields = implode(',', array_map(self::identifier(...), $columns));
        $order = implode(',', array_map(self::identifier(...), self::primaryKey($source, $fromMaria, $table) ?: $columns));
        $select = "SELECT $fields FROM $name ORDER BY $order";
        $placeholders = implode(',', array_fill(0, count($columns), '?'));
        $insert = $target->prepare("INSERT INTO $name ($fields) VALUES ($placeholders)");
        $read = $source->query($select);
        $expected = hash_init('sha256');
        $count = 0;
        while (($row = $read->fetch(PDO::FETCH_NUM)) !== false) {
            hash_update($expected, serialize($row));
            foreach ($row as $index => $value) {
                $type = match (true) {
                    $value === null => PDO::PARAM_NULL,
                    is_int($value) => PDO::PARAM_INT,
                    default => PDO::PARAM_STR,
                };
                if (is_float($value)) $value = json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
                $insert->bindValue($index+1, $value, $type);
            }
            $insert->execute();
            $count++;
        }
        $read->closeCursor();
        return [$count, [$select, hash_final($expected)]];
    }

    private static function primaryKey(PDO $database, bool $maria, string $table): array {
        if ($maria) {
            $query = $database->prepare("SELECT column_name FROM information_schema.key_column_usage
                WHERE table_schema=DATABASE() AND table_name=? AND constraint_name='PRIMARY' ORDER BY ordinal_position");
            $query->execute([$table]);
            $keys = $query->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $keys = [];
            foreach ($database->query('PRAGMA table_info('.self::identifier($table).')') as $column) {
                if ($column['pk']) $keys[$column['pk']] = $column['name'];
            }
            ksort($keys);
        }
        return array_values($keys);
    }

    private static function preserveBusinessSequence(PDO $source, bool $fromMaria, PDO $target, bool $toMaria, string $tenant): void {
        $maximum = (int)$source->query('SELECT COALESCE(MAX(id),0) FROM business_events')->fetchColumn();
        $sequence = $fromMaria
            ? (int)$source->query("SELECT auto_increment FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='business_events'")->fetchColumn() - 1
            : (int)$source->query("SELECT seq FROM sqlite_sequence WHERE name='business_events'")->fetchColumn();
        if ($sequence <= $maximum) return;
        // A transient event advances the destination sequence using transactional DML.
        $insert = $target->prepare("INSERT INTO business_events(id,tenant,order_id,kind,source_id,payload_json,created_at)
            VALUES (?,?,'','migration.sequence','','{}',0)");
        $insert->execute([$sequence, $tenant]);
        $delete = $target->prepare('DELETE FROM business_events WHERE id=?');
        $delete->execute([$sequence]);
    }

    private static function validateReferences(PDO $target, bool $maria): void {
        if (!$maria) {
            if ($target->query('PRAGMA foreign_key_check')->fetch()) {
                throw new RuntimeException('SQLite referential integrity verification failed.');
            }
            return;
        }
        $references = [];
        foreach ($target->query("SELECT table_name,constraint_name,column_name,referenced_table_name,referenced_column_name
            FROM information_schema.key_column_usage
            WHERE table_schema=DATABASE() AND referenced_table_name IS NOT NULL ORDER BY ordinal_position") as $key) {
            $references[$key['table_name']][$key['constraint_name']][] = $key;
        }
        foreach ($references as $table => $constraints) {
            foreach ($constraints as $keys) {
                $nonNull = $match = [];
                foreach ($keys as $key) {
                    $child = 'child.'.self::identifier($key['column_name']);
                    $parent = 'parent.'.self::identifier($key['referenced_column_name']);
                    $nonNull[] = $child.' IS NOT NULL';
                    $match[] = $parent.'='.$child;
                }
                $query = 'SELECT 1 FROM '.self::identifier($table).' child WHERE '.implode(' AND ', $nonNull)
                    .' AND NOT EXISTS (SELECT 1 FROM '.self::identifier($keys[0]['referenced_table_name'])
                    .' parent WHERE '.implode(' AND ', $match).') LIMIT 1';
                if ($target->query($query)->fetchColumn()) {
                    throw new RuntimeException('MariaDB referential integrity verification failed for '.$table.'.');
                }
            }
        }
    }
}
