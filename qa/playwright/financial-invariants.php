<?php
require __DIR__.'/../../private/app/Domain.php';
demand(PHP_SAPI==='cli'&&cfg('APP_ENV')==='test'&&cfg('DB_HOST')==='ipdams-management-qa-db'&&cfg('DB_NAME')==='ipdams_management_qa','Disposable QA only',403);
$db=database();$tables=q($db,'SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);$hashes=[];
foreach($tables as $table){demand((bool)preg_match('/^[a-z_]+$/D',$table),'Unexpected table');$rows=q($db,"SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);$encoded=array_map(fn($r)=>json_encode($r,JSON_THROW_ON_ERROR),$rows);sort($encoded,SORT_STRING);$hashes[$table]=['rows'=>count($rows),'sha256'=>hash('sha256',implode("\n",$encoded))];}
ksort($hashes);echo json_encode($hashes,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
