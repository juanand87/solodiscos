# Regenerate launcher and splash assets from the existing SoloDiscos logo (Windows).
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
$mobileRoot = Split-Path $PSScriptRoot -Parent
$repoRoot = Split-Path $mobileRoot -Parent
$logo = [System.Drawing.Image]::FromFile((Join-Path $repoRoot 'app/public/images/solodiscos-logo.png'))
function Write-Logo([string]$path, [int]$width, [int]$height, [double]$ratio, [bool]$transparent = $false) {
    $bitmap = [System.Drawing.Bitmap]::new($width, $height)
    $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
    $graphics.Clear($(if ($transparent) { [System.Drawing.Color]::Transparent } else { [System.Drawing.ColorTranslator]::FromHtml('#fafbf8') }))
    $graphics.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
    $size = [int]([Math]::Min($width, $height) * $ratio)
    $graphics.DrawImage($logo, [int](($width-$size)/2), [int](($height-$size)/2), $size, $size)
    $bitmap.Save($path, [System.Drawing.Imaging.ImageFormat]::Png)
    $graphics.Dispose(); $bitmap.Dispose()
}
$res = Join-Path $mobileRoot 'android/app/src/main/res'
foreach ($entry in @{mdpi=48;hdpi=72;xhdpi=96;xxhdpi=144;xxxhdpi=192}.GetEnumerator()) {
    $folder = Join-Path $res ('mipmap-'+$entry.Key)
    Write-Logo (Join-Path $folder 'ic_launcher.png') $entry.Value $entry.Value 0.8
    Write-Logo (Join-Path $folder 'ic_launcher_round.png') $entry.Value $entry.Value 0.8
    $foreground = [int]($entry.Value * 2.25)
    Write-Logo (Join-Path $folder 'ic_launcher_foreground.png') $foreground $foreground 0.55 $true
}
foreach ($file in Get-ChildItem $res -Recurse -Filter splash.png) {
    $original = [System.Drawing.Image]::FromFile($file.FullName)
    $width=$original.Width; $height=$original.Height; $original.Dispose()
    Write-Logo $file.FullName $width $height 0.18
}
$assets = Join-Path $mobileRoot 'ios/App/App/Assets.xcassets'
Write-Logo (Join-Path $assets 'AppIcon.appiconset/AppIcon-512@2x.png') 1024 1024 0.78
foreach ($file in Get-ChildItem (Join-Path $assets 'Splash.imageset') -Filter *.png) { Write-Logo $file.FullName 2732 2732 0.16 }
$logo.Dispose()
