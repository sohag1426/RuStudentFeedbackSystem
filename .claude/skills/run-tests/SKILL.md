---
name: run-tests
description: Run this project's PHPUnit tests or try out migrations safely on a throwaway MySQL server. Use before running any test or migration locally.
---

# Run tests safely

Feature tests wipe the database they connect to, and `.env` points at a real one
with `APP_ENV=production`. Never run tests or migrations with the plain `.env` settings.
SQLite does not work: a migration drops foreign keys, which Laravel 10 can't do on SQLite.

## 1. Start a private MySQL (socket only, no network)

```bash
D=<scratch dir>/my; mkdir -p $D   # keep the path short: sockets allow about 107 characters
mysqld --no-defaults --initialize-insecure --datadir=$D/data --log-error=$D/init.log
mysqld --no-defaults --daemonize --datadir=$D/data --socket=$D/s.sock --pid-file=$D/pid \
  --log-error=$D/run.log --skip-networking --mysqlx=OFF --skip-log-bin
mysql --no-defaults -uroot -S $D/s.sock -e "create database fb_test"
```

## 2. Point the shell at it and confirm the target

Shell variables override `.env` only while `bootstrap/cache/config.php` does not exist.

```bash
export DB_CONNECTION=mysql DB_SOCKET=$D/s.sock DB_HOST=localhost DB_USERNAME=root DB_PASSWORD= DATABASE_URL= DB_DATABASE=fb_test
php artisan tinker --execute="echo DB::selectOne('select @@socket s')->s;"
```

Stop unless this prints `$D/s.sock`.

## 3. Run

- Tests: `php artisan test`
- Migrations: use a second database, and set `APP_ENV=local` or they cancel with "Command cancelled".
- Parallel runs each need their own database.

## 4. Known failures

At commit 1f57806, 12 tests fail: 9 in `StudentGroupTest` and 3 in `AssessmentEventTest`
(student group tests). Compare by test name, not by count. To get a baseline, extract
`git archive HEAD` into a scratch folder and copy `vendor` there; a symlinked `vendor`
loads the working tree's code instead.

## 5. Clean up

`mysqladmin --no-defaults -uroot -S $D/s.sock shutdown`, then delete `$D`.
