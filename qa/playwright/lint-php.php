<?php
$files=['api/index.php','api/property-transfer-intake.php','private/app/AccountIdentity.php','private/app/Domain.php','private/app/bootstrap.php','private/app/TravelWorkflow.php','private/app/PropertyTransferAcceptance.php','qa/playwright/identity-database.php','qa/playwright/identity-concurrent.php','qa/playwright/management-web-fixture.php'];
$files=array_values(array_unique(array_merge($files,['api/withholding-reports.php'],glob('qa/playwright/*.php'))));
$failed=false;foreach($files as $file){$output=[];$code=0;exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1',$output,$code);echo implode("\n",$output)."\n";if($code)$failed=true;}exit($failed?1:0);
