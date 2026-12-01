# Local setup and deployment paths

The project is `C:\xampp\htdocs\minimates`. PHP 8.2+ and MySQL/MariaDB are required
for the XAMPP setup. PHP SQLite is used for isolated automated tests.

## Install or update

```sh
composer install
php tools/prepare-environment.php
php artisan migrate
composer check
```

Set `DB_*` in `.env` before migration. Setup preserves an existing `.env` and key.
Never use `migrate:fresh` against customer data. The Laravel migrations are the
authoritative schema; legacy SQL import copies have been removed.

## XAMPP Apache

Open <http://localhost:8080/minimates/> with Apache/MySQL running.
Apache serves only `public/` through `deploy/apache-minimates.conf`, installed as
`C:\xampp\apache\conf\extra\httpd-minimates.conf` and included from `httpd.conf`.
The pre-change Apache configuration backup is outside this repository at
`C:\xampp\apache\conf\httpd.conf.before-minimates-laravel`.

`public/.htaccess` uses `RewriteBase /minimates/` for this alias. Remove it for a
domain-root deployment, or adjust it to another subdirectory. The root `.htaccess`
denies access to source and secrets when the wrong document root is configured.
Port 80 belongs to IIS on this machine; XAMPP Apache uses 8080.

Alternatively run `php artisan serve`, open <http://127.0.0.1:8000/>, and update
`APP_URL` in `.env` to match. Clear stale settings with `php artisan config:clear`.

## Runtime files

Photos are stored in `storage/app/public/profile-pictures` and served by the
validated `/profile-photos/{filename}` route; this feature does not need
`storage:link`. Preserve storage, uploads and database backups outside Git.
The old `uploads/` directory is retained for any legacy customer files.

## Production preparation

Point the document root at `public/`, configure HTTPS, set `APP_ENV=production`
and `APP_DEBUG=false`, configure secrets on the server, back up the database,
then apply reviewed migrations. Preserve the existing application key. Review
database credentials, writable storage and service configuration for that host.

The catalog uses sample listings. Customers can save pending booking requests;
provider confirmation, verified quotes, payments and availability are not provided.
Back up the configured database before applying the additive booking migration.
The [F1 booking guide](SERVICE_BOOKING.md) includes the XAMPP/phpMyAdmin walkthrough.
