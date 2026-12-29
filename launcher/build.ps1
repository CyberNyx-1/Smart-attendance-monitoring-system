# Builds dist\SmartAttendance.exe: one file with PHP, the web app and the launcher.
#   powershell -ExecutionPolicy Bypass -File launcher\build.ps1
# Needs only Windows 10/11 and, for the first build, internet to download PHP.
param([string]$PhpZip)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

# To update PHP, take the version and SHA-256 from https://windows.php.net/download (x64 Non Thread Safe).
$phpName = 'php-8.5.14-nts-Win32-vs17-x64.zip'
$phpSha256 = '4cebe0d74f4945e2713062466d5d7cd32c50868ea38bc5606fe95360d582d8ae'

$root = Split-Path $PSScriptRoot
$dist = Join-Path $root 'dist'
$work = Join-Path $dist 'build'
if (Test-Path $work) { Remove-Item $work -Recurse -Force }
New-Item -ItemType Directory -Force "$work\payload\php\ext", "$work\payload\www\QR" | Out-Null

if (-not $PhpZip) {
    $PhpZip = Join-Path $dist $phpName
    if (-not (Test-Path $PhpZip)) {
        [Net.ServicePointManager]::SecurityProtocol = 'Tls12'
        Invoke-WebRequest "https://downloads.php.net/~windows/releases/$phpName" -OutFile $PhpZip -UseBasicParsing
    }
}
if ((Get-FileHash $PhpZip -Algorithm SHA256).Hash -ne $phpSha256) { throw "$PhpZip is damaged or not the expected version." }
Expand-Archive $PhpZip "$work\php"

# Only the parts of PHP the app uses, plus the Microsoft runtime it needs on a clean PC.
$php = "$work\payload\php"
foreach ($file in 'php.exe', 'php8.dll', 'libsqlite3.dll', 'license.txt') { Copy-Item "$work\php\$file" $php }
Copy-Item "$work\php\ext\php_pdo_sqlite.dll" "$php\ext"
foreach ($file in 'vcruntime140.dll', 'vcruntime140_1.dll') { Copy-Item "$env:SystemRoot\System32\$file" $php }
Copy-Item "$PSScriptRoot\php.ini" $php

$www = "$work\payload\www"
Copy-Item "$PSScriptRoot\router.php" $www
foreach ($item in 'api', 'assets', 'bin', 'src') { Copy-Item (Join-Path $root $item) "$www\QR" -Recurse }
foreach ($page in 'index', 'login', 'logout', 'setup', 'account', 'checkin') { Copy-Item (Join-Path $root "$page.php") "$www\QR" }

Add-Type -AssemblyName System.IO.Compression.FileSystem
[IO.Compression.ZipFile]::CreateFromDirectory("$work\payload", "$work\payload.zip")

$csc = "$env:SystemRoot\Microsoft.NET\Framework64\v4.0.30319\csc.exe"
& $csc /nologo /target:winexe /platform:x64 /optimize+ "/out:$dist\SmartAttendance.exe" `
    "/win32icon:$PSScriptRoot\app.ico" "/win32manifest:$PSScriptRoot\app.manifest" "/resource:$work\payload.zip,payload.zip" `
    /r:System.IO.Compression.dll /r:System.IO.Compression.FileSystem.dll /r:System.Windows.Forms.dll /r:System.Drawing.dll `
    "$PSScriptRoot\Launcher.cs"
if ($LASTEXITCODE -ne 0) { throw 'The compiler reported an error.' }
Remove-Item $work -Recurse -Force
Write-Output "Built $dist\SmartAttendance.exe"
