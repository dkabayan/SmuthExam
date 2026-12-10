$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$dist = Join-Path $root "dist"

$targets = @(
    @{ Path = (Join-Path $dist "windows\smuthexam.exe"); Name = "smuthexam.exe" },
    @{ Path = (Join-Path $dist "windows\SmuthConfigTool.exe"); Name = "SmuthConfigTool.exe" },
    @{ Path = (Join-Path $dist "android\smuthexam.apk"); Name = "smuthexam.apk" },
    @{ Path = (Join-Path $dist "quizaccess_smuthexam.zip"); Name = "quizaccess_smuthexam.zip" }
)

$lines = @()
foreach ($t in $targets) {
    if (Test-Path $t.Path) {
        $h = (Get-FileHash -Path $t.Path -Algorithm SHA256).Hash.ToLowerInvariant()
        $lines += "$h  $($t.Name)"
    }
}

$outFile = Join-Path $dist "SHA256SUMS.txt"
[System.IO.File]::WriteAllText($outFile, ($lines -join "`n") + "`n", [System.Text.UTF8Encoding]::new($false))
Write-Output "Generated ${outFile}:"
$lines | ForEach-Object { Write-Output $_ }
