$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$out=Join-Path $PSScriptRoot 'results-finance'
$names=docker container ls --all --format '{{.Names}}'
if($names -contains 'ipdams-management-qa-web' -or $names -contains 'ipdams-management-qa-db'){throw 'Refusing to reuse existing QA containers'}
if(Test-Path (Join-Path $out 'financial-state.json')){throw 'Preserve completed test evidence before starting a fresh run'}
try{
    & (Join-Path $PSScriptRoot 'start-financial-qa.ps1')
    docker exec ipdams-management-qa-web php qa/playwright/financial-lifecycle.php | Out-File -Encoding utf8 (Join-Path $out 'financial-lifecycle.txt')
    if($LASTEXITCODE -ne 0){throw 'Financial lifecycle failed; inspect retained evidence'}
    docker cp ipdams-management-qa-web:/tmp/ipdams-financial-qa-state.json (Join-Path $out 'financial-state.json')
    docker exec ipdams-management-qa-web php qa/playwright/financial-invariants.php | Out-File -Encoding utf8 (Join-Path $out 'before-prints.json')
    foreach($script in @('financial-prints.cjs','financial-ui-prints.cjs')){
        docker run --rm --pull never --network ipdams-management-qa-isolated --entrypoint node --mount "type=bind,source=$root,target=/work,readonly" --mount "type=bind,source=$out,target=/work/qa/playwright/results-finance" --workdir /work nonius-release-verification-browser:latest "qa/playwright/$script"
        if($LASTEXITCODE -ne 0){throw "$script failed"}
    }
    docker exec ipdams-management-qa-web php qa/playwright/financial-invariants.php | Out-File -Encoding utf8 (Join-Path $out 'after-prints.json')
    & (Join-Path $PSScriptRoot 'verify-financial-artifacts.ps1')
    foreach($script in @('private/tests/unit.php','private/tests/settings_smoke.php','qa/playwright/lint-php.php','qa/playwright/report-rules.php')){
        docker exec ipdams-management-qa-web php $script | Out-File -Encoding utf8 (Join-Path $out ((Split-Path $script -Leaf)+'.txt'))
        if($LASTEXITCODE -ne 0){throw "$script failed"}
    }
    docker cp (Join-Path $PSScriptRoot 'backup-synthetic.sh') ipdams-management-qa-db:/tmp/backup-synthetic.sh
    docker exec -e MYSQL_PWD=SyntheticOnly-Disposable469 ipdams-management-qa-db sh /tmp/backup-synthetic.sh
    if($LASTEXITCODE -ne 0){throw 'Synthetic restore failed'}
    $tables=docker exec -e MYSQL_PWD=SyntheticOnly-Disposable469 ipdams-management-qa-db mariadb -uroot --batch --skip-column-names -e 'SHOW TABLES FROM ipdams_management_qa'
    $restore=@()
    foreach($table in $tables){
        if($table -notmatch '^[a-z_]+$'){throw 'Unexpected table name'}
        $rows=docker exec -e MYSQL_PWD=SyntheticOnly-Disposable469 ipdams-management-qa-db mariadb -uroot --batch --skip-column-names -e "CHECKSUM TABLE ipdams_management_qa.$table, ipdams_management_qa_restore.$table"
        if($LASTEXITCODE -ne 0 -or $rows.Count -ne 2 -or ($rows[0] -split "`t")[1] -ne ($rows[1] -split "`t")[1]){throw "Restore mismatch $table"}
        $restore+=@{table=$table;status='PASS';checksum=($rows[0] -split "`t")[1]}
    }
    $restore|ConvertTo-Json -Depth 4|Set-Content (Join-Path $out 'full-synthetic-restore.json') -Encoding utf8
    'PASS complete fresh synthetic lifecycle, print/export, integrity and restore run'|Set-Content (Join-Path $out 'RUN_COMPLETE.txt') -Encoding utf8
}finally{
    $ErrorActionPreference='Continue'
    docker logs ipdams-management-qa-web 2>&1 | Out-File -Encoding utf8 (Join-Path $out 'php-server.txt')
    docker rm -f ipdams-management-qa-web
    docker rm -f ipdams-management-qa-db
    docker network rm ipdams-management-qa-isolated
}
