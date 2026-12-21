#Requires -Version 5.1
<#
.SYNOPSIS
  يجهّز ClinicFlow على ويندوز من غير Docker: PHP من Herd، MySQL 8.4، والداتا التجريبية.

.DESCRIPTION
  بيعمل بالترتيب: composer install، ينسخ .env.local.example إلى .env، يولّد APP_KEY،
  ينشئ قواعد البيانات، يعمل migrate + seed، وبعدها يفتح السايت.

  المطلوب قبله: Laravel Herd (فيه PHP 8.4 و Composer) و MySQL 8.4 شغال كخدمة.

.EXAMPLE
  .\setup-local.ps1 -DbPassword "الباسورد-بتاع-root"

.EXAMPLE
  .\setup-local.ps1 -DbUser clinicflow -DbPassword "secret" -NoServe
#>
[CmdletBinding()]
param(
    [string]$DbHost = '127.0.0.1',
    [int]$DbPort = 3306,
    [string]$DbUser = 'root',
    [string]$DbPassword = '',
    [string]$DbName = 'clinicflow',
    [string]$TestDbName = 'clinicflow_test',
    [int]$AppPort = 8000,
    [switch]$SkipSeed,
    [switch]$NoServe
)

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $MyInvocation.MyCommand.Definition
Push-Location $root

function Step([string]$text) { Write-Host "`n== $text" -ForegroundColor Cyan }
function Ok([string]$text) { Write-Host "   [ok] $text" -ForegroundColor Green }
function Warn([string]$text) { Write-Host "   [!] $text" -ForegroundColor Yellow }
function Die([string]$text) { Write-Host "   [x] $text" -ForegroundColor Red; Pop-Location; exit 1 }

function Set-EnvValue {
    param([string]$Path, [string]$Key, [string]$Value)

    $pattern = '^\s*' + [regex]::Escape($Key) + '='
    $lines = @(Get-Content -LiteralPath $Path -Encoding UTF8)
    $found = $false
    $out = foreach ($line in $lines) {
        if ($line -match $pattern) { $found = $true; "$Key=$Value" } else { $line }
    }
    if (-not $found) { $out = @($out) + "$Key=$Value" }

    # .env بيتقرأ كـUTF-8 من غير BOM: BOM في أول الملف بيخلي أول متغير مش مقروء.
    $text = (($out -join "`r`n") + "`r`n")
    [System.IO.File]::WriteAllText($Path, $text, (New-Object System.Text.UTF8Encoding($false)))
}

function Get-EnvValue {
    param([string]$Path, [string]$Key)

    $pattern = '^\s*' + [regex]::Escape($Key) + '=(.*)$'
    foreach ($line in Get-Content -LiteralPath $Path -Encoding UTF8) {
        if ($line -match $pattern) { return $Matches[1] }
    }
    return ''
}

Write-Host 'ClinicFlow — تجهيز التشغيل اللوكال' -ForegroundColor White

Step '1/7 فحص PHP و Composer'
if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    Die 'مش لاقي php. سطّب Laravel Herd من https://herd.laravel.com/download/latest/windows وبعدها افتح تيرمنال جديد.'
}
$phpVersion = (& php -v 2>&1 | Select-Object -First 1)
if ($phpVersion -notmatch 'PHP (\d+)\.(\d+)') { Die "مش قادر أقرأ نسخة PHP: $phpVersion" }
if ([int]$Matches[1] -lt 8 -or ([int]$Matches[1] -eq 8 -and [int]$Matches[2] -lt 4)) {
    Die "المطلوب PHP 8.4 أو أحدث. الموجود: $phpVersion. من Herd: herd php:install 8.4 ثم herd use 8.4"
}
Ok $phpVersion

if (-not (Get-Command composer -ErrorAction SilentlyContinue)) {
    Die 'مش لاقي composer. Herd بيجيب Composer معاه — افتح تيرمنال جديد بعد التسطيب.'
}
Ok (& composer --version 2>&1 | Select-Object -First 1)

$required = @('pdo_mysql', 'intl', 'mbstring', 'sodium', 'bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'tokenizer', 'xml', 'openssl')
$loaded = @(& php -m)
$missing = @($required | Where-Object { $loaded -notcontains $_ })
if ($missing.Count -gt 0) {
    Warn ("إضافات PHP ناقصة: " + ($missing -join ', '))
    Warn 'فعّلها من Herd → PHP → Extensions، وبعدها شغّل السكربت تاني.'
    Die 'مش هكمل وcomposer هيفشل على المتطلبات دي.'
}
Ok 'كل إضافات PHP المطلوبة موجودة'

Step '2/7 تنزيل مكتبات المشروع (composer install)'
& composer install --no-interaction --prefer-dist --no-progress
if ($LASTEXITCODE -ne 0) { Die "composer install فشل (كود $LASTEXITCODE). شوف الرسالة فوق." }
Ok 'vendor جاهز'

Step '3/7 ملف الإعدادات .env'
if (-not (Test-Path -LiteralPath '.env')) {
    if (-not (Test-Path -LiteralPath '.env.local.example')) { Die 'مش لاقي .env.local.example في جذر المشروع.' }
    Copy-Item -LiteralPath '.env.local.example' -Destination '.env'
    Ok '.env اتعمل من .env.local.example'
} else {
    Ok '.env موجود، هحدّث بيانات الداتابيز فيه بس'
}

Set-EnvValue -Path '.env' -Key 'DB_HOST' -Value $DbHost
Set-EnvValue -Path '.env' -Key 'DB_PORT' -Value ([string]$DbPort)
Set-EnvValue -Path '.env' -Key 'DB_DATABASE' -Value $DbName
Set-EnvValue -Path '.env' -Key 'DB_USERNAME' -Value $DbUser
Set-EnvValue -Path '.env' -Key 'DB_PASSWORD' -Value $DbPassword
Set-EnvValue -Path '.env' -Key 'DB_TEST_DATABASE' -Value $TestDbName
Ok "الداتابيز: $DbUser@${DbHost}:$DbPort/$DbName"

Step '4/7 مفتاح التطبيق (APP_KEY)'
if ([string]::IsNullOrWhiteSpace((Get-EnvValue -Path '.env' -Key 'APP_KEY'))) {
    & php artisan key:generate --ansi
    if ($LASTEXITCODE -ne 0) { Die 'توليد APP_KEY فشل.' }
    Ok 'APP_KEY اتولّد'
} else {
    Ok 'APP_KEY موجود'
}

Step '5/7 إنشاء قواعد البيانات'
& php scripts/local-create-databases.php $DbHost $DbPort $DbUser $DbPassword $DbName $TestDbName
if ($LASTEXITCODE -ne 0) {
    Die "مش قادر أوصل لـMySQL أو أنشئ الداتابيز. اتأكد إن خدمة MySQL84 شغالة، والباسورد صح. (كود $LASTEXITCODE)"
}
Ok "قواعد البيانات جاهزة: $DbName و $TestDbName"

Step '6/7 بناء الجداول وتحميل الداتا التجريبية'
& php artisan migrate --force
if ($LASTEXITCODE -ne 0) { Die 'migrate فشل. شوف الرسالة فوق (غالبًا صلاحيات الداتابيز).' }
Ok 'الجداول اتبنت'

if ($SkipSeed) {
    Warn 'اتخطيت السيد لأنك كتبت -SkipSeed'
} else {
    & php artisan db:seed --force
    if ($LASTEXITCODE -ne 0) { Die 'db:seed فشل. شوف الرسالة فوق.' }
    Ok 'مركز إتقان لطب الأسنان وحسابات الدخول اتحمّلوا'
}

# المركز الواحد: التطبيق بيفتح على العيادة اللي في CLINIC_PROVIDER_ID، والـid
# بيتولد وقت السيد، فبنقراه من الداتابيز ونكتبه في .env.
$providerId = (& php artisan tinker --execute "echo (string) DB::table('providers')->orderBy('created_at')->value('id');" 2>$null | Select-Object -Last 1)
if ([string]::IsNullOrWhiteSpace($providerId)) {
    Warn 'مش لاقي مركز في الداتابيز، فمساحة العمل هتعرض قايمة العيادات. شغّل db:seed تاني.'
} else {
    Set-EnvValue -Path '.env' -Key 'CLINIC_PROVIDER_ID' -Value $providerId.Trim()
    Ok "المركز: $($providerId.Trim())"
}

Step '7/7 تشغيل التطبيق'
$herd = Get-Command herd -ErrorAction SilentlyContinue
$url = "http://localhost:$AppPort"

if ($herd) {
    & herd link | Out-Host
    $siteName = (Split-Path -Path $root -Leaf).ToLower()
    if (-not $NoServe) {
        Write-Host "   Herd بيخدم المجلد على: http://$siteName.test" -ForegroundColor Green
    }
    $url = "http://$siteName.test"
} else {
    Warn 'مش لاقي herd. هستخدم php artisan serve.'
    if (-not $NoServe) {
        Start-Process -FilePath 'php' -ArgumentList 'artisan', 'serve', '--host', '127.0.0.1', '--port', $AppPort -WorkingDirectory $root
        Ok "السيرفر اتفتح في نافذة جديدة على $url"
    }
}

$seedPassword = Get-EnvValue -Path '.env' -Key 'CLINIC_SEED_PASSWORD'
if ([string]::IsNullOrWhiteSpace($seedPassword)) { $seedPassword = 'ClinicFlow!2026' }

Write-Host "`nتمام — كل حاجة جاهزة." -ForegroundColor Green
Write-Host "افتح: $url/login" -ForegroundColor White
Write-Host ''
Write-Host 'بيانات الدخول:' -ForegroundColor White
Write-Host "  مدير العيادة   manager@clinicflow.test    / $seedPassword"
Write-Host "  موظف الحجز     reception@clinicflow.test  / $seedPassword"
Write-Host "  د. سارة        doctor1@clinicflow.test    / $seedPassword"
Write-Host "  د. كريم        doctor2@clinicflow.test    / $seedPassword"
Write-Host '  المرضى         /patient/login — الأرقام 01000000201 و 01000000202 و 01000000203، والكود بيظهر على الشاشة.'
Write-Host ''
Write-Host 'أول دخول لحساب موظف أو دكتور بيطلب تغيير الباسورد — ده مقصود: باسورد السيد مش باسورد حد.' -ForegroundColor DarkGray
Write-Host ''
Write-Host 'لو حصلت مشكلة: شوف قسم حل المشاكل في README-LOCAL.md' -ForegroundColor DarkGray

Pop-Location
