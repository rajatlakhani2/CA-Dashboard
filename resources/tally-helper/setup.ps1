# CA Dashboard Tally Helper - setup. Sent to the user inside a .bat by TallyHelperController, with the
# __PLACEHOLDERS__ filled in. Installs for the current Windows user only; no administrator rights needed.
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$Site = '__SITE__'
$PkgUrl = '__PKG_URL__'
$PkgSha = '__PKG_SHA__'
$PyUrl = 'https://www.nuget.org/api/v2/package/python/3.11.9'
$PySha = '9283876D58C017E0E846F95B490DA3BCA0FC0A6EE1134B2870677CFB7EEC3C67'
$Dir = Join-Path $env:LOCALAPPDATA 'CADashboardTallyHelper'
$App = Join-Path $Dir 'app'; $Data = Join-Path $Dir 'data'; $PyDir = Join-Path $Dir 'python'
$Py = Join-Path $PyDir 'tools\python.exe'; $PyW = Join-Path $PyDir 'tools\pythonw.exe'
$Startup = Join-Path ([Environment]::GetFolderPath('Startup')) 'CA Dashboard Tally Helper.lnk'
$Menu = Join-Path ([Environment]::GetFolderPath('Programs')) 'CA Dashboard Tally Helper.lnk'

function Say($t) { Write-Host "  $t" }
function Get-Checked($url, $sha, $file) {
    Invoke-WebRequest $url -OutFile $file -UseBasicParsing
    if ((Get-FileHash -LiteralPath $file -Algorithm SHA256).Hash -ne $sha) { throw "The download was incomplete or changed: $file" }
}
function Stop-Helper {
    Get-CimInstance Win32_Process -Filter "Name='python.exe' OR Name='pythonw.exe'" |
        Where-Object { $_.ExecutablePath -and $_.ExecutablePath.StartsWith($Dir + '\', [StringComparison]::OrdinalIgnoreCase) } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
    Start-Sleep -Milliseconds 800
}

try {
    Write-Host ''
    Write-Host '  CA Dashboard Tally Helper - setup' -ForegroundColor Green
    Say "For: $Site"
    Say 'Installs the Financials tool on this laptop (your Windows user only, about 500 MB)'
    Say 'and starts it by itself whenever you sign in to Windows.'
    Write-Host ''
    if (-not [Environment]::Is64BitOperatingSystem) { throw 'A 64-bit Windows is needed.' }
    New-Item -ItemType Directory -Force -Path $Dir, $Data | Out-Null

    Say '1/4  Getting the tool...'
    $zip = Join-Path $Dir 'tool.zip'
    try { Get-Checked $PkgUrl $PkgSha $zip }
    catch { throw "Could not get the tool from $Site. Download the setup file from the website again and run the new one. ($($_.Exception.Message))" }
    Stop-Helper

    if (-not (Test-Path -LiteralPath $Py)) {
        Say '2/4  Getting Python (17 MB)...'
        $pz = Join-Path $Dir 'python.zip'
        Get-Checked $PyUrl $PySha $pz
        if (Test-Path -LiteralPath $PyDir) { Remove-Item -LiteralPath $PyDir -Recurse -Force }
        Expand-Archive -LiteralPath $pz -DestinationPath $PyDir
        Remove-Item -LiteralPath $pz
    } else { Say '2/4  Python is already here.' }

    if (Test-Path -LiteralPath $App) { Remove-Item -LiteralPath $App -Recurse -Force }
    Expand-Archive -LiteralPath $zip -DestinationPath $App
    Remove-Item -LiteralPath $zip

    $req = Join-Path $App 'requirements.txt'
    $mark = Join-Path $PyDir 'installed.txt'
    $want = (Get-FileHash -LiteralPath $req).Hash
    if (-not (Test-Path -LiteralPath $mark) -or (Get-Content -LiteralPath $mark -Raw).Trim() -ne $want) {
        Say '3/4  Installing the parts it needs (5-10 minutes the first time; keep this window open)...'
        & $Py -m pip install --disable-pip-version-check --no-warn-script-location --only-binary=:all: -r $req
        if ($LASTEXITCODE -ne 0) { throw 'Installing the parts failed. Check the internet connection and run the setup again.' }
        Set-Content -LiteralPath $mark -Value $want -Encoding ascii
    } else { Say '3/4  The parts it needs are already here.' }

    Say '4/4  Starting the helper...'
    $sites = @($Site)
    [IO.File]::WriteAllText((Join-Path $Data 'helper.json'), (ConvertTo-Json @{ sites = $sites }))
    $main = Join-Path $App 'helper.py'
    $sh = New-Object -ComObject WScript.Shell
    foreach ($l in $Startup, $Menu) {
        $s = $sh.CreateShortcut($l)
        $s.TargetPath = $PyW; $s.Arguments = '"' + $main + '"'; $s.WorkingDirectory = $App
        $s.Description = 'Connects CA Dashboard to the Tally open on this laptop'
        $s.Save()
    }
    $un = "@echo off`r`necho Removing the CA Dashboard Tally Helper (your saved mappings in the data folder are kept)...`r`n" +
          "powershell -NoProfile -Command `"Get-CimInstance Win32_Process | Where-Object { `$_.ExecutablePath -like (`$env:LOCALAPPDATA + '\CADashboardTallyHelper\*') } | ForEach-Object { Stop-Process -Id `$_.ProcessId -Force }; Start-Sleep 1; " +
          "Remove-Item -Recurse -Force (`$env:LOCALAPPDATA + '\CADashboardTallyHelper\app'), (`$env:LOCALAPPDATA + '\CADashboardTallyHelper\python'); " +
          "Remove-Item ([Environment]::GetFolderPath('Startup') + '\CA Dashboard Tally Helper.lnk'), ([Environment]::GetFolderPath('Programs') + '\CA Dashboard Tally Helper.lnk')`"`r`necho Done.`r`npause`r`n"
    [IO.File]::WriteAllText((Join-Path $Dir 'Uninstall.bat'), $un, [Text.Encoding]::ASCII)
    Start-Process -FilePath $PyW -ArgumentList ('"' + $main + '"') -WorkingDirectory $App

    $ok = $false
    foreach ($i in 1..60) {
        Start-Sleep -Seconds 1
        try {
            $r = Invoke-RestMethod 'http://127.0.0.1:9002/ping' -Headers @{ Origin = $Site } -TimeoutSec 5
            if ($r.tool) { $ok = $true; break }
        } catch { }
    }
    if (-not $ok) { throw "The helper did not start. See $Data\helper.log" }
    Write-Host ''
    Write-Host '  Done. The Tally Helper is running.' -ForegroundColor Green
    Say 'Open Tally with the company, then go back to CA Dashboard > Tools > Financials from TB.'
    Say 'If the browser asks to let the site reach devices / apps on this computer, click Allow.'
} catch {
    Write-Host ''
    Write-Host "  Setup did not finish: $($_.Exception.Message)" -ForegroundColor Red
}
Write-Host ''
if (-not $env:CA_HELPER_NOPAUSE) { Read-Host '  Press Enter to close' | Out-Null }
