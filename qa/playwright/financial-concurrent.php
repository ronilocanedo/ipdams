<?php
require __DIR__.'/../../private/app/Domain.php';
demand(PHP_SAPI==='cli'&&cfg('APP_ENV')==='test'&&cfg('DB_HOST')==='ipdams-management-qa-db'&&cfg('DB_NAME')==='ipdams_management_qa','Disposable QA only',403);
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$until=(float)$input['start'];unset($input['start']);while(microtime(true)<$until)usleep(10000);
try{$r=(new Domain(database(),['id'=>1,'role'=>'SUPER_ADMIN']))->finalizeDV($input);echo json_encode(['status'=>'FINALIZED','result'=>$r],JSON_THROW_ON_ERROR);}
catch(DomainError $e){echo json_encode(['status'=>'REJECTED','code'=>$e->status,'error'=>$e->getMessage()],JSON_THROW_ON_ERROR);}
