ASSAM SCHOOL MONITORING - DOCKER STARTER KIT
============================================

This kit is for an EXISTING Laravel 12 project on Windows 11.
It configures PHP 8.3, Nginx, PostgreSQL 16 and Redis.

IMPORTANT BEFORE YOU START
--------------------------
1. BACK UP your complete Laravel project and your existing MySQL database.
2. Extract this ZIP.
3. Copy Dockerfile, docker-compose.yml and .dockerignore into the ROOT of
   your Laravel project (the folder containing artisan).
4. Copy the included "docker" folder into the same project root.
5. Do not overwrite your existing .env, composer.json, or application files.
6. The PostgreSQL database created by this kit is EMPTY. It does not convert
   or copy your existing MySQL data automatically.

INSTALL / START
---------------
Open CMD in your Laravel project root:

  docker compose build
  docker compose up -d
  docker compose ps

Install PHP dependencies if the vendor folder is not present:

  docker compose exec app composer install

Set your Laravel .env values (see below), then:

  docker compose exec app php artisan key:generate
  docker compose exec app php artisan optimize:clear
  docker compose exec app php artisan migrate

Do not run key:generate if your existing .env already has a valid APP_KEY.
Do not run migrations against production without a tested backup.

LOCAL URL
---------
http://localhost:8000

DATABASE SETTINGS FOR LARAVEL .env
----------------------------------
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=schoolmonitoring
DB_USERNAME=schooladmin
DB_PASSWORD=ChangeThisLocalPassword

REDIS SETTINGS (if your Laravel app uses Redis)
------------------------------------------------
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

If your existing application currently uses MySQL, first create and test a
separate PostgreSQL migration. MySQL and PostgreSQL differ in data types,
SQL syntax, indexes, migrations and some Laravel queries. Do not simply
change DB_CONNECTION and expect the old MySQL data to appear.

USEFUL COMMANDS
--------------
Start:            docker compose up -d
Stop:             docker compose stop
Stop/remove:      docker compose down
Status:           docker compose ps
Logs:             docker compose logs -f
Laravel shell:    docker compose exec app bash
Run migration:    docker compose exec app php artisan migrate
Clear cache:      docker compose exec app php artisan optimize:clear
Rebuild:          docker compose build --no-cache

Database access from Windows database tools:
Host: 127.0.0.1
Port: 5433
Database: schoolmonitoring
Username: schooladmin
Password: ChangeThisLocalPassword

Inside the Laravel container, use host "db" and port "5432".

DATA SAFETY
-----------
PostgreSQL data is stored in the named Docker volume "postgres_data".
"docker compose down" keeps this volume.
Avoid "docker compose down -v": it deletes the database volume.
The example password is for local development only. Change it before use
and do not commit real credentials to source control.

TROUBLESHOOTING
---------------
If port 8000 is already occupied, change "8000:80" in docker-compose.yml
to another free host port, e.g. "8080:80", then use http://localhost:8080.

If port 5433 is occupied, change "5433:5432" to another free host port.
The Laravel DB_PORT remains 5432 because containers communicate internally.

If Laravel reports permission errors, check storage/ and bootstrap/cache
permissions. Do not make the entire project world-writable.

This is a development starter kit, not a production-hardened deployment.
Production requires secrets management, HTTPS, backups, monitoring, queue
workers, scheduled tasks, resource limits and security review.
