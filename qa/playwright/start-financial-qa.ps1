$ErrorActionPreference = 'Stop'
$sourceRoot = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$outputRoot = Join-Path $PSScriptRoot 'results-finance'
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
    docker run --rm --pull never --network $networkName --entrypoint php --mount "type=bind,source=$sourceRoot,target=/work,readonly" --workdir /work -e APP_ENV=test -e DB_HOST=$databaseName -e DB_NAME=ipdams_management_qa -e DB_USER=root -e DB_PASSWORD=SyntheticOnly-Disposable469 nonius-release-verification-web:latest qa/playwright/identity-database.php | Tee-Object -FilePath (Join-Path $outputRoot 'identity-database.json')
    $testExit = $LASTEXITCODE
    if ($testExit -ne 0) { throw "Identity database suite failed: $testExit" }
    docker run --rm --pull never --network $networkName --entrypoint php --mount "type=bind,source=$sourceRoot,target=/work,readonly" --workdir /work -e APP_ENV=test -e DB_HOST=$databaseName -e DB_NAME=ipdams_management_qa -e DB_USER=root -e DB_PASSWORD=SyntheticOnly-Disposable469 nonius-release-verification-web:latest qa/playwright/management-web-fixture.php | Tee-Object -FilePath (Join-Path $outputRoot 'management-web-fixture.txt')
    if ($LASTEXITCODE -ne 0) { throw 'Web fixture failed' }
    docker run --detach --pull never --name ipdams-management-qa-web --network $networkName --entrypoint php --mount "type=bind,source=$sourceRoot,target=/work,readonly" --workdir /work -e APP_ENV=test -e DB_HOST=$databaseName -e DB_NAME=ipdams_management_qa -e DB_USER=root -e DB_PASSWORD=SyntheticOnly-Disposable469 nonius-release-verification-web:latest -S 0.0.0.0:80 -t /work
    if ($LASTEXITCODE -ne 0) { throw 'QA web failed' }

} catch { throw }

