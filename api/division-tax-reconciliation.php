<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/private/app/DivisionTaxReconciliation.php';
require_once dirname(__DIR__).'/private/app/DivisionTaxReconciliationView.php';
ini_set('display_errors','0');ini_set('log_errors','1');ini_set('session.use_strict_mode','1');ini_set('session.cookie_httponly','1');ini_set('session.cookie_samesite','Lax');ini_set('session.cookie_secure',((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https')?'1':'0');session_name('IPDAMSSESSID');session_start();
header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: SAMEORIGIN');header('Referrer-Policy: no-referrer');header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'");
$db=null;
try {demand(($_SERVER['REQUEST_METHOD']??'GET')==='GET','Method not allowed',405);$db=database();$user=currentUser($db);session_write_close();$db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$db->beginTransaction();$r=(new DivisionTaxReconciliation($db,$user))->report($_GET);$db->commit();if(($_GET['export']??'')==='csv'){header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="IPDAMS_Monthly_Withholding_'.$r['month'].'.csv"');dtrExport($r);}else dtrRender($r);}
catch(DomainError $e){if($db&&$db->inTransaction())$db->rollBack();http_response_code($e->status);echo '<h1>Reconciliation unavailable</h1><p>'.dtrH($e->getMessage()).'</p>';}
catch(Throwable $e){if($db&&$db->inTransaction())$db->rollBack();http_response_code(500);error_log('Division monthly reconciliation: '.$e->getMessage());echo '<h1>Reconciliation unavailable</h1><p>The report could not be verified. No partial balances are displayed.</p>';}
