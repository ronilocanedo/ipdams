<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/private/app/DivisionWithholdingRegister.php';
ini_set('display_errors','0');ini_set('log_errors','1');ini_set('session.use_strict_mode','1');ini_set('session.cookie_httponly','1');ini_set('session.cookie_samesite','Lax');ini_set('session.cookie_secure',((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https')?'1':'0');session_name('IPDAMSSESSID');session_start();
header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: no-referrer');header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
require_once dirname(__DIR__).'/private/app/DivisionWithholdingPrint.php';
try{demand(($_SERVER['REQUEST_METHOD']??'GET')==='GET','Method not allowed',405);$db=database();$user=currentUser($db);$report=(new DivisionWithholdingRegister($db,$user))->report($_GET,true);$division=one($db,'SELECT name FROM organizations WHERE id=?',[$report['division_id']]);demand($division!==null,'Division unavailable',404);dwpRender($report,$division['name']);}
catch(DomainError $e){http_response_code($e->status);echo '<h1>Report unavailable</h1><p>'.dwpH($e->getMessage()).'</p>';}
catch(Throwable $e){http_response_code(500);error_log('Division withholding print: '.$e->getMessage());echo '<h1>Report unavailable</h1><p>The report could not be verified. Return to the register and try again.</p>';}
