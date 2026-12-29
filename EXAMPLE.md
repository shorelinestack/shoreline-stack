# Shoreline Stack source example

Requires PHP 8.2+ with PDO SQLite, Composer, Node.js 20 and npm.
From the extracted project directory run:

    composer install
    php -r "copy('.env.example','.env'); touch('database/database.sqlite');"
    php artisan key:generate
    php artisan migrate
    npm ci
    npm run build
    php artisan serve

Open the address printed by Artisan. Use fictional data only. No external credentials are needed. Release archives are generated separately and not nested inside this example. To regenerate the local ZIP from a Git checkout, run the included PowerShell packaging script.
