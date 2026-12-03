$ErrorActionPreference = 'Stop'
$sourceRoot = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$outputRoot = Join-Path $PSScriptRoot 'results'
New-Item -ItemType Directory -Force -Path $outputRoot | Out-Null
$networkName = 'ipdams-management-qa-isolated'
$databaseName = 'ipdams-management-qa-db'
# Fresh named container only; never reuse existing data or mounts.
docker container inspect $databaseName *> $null
if ($LASTEXITCODE -eq 0) { throw 'QA container already exists; inspect it before continuing.' }
docker network create --internal $networkName
if ($LASTEXITCODE -ne 0) { throw 'Cannot create isolated QA network.' }
try {
    docker run --detach --pull never --name $databaseName --network $networkName --tmpfs /var/lib/mysql -e MARIADB_ROOT_PASSWORD=SyntheticOnly-Disposable469 -e MARIADB_DATABASE=ipdams_management_qa mariadb:11.4
    if ($LASTEXITCODE -ne 0) { throw 'Cannot start synthetic MariaDB.' }
    $ready = $false
    for ($attempt=0; $attempt -lt 30; $attempt++) {
        docker exec $databaseName healthcheck.sh --connect --innodb_initialized *> $null
        if ($LASTEXITCODE -eq 0) { $ready = $true; break }
        Start-Sleep -Seconds 1
    }
    if (!$ready) { throw 'Synthetic MariaDB did not become ready.' }
    docker run --rm --pull never --network $networkName --entrypoint php --mount "type=bind,source=$sourceRoot,target=/work,readonly" --workdir /work -e APP_ENV=test -e DB_HOST=$databaseName -e DB_NAME=ipdams_management_qa -e DB_USER=root -e DB_PASSWORD=SyntheticOnly-Disposable469 ipdams_stage_c2d77a9035-web:latest qa/playwright/identity-database.php | Tee-Object -FilePath (Join-Path $outputRoot 'identity-database.json')
    $testExit = $LASTEXITCODE
    if ($testExit -ne 0) { throw "Identity database suite failed: $testExit" }
    docker exec -e MYSQL_PWD=SyntheticOnly-Disposable469 $databaseName sh -c 'mariadb-dump -uroot --single-transaction ipdams_management_qa > /tmp/synthetic-identity.sql && mariadb -uroot -e "CREATE DATABASE ipdams_management_qa_restore" && mariadb -uroot ipdams_management_qa_restore < /tmp/synthetic-identity.sql'
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic backup/restore failed.' }
    $checksums = docker exec -e MYSQL_PWD=SyntheticOnly-Disposable469 $databaseName mariadb -uroot --batch --skip-column-names -e 'CHECKSUM TABLE ipdams_management_qa.users, ipdams_management_qa_restore.users, ipdams_management_qa.account_employee_links, ipdams_management_qa_restore.account_employee_links, ipdams_management_qa.configuration_versions, ipdams_management_qa_restore.configuration_versions, ipdams_management_qa.audit_events, ipdams_management_qa_restore.audit_events;'
    if ($LASTEXITCODE -ne 0) { throw 'Cannot verify restored synthetic tables.' }
    for ($i=0; $i -lt $checksums.Count; $i+=2) {
        if (($checksums[$i] -split "`t")[1] -ne ($checksums[$i+1] -split "`t")[1]) { throw 'Restored table checksum mismatch.' }
    }
    @('PASS synthetic MariaDB backup/restore; matching users, identity links, designation versions and audit checksums.', $checksums) | Out-File -Encoding utf8 (Join-Path $outputRoot 'backup-restore.txt')
} finally {
    docker rm -f $databaseName
    docker network rm $networkName
}
