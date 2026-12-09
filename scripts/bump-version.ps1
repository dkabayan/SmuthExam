param(
    [ValidateSet("patch", "minor", "major", "single", "both")]
    [string]$Bump = "patch",
    [string]$Version = ""
)

# Konvensi versi SmuthExam:
# - Perubahan pada Windows & Android sekaligus: -Bump both (atau minor) -> X.(Y+1).0 (mis. 1.0.7 -> 1.1.0)
# - Perubahan pada satu aplikasi saja:       -Bump single (atau patch) -> X.Y.(Z+1) (mis. 1.1.0 -> 1.1.1)

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$tauriConfPath = Join-Path $root "client\src-tauri\tauri.conf.json"
$cargoTomlPath = Join-Path $root "client\src-tauri\Cargo.toml"
$packageJsonPath = Join-Path $root "client\package.json"
$configJsonPath = Join-Path $root "client\config.json"

$tauriConf = Get-Content $tauriConfPath -Raw | ConvertFrom-Json
$current = [string]$tauriConf.version

if ([string]::IsNullOrWhiteSpace($Version)) {
    $parts = $current.Split(".")
    if ($parts.Count -ne 3) {
        throw "Format versi saat ini tidak valid: $current"
    }
    $maj = [int]$parts[0]
    $min = [int]$parts[1]
    $pat = [int]$parts[2]
    switch ($Bump) {
        "major"  { $maj++; $min = 0; $pat = 0 }
        "minor"  { $min++; $pat = 0 }
        "both"   { $min++; $pat = 0 }
        "patch"  { $pat++ }
        "single" { $pat++ }
    }
    $Version = "$maj.$min.$pat"
}

if ($Version -notmatch '^\d+\.\d+\.\d+$') {
    throw "Format versi baru harus X.Y.Z (contoh: 1.0.1)"
}

$utf8NoBom = [System.Text.UTF8Encoding]::new($false)

# 1. tauri.conf.json
$tauriRaw = Get-Content $tauriConfPath -Raw
$tauriRaw = [regex]::Replace($tauriRaw, '("version"\s*:\s*")[^"]+(")', "`${1}$Version`${2}", 1)
[System.IO.File]::WriteAllText($tauriConfPath, $tauriRaw, $utf8NoBom)

# 2. Cargo.toml
$cargoRaw = Get-Content $cargoTomlPath -Raw
$cargoRaw = [regex]::Replace($cargoRaw, '(?m)^(\s*version\s*=\s*")[^"]+(")', "`${1}$Version`${2}", 1)
[System.IO.File]::WriteAllText($cargoTomlPath, $cargoRaw, $utf8NoBom)

# 3. package.json
$pkgRaw = Get-Content $packageJsonPath -Raw
$pkgRaw = [regex]::Replace($pkgRaw, '("version"\s*:\s*")[^"]+(")', "`${1}$Version`${2}", 1)
[System.IO.File]::WriteAllText($packageJsonPath, $pkgRaw, $utf8NoBom)

# 4. config.json
$cfgRaw = Get-Content $configJsonPath -Raw
$cfgRaw = [regex]::Replace($cfgRaw, '("app_version"\s*:\s*")[^"]+(")', "`${1}$Version`${2}", 1)
[System.IO.File]::WriteAllText($configJsonPath, $cfgRaw, $utf8NoBom)

$vParts = $Version.Split(".")
$androidCode = ([int]$vParts[0] * 1000000) + ([int]$vParts[1] * 1000) + [int]$vParts[2]
Write-Output "SmuthExam version bumped: $current -> $Version (Android versionCode: $androidCode)"
