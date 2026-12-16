$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$tempRoot = Join-Path $env:TEMP ("vinotinto-flutter-platforms-" + [guid]::NewGuid().ToString('N'))
$seedRoot = Join-Path $tempRoot 'seed'

try {
    & flutter create --platforms=android,web --org=com.vinotinto --project-name=vinotinto_flutter $seedRoot
    if ($LASTEXITCODE -ne 0) {
        throw 'flutter create no pudo generar las plataformas Android y Web.'
    }

    $androidRoot = Join-Path $projectRoot 'android'
    $webRoot = Join-Path $projectRoot 'web'
    New-Item -ItemType Directory -Force -Path $androidRoot, $webRoot | Out-Null
    Copy-Item -Path (Join-Path $seedRoot 'android\*') -Destination $androidRoot -Recurse -Force
    Copy-Item -Path (Join-Path $seedRoot 'web\*') -Destination $webRoot -Recurse -Force
    Copy-Item -LiteralPath (Join-Path $seedRoot '.metadata') -Destination (Join-Path $projectRoot '.metadata') -Force

    $debugManifest = Join-Path $androidRoot 'app\src\debug\AndroidManifest.xml'
    New-Item -ItemType Directory -Force -Path (Split-Path -Parent $debugManifest) | Out-Null
    Copy-Item -LiteralPath (Join-Path $projectRoot 'templates\android-debug-manifest.xml') -Destination $debugManifest -Force
} finally {
    if (Test-Path -LiteralPath $tempRoot) {
        Remove-Item -LiteralPath $tempRoot -Recurse -Force
    }
}
