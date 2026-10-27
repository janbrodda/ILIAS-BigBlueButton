# Isolated test lab (PowerShell / Docker Desktop)

All images are pinned in `images.json`; `compose.yaml` also pins MariaDB and
`backup.ps1` pins the Alpine archive helper. Projects must start `ilias-bbb-`.
Ports bind only 127.0.0.1, DB is not published, no existing volume is mounted.
The scripts do not delete backups/volumes. `runtime/` is ignored and may contain
private secrets; do not upload it. Scripts fail on non-zero Docker exits.

## Fresh test

```powershell
# release_11 defaults: ILIAS 11.5 / PHP 8.4, port 8131
./dev/prepare.ps1
# Wait until initial setup finishes (logs: ILIAS installed successfully).
docker logs ilias-bbb-11-ilias-1
./dev/finish.ps1
docker exec --user www-data ilias-bbb-11-ilias-1 php /bbb-tests/seed.php
docker exec --user www-data ilias-bbb-11-ilias-1 php /bbb-tests/autoload.php
docker exec --user www-data ilias-bbb-11-ilias-1 php /bbb-tests/lint.php
docker exec --user www-data ilias-bbb-11-ilias-1 php /bbb-tests/smoke.php --web
```

Seed once per fresh DB; smoke creates new synthetic objects each time. `finish`
is for fresh installs; use `update.ps1` for existing plugins. `prepare` copies
working source and tests without bind mounts; call it again after source changes.
CLI exception handlers in tests explicitly exit 1 (the core handler may exit 0).

Login at http://localhost:8131: `root` / `local-bbb-admin-only`.
Open the printed `TEST_OBJECT_REF` using `/goto.php?target=xbbb_REF&client_id=bbbdev`.
Test properties, blank numeric inputs, content/start/end, guest link and roles.
The synthetic API listens only on container loopback 9009; it is not conferencing.
Restart it after restarting the container:
`docker exec -d --user www-data CONTAINER php -S 127.0.0.1:9009 /bbb-tests/bbb-api.php`.

For another PHP/image use `prepare.ps1 -Project ilias-bbb-NAME -Port PORT -Major MAJOR -Image DIGEST_PINNED_IMAGE`.
Use `-Major 9 -SourceRef release_9` for the **unchanged** source plugin and
`finish.ps1 -Major 9`. Every matrix entry gets its own project, DB and volumes.

## Backup, upgrade copy and rollback

```powershell
./dev/backup.ps1 -Project ilias-bbb-9-source -Major 9
# Use the printed BACKUP path. Target project must not already have volumes.
./dev/restore.ps1 -Backup BACKUP -Project ilias-bbb-9to10 -Major 10 -Port 8140 -Image IMAGE10
./dev/prepare.ps1 -Project ilias-bbb-9to10 -Major 10 -Port 8140 -Image IMAGE10
./dev/update.ps1 -Project ilias-bbb-9to10 -Major 10
# Must succeed BEFORE additional write tests:
./dev/verify-backup.ps1 -Backup BACKUP -Project ilias-bbb-9to10
docker exec --user www-data ilias-bbb-9to10-ilias-1 php /bbb-tests/upgrade-read.php --edit
```

Rollback is a **new project**, original image/major, restored original plugin:
`restore.ps1`, then `update.ps1 -Major 9`, then `verify-backup.ps1 -OriginalPlugin`
and `upgrade-read.php` (no `--edit`). Never run `prepare` on the rollback copy:
it would replace the backed-up original plugin with the working source.
For 10→11 use the same sequence with the checked 10 backup, a new 11 target and
a new 10 rollback. See `docs/PORTING.md` for checksum exclusions and scope.

When replaying 9→10 from this branch, explicitly use `prepare.ps1 -SourceRef release_10`
for the target code: the release_11 working source intentionally rejects ILIAS 10.
For a fresh 10 lab check out `release_10` or also use that source ref and the 10 image.
After initial setup, wait for Apache before `finish`; do not regenerate autoload
artifacts concurrently with the initial core installer. Native stderr is retained
in logs, but Docker exit status determines script success.

Real BBB probe: supply a private JSON file with keys `url` and `secret`, copy to
`/tmp/real-bbb.json` in the lab container, run `/bbb-tests/real-bbb.php`.
It touches only its unique temporary meeting, disables recording, ends it in
`finally`, and never logs credentials or signed tokens. No real recordings tests.
