# Install the ship CLI on Windows.
#   irm https://sshship.cloud/install.ps1 | iex
$ErrorActionPreference = "Stop"

$Base = if ($env:SHIP_BASE_URL) { $env:SHIP_BASE_URL.TrimEnd("/") } else { "https://sshship.cloud" }

$Arch = if ($env:SHIP_ARCH) { $env:SHIP_ARCH } elseif ($env:PROCESSOR_ARCHITECTURE -eq "ARM64") { "arm64" } else { "amd64" }
if ($Arch -ne "amd64" -and $Arch -ne "arm64") {
    throw "ship: unsupported architecture: $Arch"
}

if ($env:SHIP_VERSION) {
    $Version = $env:SHIP_VERSION
} else {
    $Version = (Invoke-RestMethod -Uri "$Base/cli/latest.txt").Trim()
}
if (-not $Version) {
    throw "ship: empty version from $Base/cli/latest.txt"
}

$Archive = "ship_${Version}_windows_${Arch}.tar.gz"
$Url = "$Base/cli/$Archive"

if ($env:SHIP_DRY_RUN -eq "1") {
    Write-Output $Url
    return
}

$Dest = if ($env:SHIP_INSTALL_DIR) { $env:SHIP_INSTALL_DIR } else { Join-Path $env:USERPROFILE ".local\bin" }
New-Item -ItemType Directory -Force -Path $Dest | Out-Null

$Tmp = Join-Path ([System.IO.Path]::GetTempPath()) ("ship-install-" + [guid]::NewGuid().ToString("n"))
New-Item -ItemType Directory -Force -Path $Tmp | Out-Null
try {
    Write-Output "Downloading $Archive"
    Invoke-WebRequest -Uri $Url -OutFile (Join-Path $Tmp $Archive)
    $sums = Invoke-WebRequest -Uri "$Base/cli/checksums.txt"
    $want = $null
    foreach ($line in ($sums.Content -split "`n")) {
        $parts = $line.Trim() -split "\s+"
        if ($parts.Length -ge 2 -and $parts[1] -eq $Archive) {
            $want = $parts[0]
            break
        }
    }
    if (-not $want) {
        throw "ship: checksums.txt has no entry for $Archive"
    }
    $got = (Get-FileHash -Algorithm SHA256 (Join-Path $Tmp $Archive)).Hash.ToLower()
    if ($got -ne $want.ToLower()) {
        throw "ship: checksum mismatch for $Archive"
    }
    tar -xzf (Join-Path $Tmp $Archive) -C $Tmp
    Copy-Item -Force (Join-Path $Tmp "ship.exe") (Join-Path $Dest "ship.exe")
} finally {
    Remove-Item -Recurse -Force $Tmp
}

Write-Output "Installed ship $Version to $Dest\ship.exe"
$userPath = [Environment]::GetEnvironmentVariable("Path", "User")
if ($userPath -notlike "*${Dest}*") {
    [Environment]::SetEnvironmentVariable("Path", "$Dest;$userPath", "User")
    Write-Output "Added $Dest to your user PATH. Open a new terminal, then run: ship login"
} else {
    Write-Output "Then run: ship login"
}
