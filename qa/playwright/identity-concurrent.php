<?php
require __DIR__.'/../../private/app/bootstrap.php';
demand(cfg('APP_ENV')==='test'&&cfg('DB_HOST')==='ipdams-management-qa-db'&&cfg('DB_NAME')==='ipdams_management_qa','Synthetic QA only',403);
try{q(database(),"UPDATE users SET username='CONCURRENT.CLAIM' WHERE id=6");exit(1);}
catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1062)throw $e;echo "DUPLICATE_REJECTED\n";}
