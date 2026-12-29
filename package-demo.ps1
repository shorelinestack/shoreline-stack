$ErrorActionPreference='Stop'
$tree=git write-tree
if ($LASTEXITCODE -ne 0) {throw 'Cannot read staged tree'}
New-Item -ItemType Directory -Force public/downloads | Out-Null
git archive --format=zip --prefix=shoreline-stack/ --output=public/downloads/shoreline-stack.zip $tree -- .env.example .gitignore EXAMPLE.md package-demo.ps1 app artisan bootstrap composer.json composer.lock config database/migrations database/factories database/seeders database/.gitignore package.json package-lock.json phpunit.xml public/.htaccess public/appearance.js public/index.php public/stacked-waves.svg public/themes.css resources/js resources/css resources/views/app.blade.php routes storage tests vite.config.js
if ($LASTEXITCODE -ne 0) {throw 'Archive failed'}
