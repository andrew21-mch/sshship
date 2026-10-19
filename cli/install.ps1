# Install the ship CLI on Windows.
#   irm https://sshship.cloud/install.ps1 | iex
$ErrorActionPreference = "Stop"

$Repo = "andrew21-mch/sshship.dev"
$Prefix = "ship-v"

$Arch = if ($env:SHIP_ARCH) { $env:SHIP_ARCH } elseif ($env:PROCESSOR_ARCHITECTURE -eq "ARM64") { "arm64" } else { "amd64" }
if ($Arch -ne "amd64" -and $Arch -ne "arm64") {
    throw "ship: unsupported architecture: $Arch"
}

if ($env:SHIP_VERSION) {
    $Version = $env:SHIP_VERSION
    $Tag = "$Prefix$Version"
} else {
    $headers = @{
        "Accept"     = "application/vnd.github+json"
        "User-Agent" = "ship-install"
    }
    $releases = Invoke-RestMethod -Headers $headers -Uri "https://api.github.com/repos/$Repo/releases?per_page=30"
    $match = $releases | Where-Object { $_.tag_name -like "$Prefix*" } | Select-Object -First 1
    if (-not $match) {
        throw "ship: no release tagged $Prefix* on $Repo yet"
    }
    $Tag = $match.tag_name
    $Version = $Tag.Substring($Prefix.Length)
}

$Archive = "ship_${Version}_windows_${Arch}.zip"
$Url = "https://github.com/$Repo/releases/download/$Tag/$Archive"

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
    $sums = Invoke-WebRequest -Uri "https://github.com/$Repo/releases/download/$Tag/checksums.txt"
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
    Expand-Archive -Path (Join-Path $Tmp $Archive) -DestinationPath $Tmp -Force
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
