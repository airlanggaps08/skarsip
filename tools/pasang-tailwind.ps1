$ErrorActionPreference = 'Stop'
$versi = 'v4.3.5'
$arsitektur = [System.Runtime.InteropServices.RuntimeInformation]::OSArchitecture.ToString().ToLowerInvariant()
if ($arsitektur -notin 'x64', 'arm64') {
    throw 'Tailwind CLI memerlukan Windows x64 atau ARM64.'
}
$tujuan = Join-Path $PSScriptRoot 'tailwindcss.exe'
$sumber = "https://github.com/tailwindlabs/tailwindcss/releases/download/$versi/tailwindcss-windows-$arsitektur.exe"
Invoke-WebRequest -UseBasicParsing -Uri $sumber -OutFile $tujuan
Get-Item -LiteralPath $tujuan
