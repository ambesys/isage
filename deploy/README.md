# iSage server setup

These files run staging at https://staging.isage.org on the shared Oracle VM. The same files run the public site once it is set up: [`docs/DEPLOYMENT_PRODUCTION.md`](../docs/DEPLOYMENT_PRODUCTION.md). **`isage-<command>` works on staging, `isage-live <command>` on the public site.** Cloudflare Access is meant to be in front of it, so that only the owner can open it with a one-time PIN sent by email. It is off for now (2026-12-25); see `docs/DEPLOYMENT_SHARED_VM.md` 3.10. Everything of iSage's runs in containers, so nothing here changes the PHP, Redis or packages that the other site on the VM uses.

No secrets are in this folder. `isage-setup` creates them on the server, in `/srv/isage.org/deploy/secrets` and `/var/www/isage.org/shared/.env`.

## Files

| File | On the server |
|---|---|
| `compose.yml`, `php/`, `nginx/` | `/srv/isage.org/deploy/` (root, mode 700), and the same in `/srv/isage-live/deploy/` |
| `host/isage-site.sh` | `/usr/local/lib/isage-site.sh`: the folders and names of both sites |
| `host/isage-live` | `/usr/local/sbin/isage-live`: runs a command for the public site |
| `host/isage-setup` | `/usr/local/sbin/isage-setup`: first-time folders and secrets |
| `host/isage-dc` | `/usr/local/sbin/isage-dc`: Docker Compose for iSage |
| `host/isage-release` | `/usr/local/sbin/isage-release`: activate an uploaded release |
| `host/isage-check` | `/usr/local/sbin/isage-check`: isolation checks, read-only |
| `backup/` | `/srv/isage.org/deploy/backup/`: image with the encryption and upload tools |
| `host/isage-backup`, `host/isage-restore-test` | `/usr/local/sbin/`: off-server backup, and proof that it can be restored |
| `host/cron-isage-backup`, `host/cron-isage-live-backup` | `/etc/cron.d/isage-backup`, `/etc/cron.d/isage-live-backup` |
| `host/isage-receive` | `/usr/local/sbin/isage-receive`: entry point for automatic deploys |
| `host/nginx-staging.isage.org.conf`, `host/nginx-isage.org.conf` | `/etc/nginx/sites-available/staging.isage.org`, `/etc/nginx/sites-available/isage.org` |
| `host/logrotate-isage-nginx` | `/etc/logrotate.d/isage-nginx` |

## Everyday commands

```bash
sudo isage-dc --profile released ps               # what is running
sudo isage-dc logs --tail 50 app                  # logs of one service
sudo isage-check                                  # after any server change
sudo isage-dc exec -T -e HOME=/tmp app php /var/www/isage.org/current/artisan about
```

**Test accounts** (made-up members and organizations, staging only). Prints a new password each time; it is not stored anywhere else. Mail to their `@example.test` addresses is never sent:

```bash
sudo isage-dc exec -T -e HOME=/tmp app php /var/www/isage.org/current/artisan staging:test-data
```

**Monthly security update** of PHP, MySQL, Redis and the internal web server:

```bash
sudo isage-dc build --pull app
sudo isage-dc --profile released pull --ignore-buildable
sudo isage-dc --profile released up -d
sudo isage-check
```

**Every release** first backs up the database to `/srv/isage.org/backups/pre-deploy-<time>.sql.gz` and stops if the backup is not complete. The last 7 are kept, and the last 5 releases. The release in use and backups with other names are never removed. These backups are on the same disk as the database, so they undo a bad deploy but do not protect against losing the server.

**Roll back** to an earlier release (database changes are not undone):

```bash
sudo ls /var/www/isage.org/releases
sudo isage-release <earlier release name>
```

**Restore the database** from a pre-deploy backup. This replaces everything saved since that backup:

```bash
sudo ls -l /srv/isage.org/backups
sudo isage-dc --profile released stop web worker scheduler
sudo sh -c 'gzip -dc /srv/isage.org/backups/<file> | isage-dc exec -T mysql sh -c "MYSQL_PWD=\$(cat /run/secrets/mysql_isage) mysql -h127.0.0.1 -uisage isage"'
sudo isage-release <release that matches the backup>
```

Tables added after the backup stay in place. If the next deploy then fails because a table already exists, remove that table first.

**Off-server backups** are set up with `docs/DEPLOYMENT_SHARED_VM.md` section 5. By hand: `sudo isage-backup full`. Results: `journalctl -t isage-backup`.

## Virus scanner

ClamAV scans documents that members upload as evidence. It is off until these steps are done. A normal deploy does not change `compose.yml` on the server.

It normally uses about 1.3 GB of memory, and up to 2.4 GB for a moment when new virus definitions load. Check `free -h` first. It is limited to 3 GB, so it cannot take memory from the rest of the server beyond that.

```bash
sudo install -d -o root -g root -m 755 /srv/isage.org/clamav
sudo cp -p /srv/isage.org/deploy/compose.yml /srv/isage.org/deploy/compose.yml.before-clamav
sudo install -o root -g root -m 644 compose.yml /srv/isage.org/deploy/compose.yml
sudo isage-dc --profile released --profile scanner config --quiet && echo ok
sudo isage-dc --profile released --profile scanner up -d
sudo isage-dc --profile scanner ps clamav          # wait for "healthy"; the first start downloads the definitions
```

Then add `CLAMAV_ADDRESS=tcp://clamav:3310` to `/var/www/isage.org/shared/.env`, and activate the current release again so that it is read: `sudo isage-release <current release name>`.

Check it, then scan the documents that were uploaded before:

```bash
sudo isage-dc exec -T -e HOME=/tmp app php /var/www/isage.org/current/artisan verification:scan-evidence
sudo isage-check
```

If the scanner stops, uploads still work, but staff cannot open new documents until they have been scanned. The scan is retried every ten minutes. To switch it off, empty `CLAMAV_ADDRESS`, activate the release again, and run `sudo isage-dc --profile scanner stop clamav`. Documents that are still waiting stay closed until a scanner is on again.

## Automatic deploys

**Health check:** `isage-release` checks on the server that the new version answers, and the deploy fails if it does not. GitHub then checks from outside that Cloudflare Access is in front, and fails if staging is open to everyone. While the repository variable `STAGING_ACCESS_EXPECTED` is `false`, an open site is only a warning; errors and outages still fail. Set it to `true` when Access is back on. No Access token is needed. The outside check cannot see past the login page, so it does not test the path from Cloudflare to the server.

`.github/workflows/deploy-staging.yml` runs after CI passes on `main` and deploys the newest commit only. Switched on for staging on 2026-12-25. To pause it, set the repository variable `STAGING_DEPLOY_ENABLED` to `false`.

How it was set up:

1. Create a key pair used for nothing else: `ssh-keygen -t ed25519 -N '' -C isage-deploy -f isage-deploy`.
2. On the server, install `isage-receive` and a login that can run only that:

   ```bash
   sudo install -o root -g root -m 755 host/isage-receive /usr/local/sbin/isage-receive
   sudo adduser --system --group --home /var/lib/isage-deploy --shell /bin/sh isage-deploy
   sudo install -d -o root -g isage-deploy -m 750 /var/lib/isage-deploy/.ssh
   echo 'isage-deploy ALL=(root) NOPASSWD: /usr/local/sbin/isage-receive' | sudo tee /etc/sudoers.d/isage-deploy
   sudo chmod 440 /etc/sudoers.d/isage-deploy && sudo visudo -c
   ```

   In `/var/lib/isage-deploy/.ssh/authorized_keys` (root, group `isage-deploy`, mode 640), on one line:

   ```
   restrict,command="sudo /usr/local/sbin/isage-receive \"$SSH_ORIGINAL_COMMAND\"" ssh-ed25519 AAAA... isage-deploy
   ```

3. In the GitHub repository settings, create the environment `staging`, limited to the `main` branch. Add the secret `STAGING_SSH_KEY` (the private key) to it.
4. Add the repository variables `STAGING_HOST`, `STAGING_KNOWN_HOSTS` (the server's host key line) and `STAGING_DEPLOY_ENABLED` = `true`.

The key cannot open a shell, read files or forward ports. It can only submit a release, which runs as `isage` inside iSage's containers. Anyone who can change `main` can therefore change iSage, but not the other site.

## Production deploys

`.github/workflows/deploy-production.yml` never starts by itself. The owner opens **Actions → Deploy production → Run workflow** and types `isage.org`. Without a commit ID it takes the newest version on `main`. It refuses a version that is not on `main`, has not passed CI, or was never released on staging. The server makes a local and an off-server copy of the database before it changes anything, and stops if either fails.

Set up once, after `docs/DEPLOYMENT_PRODUCTION.md` section 5:

1. A key pair used for nothing else: `ssh-keygen -t ed25519 -N '' -C isage-live-deploy -f isage-live-deploy`.
2. A login that can only submit a release for the public site:

   ```bash
   sudo adduser --system --group --home /var/lib/isage-live-deploy --shell /bin/sh isage-live-deploy
   sudo install -d -o root -g isage-live-deploy -m 750 /var/lib/isage-live-deploy/.ssh
   echo 'isage-live-deploy ALL=(root) NOPASSWD: /usr/local/sbin/isage-live receive *' | sudo tee /etc/sudoers.d/isage-live-deploy
   sudo chmod 440 /etc/sudoers.d/isage-live-deploy && sudo visudo -c
   ```

   In `/var/lib/isage-live-deploy/.ssh/authorized_keys` (root, group `isage-live-deploy`, mode 640), on one line:

   ```
   restrict,command="sudo /usr/local/sbin/isage-live receive \"$SSH_ORIGINAL_COMMAND\"" ssh-ed25519 AAAA... isage-live-deploy
   ```

3. On GitHub, the environment `production`: `main` only, with the owner as **required reviewer**, and the secret `PRODUCTION_SSH_KEY`. On GitHub's free plan, reviewers work only while the repository is public. Starting the workflow by hand stays necessary either way.
4. The repository variables `PRODUCTION_HOST`, `PRODUCTION_KNOWN_HOSTS` and, last, `PRODUCTION_DEPLOY_ENABLED` = `true`.

**Roll back:** `sudo isage-live release <earlier release name>`. Database changes are not undone.
