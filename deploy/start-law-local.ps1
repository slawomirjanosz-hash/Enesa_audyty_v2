param([switch]$InitializeOnly)
$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)
$phpLaw = 'C:\xampp\php\php.exe'
if (!(Test-Path -LiteralPath $phpLaw)) { $phpLaw = (Get-Command php).Source }
$env:APP_ENV = 'local'
$env:APP_URL = 'http://127.0.0.1:8010'
$env:APP_DEBUG = 'false'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path (Get-Location) 'storage\app\law-local.sqlite'
$env:DB_URL = ''
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'enesa_law_local'
$env:CACHE_STORE = 'array'
$env:APP_CANONICAL_URL = ''
$env:PUBLIC_SURVEY_URL = ''
$env:QUEUE_CONNECTION = 'sync'
$env:MAIL_MAILER = 'array'
$env:ENESA_WORKSPACE_PROFILE = 'law'
$env:ORDERS_REAL_MAIL = 'false'
$env:SUPERADMIN_SMS_ENABLED = 'false'
$env:SUPERADMIN_TOTP_ENABLED = 'false'
$env:TURNSTILE_ENABLED = 'false'
$env:APP_CONFIG_CACHE = Join-Path (Get-Location) 'bootstrap\cache\law-local-config.php'
$env:APP_ROUTES_CACHE = Join-Path (Get-Location) 'bootstrap\cache\law-local-routes.php'
$lawExistingKey = ''
if (Test-Path -LiteralPath '.env.law-local') { $lawExistingKey = [IO.File]::ReadAllText((Join-Path (Get-Location) '.env.law-local')) }
if ($lawExistingKey -notmatch '^APP_KEY=base64:[A-Za-z0-9+/]{43}=$') {
    $lawKeyBytes = New-Object byte[] 32
    $lawRandom = [Security.Cryptography.RandomNumberGenerator]::Create()
    $lawRandom.GetBytes($lawKeyBytes)
    $lawRandom.Dispose()
    $lawKey = 'base64:' + [Convert]::ToBase64String($lawKeyBytes)
    [IO.File]::WriteAllText((Join-Path (Get-Location) '.env.law-local'), "APP_KEY=$lawKey", (New-Object Text.UTF8Encoding($false)))
}
$env:APP_KEY = ((Get-Content -LiteralPath '.env.law-local' | Where-Object { $_ -like 'APP_KEY=*' } | Select-Object -First 1) -replace '^APP_KEY=', '')
if (!(Test-Path -LiteralPath $env:DB_DATABASE)) { New-Item -ItemType File -Path $env:DB_DATABASE | Out-Null }
& $phpLaw artisan migrate --force --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'Migracje kancelarii nie powiodły się.' }
& $phpLaw artisan orders:local-init --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'Inicjalizacja kancelarii nie powiodła się.' }
if ($InitializeOnly) { return }
Write-Host 'Aplikacja: http://127.0.0.1:8010/login'
& $phpLaw artisan serve --host=127.0.0.1 --port=8010 --no-reload
