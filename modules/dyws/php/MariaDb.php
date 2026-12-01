<?php
declare(strict_types=1);
namespace dyws;

use PDO;
use PDOException;

final class MariaDb {
 public static function options(array $config):?array {
  $backend=$config['database_backend']??'sqlite';
  if($backend==='sqlite')return null;
  if($backend!=='mariadb'||!is_array($config['mariadb']??null))throw new ApiError('Check the database backend configuration.',503);
  if(!is_string($config['database']??null)||!str_starts_with($config['database'],'/')||!is_dir(dirname($config['database']))||file_exists($config['database'])||is_link($config['database']))throw new ApiError('MariaDB requires an unused anchor path in a private directory.',503);
  return $config['mariadb'];
 }

 public static function connect(array $options,bool $provisioning=false):PDO {
  if(!extension_loaded('pdo_mysql'))throw new ApiError('Enable the PHP pdo_mysql extension for MariaDB.',503);
  $name=$options['name']??null;
  $socket=$options['socket']??null;
  $host=$options['host']??'localhost';
  $port=$options['port']??3306;
  if(!is_string($name)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$name)
   ||!is_string($options['user']??null)||$options['user']===''||!is_string($options['password']??null)
   ||!is_string($host)||!preg_match('/^[A-Za-z0-9.:-]+$/D',$host)||!is_int($port)||$port<1||$port>65535
   ||($socket!==null&&(!is_string($socket)||!preg_match('~^/[^;\x00-\x1f]+$~D',$socket))))throw new ApiError('Check the MariaDB connection settings.',503);
  $endpoint=$socket===null?"host=$host;port=$port":"unix_socket=$socket";
  try{
   $db=new PDO("mysql:$endpoint;dbname=$name;charset=utf8mb4",$options['user'],$options['password'],[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
    (class_exists(\Pdo\Mysql::class)?\Pdo\Mysql::ATTR_MULTI_STATEMENTS:PDO::MYSQL_ATTR_MULTI_STATEMENTS)=>false,
   ]);
  }catch(PDOException){throw new ApiError('Could not connect to MariaDB. Check the private connection settings.',503);}
  $db->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,PIPES_AS_CONCAT'");
  $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
  $db->exec('SET SESSION innodb_lock_wait_timeout=5');
  if(!$provisioning){
   try{$version=$db->query('SELECT version FROM dyws_storage WHERE id=1')->fetchColumn();}
   catch(PDOException){throw new ApiError('Initialize the DYWS MariaDB schema before starting the site.',503);}
   if((int)$version!==1)throw new ApiError('The DYWS MariaDB schema version does not match this installation.',503);
  }
  return $db;
 }

 public static function provision(array $options):void {
  $db=self::connect($options,true);
  $schema=file_get_contents(__DIR__.'/mariadb.sql');
  if($schema===false)throw new \RuntimeException('The MariaDB schema file is missing.');
  foreach(explode(';',$schema) as $statement){
   if(trim($statement)!=='')$db->exec($statement);
  }
 }

 /** Serialize read then write operations across requests, as SQLite BEGIN IMMEDIATE does. */
 public static function beginWrite(PDO $db):void {
  $db->beginTransaction();
  try{$db->query('SELECT id FROM dyws_storage WHERE id=1 FOR UPDATE')->fetchColumn();}
  catch(\Throwable $e){$db->rollBack();throw $e;}
 }

 public static function statement(string $sql):string {
  if(str_starts_with($sql,'INSERT')){
   $sql=preg_replace('/^INSERT OR IGNORE INTO /','INSERT INTO ',$sql);
   $sql=preg_replace('/ ON CONFLICT\((\w+)[^)]*\) DO NOTHING$/',' ON DUPLICATE KEY UPDATE $1=$1',$sql);
   if(str_contains($sql,' DO UPDATE SET ')){
    $sql=preg_replace('/ ON CONFLICT\([^)]*\) DO UPDATE SET /',' ON DUPLICATE KEY UPDATE ',$sql);
    $sql=preg_replace('/\bexcluded\.(\x60?\w+\x60?)/','VALUES($1)',$sql);
    $sql=str_replace(['min(first_used_at,','max(last_used_at,'],['LEAST(first_used_at,','GREATEST(last_used_at,'],$sql);
   }
  }
  return str_ireplace(['json_extract(', ' AS INTEGER)'],['JSON_VALUE(', ' AS SIGNED)'],$sql);
 }
}
