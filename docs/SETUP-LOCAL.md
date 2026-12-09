# Local setup on Windows with Laragon

This setup runs beside other Laragon projects. It does not change Laragon's global PHP, or the MySQL on port 3306.

## 1. PHP 8.4

1. Download the **Thread Safe x64** zip of PHP 8.4.20 or newer from [windows.php.net](https://windows.php.net/download/), and compare its SHA-256 with the one published there.
2. Extract it to `C:\laragon\bin\php\php-8.4.x-Win32-vs17-x64`.
3. Copy `php.ini-development` to `php.ini` and add the lines below. Use your own folder in `extension_dir`.

```ini
extension_dir = "C:/laragon/bin/php/php-8.4.x-Win32-vs17-x64/ext"
memory_limit = 1G
extension=curl
extension=fileinfo
extension=gd
extension=gmp
extension=intl
extension=mbstring
extension=exif
extension=sodium
extension=zip
extension=openssl
extension=pdo_mysql
extension=sockets
extension=xsl
zend_extension=opcache
curl.cainfo = "C:/laragon/etc/ssl/cacert.pem"
openssl.cafile = "C:/laragon/etc/ssl/cacert.pem"
```

Put it first on the path for the current terminal only:

```powershell
$env:Path = "C:\laragon\bin\php\php-8.4.x-Win32-vs17-x64;$env:Path"
php -v
```

## 2. MySQL on port 3307

The project has its own MySQL 8, so it cannot affect other projects. `.local` is ignored by Git, so each person creates it once.

Create `.local\my.ini`, with the project folder in place of `D:/Gaas-software`:

```ini
[mysqld]
basedir=C:/laragon/bin/mysql/mysql-8.0.40-winx64
datadir=D:/Gaas-software/.local/mysql
port=3307
bind-address=127.0.0.1
mysqlx=0
character-set-server=utf8mb4
collation-server=utf8mb4_0900_ai_ci
default-time-zone=+00:00
skip-log-bin
innodb_flush_log_at_trx_commit=2
log-error=D:/Gaas-software/.local/mysql-error.log
```

Create `.local\start-mysql.bat`:

```bat
@echo off
C:\laragon\bin\mysql\mysql-8.0.40-winx64\bin\mysqld.exe --defaults-file=D:/Gaas-software/.local/my.ini --console
```

Initialise the data folder once, then start the server. Leave its window open, and run the batch file again after each reboot.

```powershell
& C:\laragon\bin\mysql\mysql-8.0.40-winx64\bin\mysqld.exe --defaults-file=D:/Gaas-software/.local/my.ini --initialize-insecure
.\.local\start-mysql.bat
```

In a second terminal, open a client and create the databases:

```powershell
& C:\laragon\bin\mysql\mysql-8.0.40-winx64\bin\mysql.exe -h127.0.0.1 -P3307 -uroot
```

```sql
create database dinein character set utf8mb4 collate utf8mb4_0900_ai_ci;
create database dinein_test character set utf8mb4 collate utf8mb4_0900_ai_ci;
create user 'dinein'@'localhost' identified by 'dinein';
grant all on dinein.* to 'dinein'@'localhost';
grant all on `dinein\_test%`.* to 'dinein'@'localhost';
```

This server only accepts connections from your own machine and uses throwaway passwords. Never reuse it in production.

## 3. Application

```powershell
composer install
copy .env.example .env
```

Set these in `.env`:

```ini
DB_PORT=3307
DB_PASSWORD=dinein
SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
REDIS_CLIENT=predis
```

Then:

```powershell
php artisan key:generate
php artisan storage:link
php artisan migrate --seed
php artisan platform:admin
npm install
npm run build
php artisan serve
```

Open the host from `APP_CENTRAL_DOMAIN` in `.env`, on port 8000. Restaurants open on `slug.` followed by that host. Browsers resolve `*.localhost` by themselves, so the hosts file needs no changes.

Emails are written to `storage/logs/laravel.log`. They are queued, so run `php artisan queue:work` to send them. Horizon does not run on Windows.

## 4. VS Code

VS Code reports false errors when it checks the code with PHP 8.2. Add this to your user settings:

```json
"php.validate.executablePath": "C:\\laragon\\bin\\php\\php-8.4.x-Win32-vs17-x64\\php.exe"
```

## 5. Checks before pushing

```powershell
composer check
```

This runs code style, static analysis with the tenant query rule, and the tests in 4 parallel processes (each gets its own `dinein_test_test_N` database, hence the wildcard grant).

Pass or fail comes only from exit codes. The run also fails when fewer tests ran than at the last tag. When you tag a phase, run `composer test:baseline` and commit `tests/test-baseline.txt`.

After a visual change, run `composer check:ui` too. It uses the Edge browser already in Windows, and starts its own server on port 8123. PHP 8.4 must be first on the path.

## Problems

| Symptom | Fix |
|---|---|
| `Connection refused` on 3307 | Run `.local\start-mysql.bat` |
| `Access denied` for `dinein` | Repeat the SQL in step 2, and check `DB_PORT=3307` |
| `unexpected identifier` on a typed constant | The editor is using PHP 8.2. See step 4 |
| A restaurant address shows "not found" | Check `APP_CENTRAL_DOMAIN`, then run `php artisan config:clear` |
