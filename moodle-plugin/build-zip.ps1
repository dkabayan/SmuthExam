$ErrorActionPreference = "Stop"

$root = Split-Path -Parent $PSScriptRoot
$dist = Join-Path $root "dist"
New-Item -ItemType Directory -Force -Path $dist | Out-Null

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

function Build-MoodleZip([string]$srcRel, [string]$rootFolder, [string]$zipName) {
    $src = (Resolve-Path (Join-Path $PSScriptRoot $srcRel)).Path
    if (-not (Test-Path (Join-Path $src "version.php"))) {
        throw "Plugin tidak ditemukan: $src"
    }
    $zip = Join-Path $dist $zipName
    if (Test-Path $zip) { Remove-Item $zip -Force }

    $archive = [System.IO.Compression.ZipFile]::Open($zip, [System.IO.Compression.ZipArchiveMode]::Create)
    try {
        $files = Get-ChildItem -Path $src -Recurse -File
        foreach ($file in $files) {
            $rel = $file.FullName.Substring($src.Length).TrimStart('\', '/') -replace '\\', '/'
            $entryName = "$rootFolder/$rel"
            [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
                $archive,
                $file.FullName,
                $entryName,
                [System.IO.Compression.CompressionLevel]::Optimal
            ) | Out-Null
        }
    } finally {
        $archive.Dispose()
    }
    Write-Output "OK: $zip ($((Get-Item $zip).Length) bytes)"
}

Build-MoodleZip "mod\quiz\accessrule\smuthexam" "smuthexam" "quizaccess_smuthexam.zip"
Build-MoodleZip "local\smuthexam" "smuthexam" "local_smuthexam.zip"
