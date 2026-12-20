---
name: deploy-production
description: Deploy the current main branch of the RU Student Feedback System to the production server over SSH (pull, migrate, rebuild caches). Use only when the user explicitly asks to deploy to production.
disable-model-invocation: true
---

# Deploy to production

Production host: `ssh -p 38106 root@sfs.ru.ac.bd`, app directory `/var/www/laravelApps/RuStudentFeedbackSystem/` (branch `main`, remote `origin`). Use `-o BatchMode=yes` for non-interactive runs.

Deploying is outward-facing and hard to reverse. Run each step in order, report the result, and stop on the first failure.

## 1. Pre-flight (local)

- `git status --short` must be clean, and the branch must be `main`.
- `git log origin/main..HEAD` must be empty. If not, ask before pushing, then `git push origin main`.
- Note the commit to deploy: `git log --oneline -1`.

## 2. Pre-flight (server)

```bash
ssh -p 38106 -o BatchMode=yes root@sfs.ru.ac.bd 'cd /var/www/laravelApps/RuStudentFeedbackSystem && git status --short && git log --oneline -1 && php artisan migrate:status | grep -i pending'
```

- Uncommitted or untracked files on the server: stop and tell the user. Never `git reset --hard` or `git clean` without being asked.
- Pending migrations: list them and tell the user what each does.
- Check whether `composer.json`/`composer.lock` or `package.json` changed between the server commit and the new one (`git diff --stat <server>..origin/main`). `composer install` is needed only if composer files changed. Assets are built locally, so check whether `public/build` changed and is committed.

## 3. Backup (only if there are pending migrations or the user asks)

Write the dump with credentials read from the server's `.env`. Do not print them. Save to `/root/backups/student_feedback_<reason>_<timestamp>.sql.gz` using `mysqldump --single-transaction`, then verify with `gzip -t`. Use a script file piped to `ssh ... 'bash -s'` to avoid shell quoting problems.

This script worked on 2026-12-20. Set `REASON`, and continue only if it prints `gzip ok` and `Dump completed`:

```bash
ssh -p 38106 -o BatchMode=yes root@sfs.ru.ac.bd 'bash -s' <<'EOF'
set -euo pipefail
umask 077
REASON=change_me
cd /var/www/laravelApps/RuStudentFeedbackSystem
CNF=$(mktemp); trap 'rm -f "$CNF"' EXIT
DB=$(CNF="$CNF" php -r '
require "vendor/autoload.php";
$e = Dotenv\Dotenv::parse(file_get_contents(".env"));
$q = fn($v) => "\"".addcslashes($v, "\\\"")."\"";
file_put_contents(getenv("CNF"), "[client]\nhost=".$q($e["DB_HOST"] ?? "127.0.0.1")."\nport=".($e["DB_PORT"] ?? 3306)."\nuser=".$q($e["DB_USERNAME"])."\npassword=".$q($e["DB_PASSWORD"])."\n");
echo $e["DB_DATABASE"];')
mkdir -p /root/backups
F=/root/backups/student_feedback_${REASON}_$(date +%Y%m%d_%H%M%S).sql.gz
mysqldump --defaults-extra-file="$CNF" --single-transaction --no-tablespaces "$DB" | gzip > "$F"
gzip -t "$F" && echo "gzip ok"
zcat "$F" | tail -1
ls -lh "$F"
EOF
```

## 4. Deploy

```bash
ssh -p 38106 -o BatchMode=yes root@sfs.ru.ac.bd 'cd /var/www/laravelApps/RuStudentFeedbackSystem && git pull --ff-only && php artisan migrate --force'
```

Only if composer files changed, run `composer install -n --optimize-autoloader --no-dev` first.

Then rebuild caches and fix ownership, as in `optimization.sh`:

```bash
php artisan config:cache && php artisan event:cache && php artisan route:cache && php artisan view:cache
chown -R www-data:www-data storage vendor bootstrap
```

## 5. Verify

- `git log --oneline -1` on the server matches the local commit.
- `php artisan migrate:status | grep -i pending` returns nothing.
- Check the last lines of `storage/logs/laravel.log` for new errors.
- If the change touched scoring or events, ask before running `php artisan report:generate --all`. It rewrites scores for every event.

## Rollback

- Code: `git revert` the commit locally, push, and redeploy with this skill. Do not force-push or reset the server.
- Data: restore from the backup taken in step 3.
