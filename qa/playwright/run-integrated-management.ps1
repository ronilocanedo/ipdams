$ErrorActionPreference = 'Stop'
$sourceRoot = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$outputRoot = Join-Path $PSScriptRoot 'results'
New-Item -ItemType Directory -Force -Path $outputRoot | Out-Null
$networkName = 'ipdams-management-qa-isolated'
$databaseName = 'ipdams-management-qa-db'
# Fresh named container only; never reuse existing data or mounts.
$existing = docker container ls --all --format "{{.Names}}"
if ($existing -contains $databaseName -or $existing -contains 'ipdams-management-qa-web') { throw 'QA container already exists; inspect it before continuing.' }
docker network create --internal $networkName
if ($LASTEXITCODE -ne 0) { throw 'Cannot create isolated QA network.' }
try {
    docker run --detach --pull never --name $databaseName --network $networkName --tmpfs /var/lib/mysql --health-cmd "healthcheck.sh --connect --innodb_initialized" --health-interval 1s --health-retries 30 -e MARIADB_ROOT_PASSWORD=SyntheticOnly-Disposable469 -e MARIADB_DATABASE=ipdams_management_qa mariadb:11.4
    if ($LASTEXITCODE -ne 0) { throw 'Cannot start synthetic MariaDB.' }
    $ready = $false
    for ($attempt=0; $attempt -lt 30; $attempt++) {
        $readyState = docker inspect --format "{{.State.Health.Status}}" $databaseName
        if ($readyState -eq "healthy") { $ready = $true; break }
        Start-Sleep -Seconds 1
    }
    if (!$ready) { throw 'Synthetic MariaDB did not become ready.' }
    docker run --rm --pull never --network $networkName --entrypoint php --mount "type=bind,source=$sourceRoot,target=/work,readonly" --workdir /work -e APP_ENV=test -e DB_HOST=$databaseName -e DB_NAME=ipdams_management_qa -e DB_USER=root -e DB_PASSWORD=SyntheticOnly-Disposable469 ipdams_stage_c2d77a9035-web:latest qa/playwright/identity-database.php | Tee-Object -FilePath (Join-Path $outputRoot 'identity-database.json')
    $testExit = $LASTEXITCODE
    if ($testExit -ne 0) { throw "Identity database suite failed: $testExit" }
    docker run --rm --pull never --network $networkName --entrypoint php --mount "type=bind,source=$sourceRoot,target=/work,readonly" --workdir /work -e APP_ENV=test -e DB_HOST=$databaseName -e DB_NAME=ipdams_management_qa -e DB_USER=root -e DB_PASSWORD=SyntheticOnly-Disposable469 ipdams_stage_c2d77a9035-web:latest qa/playwright/management-web-fixture.php | Tee-Object -FilePath (Join-Path $outputRoot 'management-web-fixture.txt')
    if ($LASTEXITCODE -ne 0) { throw 'Web fixture failed' }
    docker run --detach --pull never --name ipdams-management-qa-web --network $networkName --entrypoint php --mount "type=bind,source=$sourceRoot,target=/work,readonly" --workdir /work -e APP_ENV=test -e DB_HOST=$databaseName -e DB_NAME=ipdams_management_qa -e DB_USER=root -e DB_PASSWORD=SyntheticOnly-Disposable469 ipdams_stage_c2d77a9035-web:latest -S 0.0.0.0:80 -t /work
    if ($LASTEXITCODE -ne 0) { throw 'QA web failed' }
    docker run --rm --pull never --network $networkName --entrypoint node --mount "type=bind,source=$sourceRoot,target=/work" --workdir /work nonius-release-verification-browser:latest qa/playwright/management-live.cjs
    $browserExit = $LASTEXITCODE
    $ErrorActionPreference = 'Continue'
    docker logs ipdams-management-qa-web 2>&1 | Out-File -Encoding utf8 (Join-Path $outputRoot 'management-live-server.txt')
    if ($browserExit -ne 0) { throw 'Live browser test failed; evidence retained' }
    docker cp (Join-Path $PSScriptRoot 'backup-synthetic.sh') "${databaseName}:/tmp/backup-synthetic.sh"
    docker exec -e MYSQL_PWD=SyntheticOnly-Disposable469 $databaseName sh /tmp/backup-synthetic.sh
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic backup/restore failed.' }
    $checksums = docker exec -e MYSQL_PWD=SyntheticOnly-Disposable469 $databaseName mariadb -uroot --batch --skip-column-names -e 'CHECKSUM TABLE ipdams_management_qa.users, ipdams_management_qa_restore.users, ipdams_management_qa.account_employee_links, ipdams_management_qa_restore.account_employee_links, ipdams_management_qa.configuration_versions, ipdams_management_qa_restore.configuration_versions, ipdams_management_qa.audit_events, ipdams_management_qa_restore.audit_events, ipdams_management_qa.document_versions, ipdams_management_qa_restore.document_versions;'
    if ($LASTEXITCODE -ne 0) { throw 'Cannot verify restored synthetic tables.' }
    for ($i=0; $i -lt $checksums.Count; $i+=2) {
        if (($checksums[$i] -split "`t")[1] -ne ($checksums[$i+1] -split "`t")[1]) { throw 'Restored table checksum mismatch.' }
    }
    @('PASS synthetic MariaDB backup/restore; matching users, identity links, designation versions, audit and issued-document checksums.', $checksums) | Out-File -Encoding utf8 (Join-Path $outputRoot 'backup-restore.txt')
    docker run --rm --pull never --network $networkName --entrypoint php --mount "type=bind,source=$sourceRoot,target=/work,readonly" --workdir /work -e APP_ENV=test -e DB_HOST=$databaseName -e DB_NAME=ipdams_management_qa -e DB_USER=root -e DB_PASSWORD=SyntheticOnly-Disposable469 ipdams_stage_c2d77a9035-web:latest private/tests/integration.php > (Join-Path $outputRoot 'legacy-financial-integration.txt') 2>&1
    "Legacy integration exit code: $LASTEXITCODE. This is recorded separately; it is not covered by the management suite PASS." | Out-File -Encoding utf8 (Join-Path $outputRoot 'legacy-financial-integration-status.txt')
} finally {
    $ErrorActionPreference = 'Continue'
    docker rm -f ipdams-management-qa-web
    docker rm -f $databaseName
    docker network rm $networkName
}






