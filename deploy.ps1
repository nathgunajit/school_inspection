# 15-12-2026 (round 40, faster loading): run on the LIVE server after copying / pulling a new version.
#   powershell -ExecutionPolicy Bypass -File deploy.ps1
# It installs the PHP packages without the dev tools, builds the CSS / JS, migrates, and caches the config, routes,
# events and Blade views (saves ~100-200 ms per request), then restarts the queue worker.
# NEVER run `php artisan test` on a server after this (cached config ignores phpunit.xml): see CLAUDE.md.
# On a development PC undo it with: php artisan optimize:clear
$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

function Step($text, [scriptblock]$cmd) {
    Write-Host "==> $text" -ForegroundColor Cyan
    & $cmd
    if ($LASTEXITCODE -ne 0) { throw "Failed: $text" }
}

# 16-12-2026 (round 58): PDFs (DomPDF images, QR codes), CAPTCHA and photo thumbnails need GD: stop before going down
Step 'PHP GD extension' { php -r "if (! extension_loaded('gd')) { fwrite(STDERR, 'GD is not loaded: enable extension=gd in php.ini and restart Apache.' . PHP_EOL); exit(1); }" }
Step 'Maintenance mode on'          { php artisan down --retry=30 }
try {
    Step 'PHP packages (no dev tools)'  { composer install --no-dev --optimize-autoloader --classmap-authoritative --no-interaction }
    Step 'CSS / JS build'               { npm ci; if ($LASTEXITCODE -eq 0) { npm run build } }
    Step 'Database migrations'          { php artisan migrate --force }
    Step 'Cache config, routes, events, views' { php artisan optimize; if ($LASTEXITCODE -eq 0) { php artisan view:cache } }
    Step 'Restart the queue worker'     { php artisan queue:restart }
}
finally {
    php artisan up
}
Write-Host 'Done. Restart Apache when opcache.validate_timestamps=0, so PHP loads the new files.' -ForegroundColor Green
