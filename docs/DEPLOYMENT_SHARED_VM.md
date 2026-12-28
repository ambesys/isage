# Deploying iSage on the shared Oracle VM

Amends D11 (2026-12-24): iSage runs on the same Oracle Cloud Always Free VM as ioro.org, isolated from it. The general release, monitoring and recovery rules in `DEPLOYMENT_GUIDE.md` still apply; where they differ, this file wins.

**Status (2026-12-25): staging runs at https://staging.isage.org, built as described here. Cloudflare Access is off for now, so it is public (section 3.10).** Production (`isage.org`) is prepared but not set up: [`DEPLOYMENT_PRODUCTION.md`](DEPLOYMENT_PRODUCTION.md). Three things differ from the first plan:

- iSage's PHP, MySQL, Redis and internal web server run in **containers**, so no package or library that IORO uses is changed (section 3.2).
- iSage has a **15 GB** space on the VM's boot disk, not its own 50 GB volume. This was chosen for staging; its own volume is required before launch (section 3.0).
- Merges to `main` deploy to staging **automatically** once CI passes (section 4).

The files themselves are in [`deploy/`](../deploy/README.md) in the repository. This document explains them and does not repeat them. If a check fails, stop.

## 1. Headroom (measured 2026-12-24)

Always Free A1 allowance: 2 OCPU and 12 GB in total per tenancy. The VM already uses all of it, so iSage has to fit inside this VM; a second free A1 VM is not possible.

| Resource | Total | In use now | Free for iSage |
|---|---|---|---|
| CPU | 2 cores (ARM64) | about 1.4% (average of the previous day) | ample |
| RAM | 11.6 GB | 1.3 GB | 10.4 GB available |
| Swap | 2 GB | almost none | — |
| Disk | 45 GB | 16 GB | 29 GB |

**Disk on 2026-12-25, with iSage installed:** 34 GB used, 11 GB free (77%). The used part includes iSage's reserved 15 GB, its container images and Ubuntu's updates.

Memory limits set in `deploy/compose.yml`:

| iSage container | Hard limit |
|---|---|
| MySQL 8.4 (512 MB buffer pool) | 1.5 GB |
| PHP 8.4 FPM, up to 8 workers | 1.5 GB |
| Queue worker (one) | 0.6 GB |
| Redis (256 MB of data) | 0.4 GB |
| Scheduler | 0.4 GB |
| Internal web server | 0.2 GB |
| **Total if every limit were reached** | **4.6 GB** |

If IORO's PHP pool also fills up (12 workers, about 0.7 GB more than now), roughly 5 GB is still free. **Verdict: it fits.** CPU is the tighter limit under load because the two sites share 2 cores, so run the launch load test while watching ioro.org.

Review the sizing if available RAM stays under 3 GB, CPU stays above 60%, or the disk passes 85%. The disk is already past the first trigger of 75%, which is one more reason to give iSage its own volume before launch. Adding Meilisearch is also a trigger.

**Idle reclaim:** Oracle may reclaim an *Always Free* instance when, over 7 days, 95th-percentile CPU, network use and (on A1) memory are all under 20%. CPU and memory on this VM are well under that. Check the account type in the OCI console, and keep off-site backups working from day one.

## 2. What is on the VM, and what must not change

- Ubuntu 24.04 ARM64, Nginx, PHP **8.3** (IORO), one Redis on 6379 (IORO), Supervisor (IORO workers), Docker (all containers are iSage's). There is no local MySQL server; IORO's docs describe a managed HeatWave database.
- Nginx and IORO's PHP both run as `www-data`. **Anything `www-data` can read, IORO's code can read.** iSage must never run as `www-data`.

Traps found:

| Trap | Consequence | Handling |
|---|---|---|
| `php` was in *auto* mode in `update-alternatives` | Installing another PHP would switch IORO's workers and scripts to it | `php` and `php-fpm.sock` are locked to 8.3. iSage's PHP is in a container |
| The `ondrej/php` PPA is frozen, and its successor (`packages.sury.org`) needs a newer `libpcre2`, which IORO's PHP 8.3 also loads | Installing PHP 8.4 on the VM would change a library under IORO | No PHP 8.4 on the VM. **Never add either source** |
| Ubuntu's daily update check had hung since 2026-07-26 | No security updates for five months, for either site | Cleared and updated on 2026-12-25. `apt-daily` now stops after an hour (section 3.2) |
| `cache:clear` empties the **whole Redis database**, ignoring the key prefix | One site could wipe the other's cache, sessions or queue | iSage gets its own Redis instance as well as a prefix (section 3.4) |
| IORO's `.env`, its copies, its cached config and many private uploads are readable by every user | Any new Linux user, including iSage's, could read IORO's secrets | Close IORO's folder first (section 2.1) |
| `config:cache` writes every secret to `bootstrap/cache/config.php` | `www-data` could read iSage's keys | `/var/www/isage.org` is closed to `www-data`, and that folder is mode 700 (section 4) |
| A PHP socket that `www-data` can open | IORO's code could run PHP as `isage` | Socket is open to `isage` only; iSage has its own internal Nginx (section 3.7) |

### 2.1 IORO permissions: audit, fix and rollback

Audited read-only on 2026-12-24. **Part 3 was applied on 2026-12-25** (`2770`), and its checks passed. Parts 5 to 7 are still to do, on a separate day.

**Who needs access.** IORO's PHP-FPM pool, queue workers, scheduler and the main Nginx all run as `www-data`. Deploys and the Python app run as `ubuntu`, which is also in the `www-data` group. No other account is in that group.

| Path in `/var/www/ioro` | Owner:group | Mode | Finding |
|---|---|---|---|
| `.` (the folder itself) | `ubuntu:www-data` | 2775 | Any user can enter |
| `.env` | `ubuntu:www-data` | 664 | Any user can read it; `www-data` can also change it |
| 8 old `.env` copies (`.env.backup`, `.env.bak…`) | `ubuntu:www-data` | 664 | Any user can read them |
| `bootstrap/cache/config.php` | `www-data:www-data` | 664 | Holds the same secrets as `.env`; any user can read it |
| `storage/` | `www-data:www-data` | mostly 2775 / 2755 | Any user can enter most of it, including logs |
| Private uploads (`storage/app/private`, `storage/app/manuscripts`) | `www-data:www-data` | mixed | 2,898 of 4,679 files have a world-readable mode |
| `public/` | `www-data:www-data` | 2775 / 664 | Public by design |

None of the secrets is reachable over the web: `https://ioro.org/.env` and `/.env.backup` both return 403.

**Why not just `chmod 640 .env`?** Mode 640 would work, because the file's group really is the PHP user's group. But it leaves the copies, the cached config and the uploads open. Every deploy also recreates `config.php` as world-readable. Closing the top folder covers all of them, now and after each deploy, with one change and **no `chown`**.

**1. Check every user that touches IORO**

Found on 2026-12-24:

| What | Runs as | Keeps access after the change? |
|---|---|---|
| Your SSH login | `ubuntu` | Yes: owns the folder and is in `www-data` |
| GitHub deploy (`scripts/deploy.sh`) | `ubuntu` over SSH, with some steps as `www-data` | Yes |
| Nginx, PHP-FPM, queue workers (Supervisor) | `www-data` | Yes, through the group |
| Scheduler (`www-data` crontab) | `www-data` | Yes |
| Python app and the `ubuntu` cron job | `ubuntu`; they use `/var/www/ioro-pyapp`, not this folder | Not affected |
| `opc` (Oracle's default login; has one SSH key, no logins on record) | not in `www-data` | **No.** Nothing of IORO's was found using it |

So **nobody needs to be added**. Check again just before the change, in case something is new:

```bash
sudo find /var/www/ioro -xdev -printf '%u:%g\n' | sort | uniq -c          # expect only ubuntu and www-data
ps -eo user:20,args | grep '/var/www/ioro/' | grep -v grep               # expect only www-data
for u in $(cut -d: -f1 /etc/passwd); do sudo crontab -u "$u" -l 2>/dev/null | grep -q /var/www/ioro && echo "cron: $u"; done
grep -rls /var/www/ioro /etc/cron.d /etc/cron.daily /etc/logrotate.d /etc/systemd/system /etc/supervisor/conf.d
getent group www-data                                                    # must list ubuntu
```

If another user really needs access, add it **before** the change:

```bash
sudo usermod -aG www-data NAME      # -a matters: without it, the user loses its other groups
id NAME                             # must now show www-data
```

The new group applies only to new logins and restarted processes. Log out and in again (for SSH and deploy users) or restart the service, then test with `sudo -u NAME ls /var/www/ioro`. Cron picks it up on its next run. Membership also lets that user read IORO's `.env`, so add only accounts IORO needs, and **never `isage`**.

**2. Record the current state**

```bash
stat -c '%a %U:%G %n' /var/www/ioro /var/www/ioro/.env* | tee ~/ioro-perms-before.txt
ps -eo user,args | grep -E 'php-fpm: pool|artisan queue' | grep -v grep      # must all be www-data
```

If the folder is not `2775 ubuntu:www-data`, or PHP is not `www-data`, stop: this section no longer applies.

**3. Apply**

```bash
sudo chmod 2770 /var/www/ioro
```

`ubuntu` keeps access as owner and `www-data` through the group. Everyone else is shut out. The leading 2 keeps the existing group inheritance.

**4. Verify straight away**

```bash
sudo -u www-data test -r /var/www/ioro/.env && echo "PHP reads .env: ok"
sudo -u www-data test -w /var/www/ioro/storage/logs && echo "PHP writes storage: ok"
sudo -u nobody cat /var/www/ioro/.env >/dev/null 2>&1 && echo "FAIL: still open" || echo "others blocked: ok"
curl -s -o /dev/null -w '%{http_code}\n' https://ioro.org               # same as before, normally 200
curl -s -o /dev/null -w '%{http_code}\n' https://ioro.org/favicon.ico   # 200: Nginx still reads files
sudo supervisorctl status                                               # ioro-worker RUNNING
```

Also log in to ioro.org and open one uploaded file.

**Rollback** (immediate, no restart needed):

```bash
sudo chmod 2775 /var/www/ioro
```

Keep your current SSH session open while you check. Then start a second SSH login and run one normal IORO deploy.

**5. Move the 8 old `.env` copies off the server**

No IORO code refers to them. Run this **on the Mac**. It saves one encrypted file and never writes the contents unencrypted. Use a strong passphrase and keep it in your password manager.

```bash
F=".env.backup .env.bak.1784657886 .env.bak-20260713201054 .env.bak-predfp .env.bak-pre-whatsapp-20261115174446 .env.bak.20260717-123143 .env.bak.20260709144739 .env.bak-pre-unified-token-20261119044042"
OUT=~/ioro-env-copies-20261224.tar.enc
(umask 077; ssh oracle-ioro "tar -C /var/www/ioro -cf - $F" | openssl enc -aes-256-cbc -pbkdf2 -salt -out "$OUT")

# Verify: 8 files listed, and the two checksums are identical
openssl enc -d -aes-256-cbc -pbkdf2 -in "$OUT" | tar -tf - | wc -l
openssl enc -d -aes-256-cbc -pbkdf2 -in "$OUT" | shasum -a 256
ssh oracle-ioro "tar -C /var/www/ioro -cf - $F" | shasum -a 256
```

Only if there are 8 files and the checksums match, delete the server copies. This cannot be undone except from the encrypted file:

```bash
ssh oracle-ioro "cd /var/www/ioro && rm -- $F && ls -la .env*"     # .env and the .example files must remain
```

Keep the encrypted file out of git and synced folders. Older disk backups in Oracle still contain these copies.

**6. Make `.env` read-only for PHP** (optional). No IORO code that writes to it was found.

```bash
sudo chmod 640 /var/www/ioro/.env        # rollback: sudo chmod 664 /var/www/ioro/.env
```

**7. Fix world-readable uploads**

Step 3 already blocks other users. This removes the open modes underneath as a second layer. It covers private uploads, archives and logs, all owned by `www-data`, and leaves owner and group access alone. `storage/app/public` is left out because those files are meant to be public.

```bash
cd /var/www/ioro/storage
D="app/private app/manuscripts app/memberships app/mpdf-tmp archive logs"
sudo find $D -printf '%m %p\0' > ~/ioro-storage-modes-before     # for the rollback
sudo chmod -R o-rwx $D
sudo find $D -perm /o=rwx | wc -l                                # 0
sudo -u www-data test -w logs && echo "PHP still writes logs: ok"
```

Then open a private manuscript and a membership certificate through ioro.org.

Rollback:

```bash
cd /var/www/ioro/storage
sudo bash -c 'while IFS= read -r -d "" e; do chmod "${e%% *}" "${e#* }"; done' < ~/ioro-storage-modes-before
```

New uploads may be created world-readable again, because IORO's app sets their modes. The closed top folder still protects them, so **never reopen `/var/www/ioro`** as a quick fix. Do not run `chmod -R o-rwx` on the whole project either: some files belong to `ubuntu:ubuntu`, and `www-data` reads them through the "other" permission.

### 2.2 Isolation rules

1. iSage's `.env` exists only at `/var/www/isage.org/shared/.env`, linked into each release. Owner `isage:isage`, mode 640. Never put a copy in `/var/www/ioro` or anywhere IORO can reach.
2. iSage's PHP, workers, scheduler and internal web server run as `isage`. The `isage` group has no other members.
3. `/var/www/isage.org` is mode 750, so IORO's PHP user (`www-data`) and other users cannot enter it at all.
4. The web root is `/var/www/isage.org/current/public` only, and all dotfiles are denied.
5. iSage's containers mount only iSage's folders. Its release script, scheduled jobs and backups never read or write IORO's paths, and IORO's scripts never touch iSage's. IORO's deploy scripts, cron and Supervisor config were checked on 2026-12-24: they use only their own folders.
6. The folder name is `isage.org` everywhere. Services and the Linux user are called `isage`.

Section 6 tests these rules.

**Why iSage has its own internal Nginx:** the main Nginx and IORO's PHP are the same user. If the main Nginx could open iSage's files or PHP socket, so could IORO's code, and through the socket it could run PHP as `isage` and read the `.env` despite its file mode. The main Nginx therefore only forwards web requests to iSage's own Nginx, which runs as `isage`.

## 3. One-time setup

Already done for staging. Follow it again for a new server. Run as `ubuntu`, and take a boot volume backup in the OCI console first.

### 3.0 iSage's own space

A full iSage log or upload folder must not be able to stop ioro.org, and the reverse. iSage therefore has its own filesystem.

**Now: 15 GB, on the boot disk.** `/var/lib/isage-disk.img` is a fixed 15 GB file, formatted as ext4 and mounted at `/srv/isage.org`. The owner chose this on 2026-12-25 to start staging without a new Oracle volume. The space is reserved in full, so neither site can use the other's.

```bash
(
set -e
test ! -e /var/lib/isage-disk.img
sudo cp -p /etc/fstab /root/fstab-before-isage
sudo fallocate -l 15G /var/lib/isage-disk.img
sudo chmod 600 /var/lib/isage-disk.img
sudo mkfs.ext4 -q -F -E nodiscard -L isage /var/lib/isage-disk.img
sudo mkdir -p /srv/isage.org /var/www/isage.org
sudo chattr +i /srv/isage.org /var/www/isage.org      # nothing can be written here if it is not mounted
echo '/var/lib/isage-disk.img /srv/isage.org ext4 loop,nofail,X-fstrim.notrim 0 0' | sudo tee -a /etc/fstab
sudo systemctl daemon-reload && sudo mount /srv/isage.org
sudo mkdir -p /srv/isage.org/www /srv/isage.org/mysql /srv/isage.org/redis
echo '/srv/isage.org/www /var/www/isage.org none bind,nofail,x-systemd.requires-mounts-for=/srv/isage.org 0 0' | sudo tee -a /etc/fstab
sudo systemctl daemon-reload && sudo mount /var/www/isage.org
)
df -h / /srv/isage.org /var/www/isage.org
sudo du -h /var/lib/isage-disk.img                    # must say about 15G
```

`nodiscard` and `X-fstrim.notrim` matter: without them, formatting or the weekly trim gives the reserved space back to the boot disk.

What this does not give: both sites still depend on one physical disk, it cannot be backed up or moved on its own from the Oracle console, and it cannot grow much.

**Before launch: a separate 50 GB volume.** First check the free storage limit. Always Free covers 200 GB in the home region, counting *all* boot and block volumes in the tenancy together, plus five volume backups. The boot volume is 47 GB, so with 50 GB more, everything else must total **103 GB or less**.

1. In the OCI console, select your **home region**. Free storage applies only there.
2. Under **Storage → Block Storage**, add up **Boot Volumes** and **Block Volumes** in every compartment and availability domain, including those not attached to anything.
3. Check **Boot Volume Backups** and **Block Volume Backups**: no more than five in total.
4. If boot + block + 50 is over **200**, stop. Do not delete a volume to make room until you know what is on it.
5. Create the volume: **Custom** size 50 GB, *Balanced*, in the VM's availability domain, no cross-region replication, no backup policy. Attach it as *paravirtualized* and read/write.

Then move iSage's data in a planned outage: stop the containers, copy `/srv/isage.org` with owners and modes kept, change the first `fstab` line to the new disk's label, mount, and run `isage-check`. Write and rehearse the exact commands when the volume exists. Keep the image file until a restore from backup has been tested.

### 3.1 Linux user and folders

Finish section 2.1 first: IORO's folder must be closed before a new user is added. No iSage script makes that change.

Create the iSage user and folders:

```bash
sudo adduser --system --group --home /var/www/isage.org --shell /usr/sbin/nologin isage
sudo chown isage:isage /var/www/isage.org
sudo -u isage mkdir -p /var/www/isage.org/{releases,shared/storage/{app/{public,private,private_documents},framework/{cache/data,sessions,views},logs}}
sudo -u isage touch /var/www/isage.org/shared/.env
sudo chown isage:isage /var/www/isage.org/shared/.env
sudo chmod 640 /var/www/isage.org/shared/.env

sudo chmod 750 /var/www/isage.org                       # closes the whole folder to www-data and others
sudo chmod 700 /var/www/isage.org/shared/storage
getent group isage                                      # must list no members
```

Do not add `isage` to the `www-data`, `docker` or `sudo` groups, and do not add any user to the `isage` group: mode 640 lets that group read the `.env`.

### 3.2 Containers

Everything of iSage's runs in Docker, defined in `deploy/compose.yml`:

| Service | Image | Runs as | Reachable from |
|---|---|---|---|
| `app` | PHP 8.4 FPM, built from `deploy/php/` | `isage` | A socket only `isage` can open |
| `worker` | same | `isage` | — |
| `scheduler` | same | `isage` | — |
| `web` | `nginx:1.28-alpine` | `isage` | `127.0.0.1:8081` only |
| `mysql` | `mysql:8.4` | the image's own user | iSage's containers only |
| `redis` | `redis:7.2-alpine` | `isage` | iSage's containers only |

- The containers see only `/var/www/isage.org` and `/srv/isage.org`. IORO's folders do not exist inside them.
- The PHP and web containers have a read-only system and no extra privileges. Every service has memory and CPU limits, so iSage cannot starve IORO.
- They start with the server. Docker waits for iSage's disk (`docker.service.d/isage-mount.conf`), so MySQL can never start on an empty folder.

First install, from a copy of `deploy/` on the VM:

```bash
sudo install -d -o root -g root -m 700 /srv/isage.org/deploy
sudo cp -R compose.yml php nginx /srv/isage.org/deploy/
sudo install -o root -g root -m 755 host/isage-dc host/isage-release host/isage-check /usr/local/sbin/
sudo isage-setup                # folders, passwords and .env; never overwrites
sudo install -d -m 755 /etc/systemd/system/docker.service.d
printf '[Unit]\nRequiresMountsFor=/srv/isage.org /var/www/isage.org\n' | sudo tee /etc/systemd/system/docker.service.d/isage-mount.conf
sudo systemctl daemon-reload
sudo isage-dc build app
sudo isage-dc up -d mysql redis
```

`isage-dc` is `docker compose` for iSage only. The worker, scheduler and web server start with the first release (section 4).

**Updates.** Ubuntu updates itself, IORO's packages included. A hung update check blocked this for five months, so it now has a time limit:

```bash
sudo install -d -m 755 /etc/systemd/system/apt-daily.service.d
printf '[Service]\nTimeoutStartSec=1h\n' | sudo tee /etc/systemd/system/apt-daily.service.d/timeout.conf
sudo systemctl daemon-reload
```

The containers do **not** update themselves. Do this monthly; the site is down for a few seconds:

```bash
sudo isage-dc build --pull app
sudo isage-dc --profile released pull --ignore-buildable
sudo isage-dc --profile released up -d
sudo isage-check
```

### 3.3 MySQL 8.4

The database is `isage`, and the app's user has rights on that database only. No port is open on the VM. Data is in `/srv/isage.org/mysql/data`; the passwords are in `/srv/isage.org/deploy/secrets`, which only root can open.

To run a query without typing or showing a password:

```bash
sudo docker exec -it isage-mysql-1 sh -c 'MYSQL_PWD=$(cat /run/secrets/mysql_isage) mysql -h127.0.0.1 -uisage isage'
```

### 3.4 Redis

IORO's Redis has no password and shares one process, so a prefix alone is not isolation. iSage has its own instance with a password, no port on the VM, and its data in `/srv/isage.org/redis`.

`noeviction` is deliberate: this instance also holds queued jobs, which must not be dropped.

### 3.5 `.env`

The only copy on the server is `/var/www/isage.org/shared/.env`. `isage-setup` creates it with new random values. Edit it with `sudo -u isage nano /var/www/isage.org/shared/.env`, and confirm it is still `isage:isage` and mode 640. Changes take effect after the config is cached again and the services restart:

```bash
sudo isage-dc exec -T -e HOME=/tmp app php /var/www/isage.org/current/artisan config:cache
sudo isage-dc kill -s USR2 app && sudo isage-dc --profile released restart worker scheduler
```

| Setting | Staging | Production |
|---|---|---|
| `APP_ENV` / `APP_URL` | `staging` / `https://staging.isage.org` | `production` / `https://isage.org` |
| `APP_DEBUG` | `false` | `false` |
| `LOG_LEVEL` | `debug` | `warning` |
| `MAIL_MAILER` | `log`: no real email is sent. `smtp` after SPF, DKIM and DMARC pass | `smtp`, only after SPF, DKIM and DMARC pass |
| `MAIL_HOST` / `MAIL_PORT` | `smtp.zeptomail.com` / `587` | The same |
| `MAIL_USERNAME` / `MAIL_PASSWORD` | `emailapikey` / the agent's Send Mail token | A Mail Agent and token of its own |
| Turnstile keys | Cloudflare's public test keys, which let everyone through | Real keys |
| `APP_KEY`, passwords | Its own | Its own, never copied from staging |

**Email (ZeptoMail, chosen 2026-12-26).** The sender address is set in Admin → Settings & branding and must be on the domain verified there. In Cloudflare: ZeptoMail's DKIM record, its bounce record (CNAME, DNS only) and a DMARC record at `_dmarc`. Cloudflare's MX and SPF records stay, because Email Routing needs them. Messages to reserved test addresses (`.test`, `.example`, `.invalid`, `.localhost`) are never sent.

Store the production `APP_KEY` in a password manager as well: verification evidence is encrypted with it and **cannot be recovered without it**.

### 3.6 Queue worker and scheduler

Both are containers, separate from IORO's Supervisor and cron, so neither site can restart the other's jobs. Each release restarts them.

```bash
sudo isage-dc --profile released ps
sudo isage-dc logs --tail 50 worker
```

### 3.7 Nginx and TLS

Two parts: iSage's own Nginx, running as `isage` and reachable only from the VM itself, and a small forwarding block in the main Nginx.

**iSage's own Nginx** is the `web` container, configured in `deploy/nginx/nginx.conf`. Its web root is `/var/www/isage.org/current/public`, all dotfiles are refused, and `index.php` is the only PHP file that can run. It believes `X-Real-IP` only from the VM itself.

**Certificate.** iSage uses its own Cloudflare Origin Certificate, separate from IORO's. It lives in `/etc/ssl/isage/`, on the boot disk and outside iSage's folder, on purpose: if iSage's disk failed to mount at a restart, a certificate stored there would stop the main Nginx from starting, and ioro.org with it.

1. Cloudflare dashboard → the **isage.org** zone → **SSL/TLS** → **Origin Server** → **Create Certificate**. Keep the generated key type, the hostnames `isage.org` and `*.isage.org` (this covers `www` and `staging`), and PEM format.
2. Leave that page open: Cloudflare shows the private key **only once**. Never paste it into a chat, ticket or git. (For the current certificate, valid to 2041-12-21, the key was made on the VM and only a signing request went to Cloudflare. That is safer: choose *Use my private key and CSR*.)
3. On the VM, run each command, paste the matching text, press Enter, then Ctrl-D. The key does not end up in the shell history:

```bash
sudo install -d -o root -g root -m 755 /etc/ssl/isage
sudo sh -c 'umask 022; cat > /etc/ssl/isage/origin.pem'     # paste the Origin Certificate
sudo sh -c 'umask 077; cat > /etc/ssl/isage/origin.key'     # paste the Private Key
sudo chown root:root /etc/ssl/isage/origin.pem /etc/ssl/isage/origin.key
sudo chmod 644 /etc/ssl/isage/origin.pem && sudo chmod 600 /etc/ssl/isage/origin.key
```

4. Check. The two checksums must be identical, and both `cat` commands must fail:

```bash
sudo stat -c '%a %U:%G %n' /etc/ssl/isage/*                  # 600 root:root for origin.key
sudo openssl x509 -in /etc/ssl/isage/origin.pem -noout -pubkey | sha256sum
sudo openssl pkey -in /etc/ssl/isage/origin.key -pubout | sha256sum
sudo openssl x509 -in /etc/ssl/isage/origin.pem -noout -enddate -ext subjectAltName
sudo -u www-data cat /etc/ssl/isage/origin.key               # Permission denied
sudo -u isage cat /etc/ssl/isage/origin.key                  # Permission denied
```

5. In the same zone, set **SSL/TLS → Overview** to **Full (strict)** and turn on **Edge Certificates → Always Use HTTPS**.

Only Cloudflare trusts this certificate, so every iSage DNS record must be **Proxied** (orange cloud). It does not renew itself: put the end date in your calendar. To replace it, repeat steps 1 to 4 and reload Nginx.

**Main Nginx.** Until iSage has its own block here, requests for isage.org fall through to IORO's site, so **create the block before pointing DNS at the VM**.

**Staging** uses `deploy/host/nginx-staging.isage.org.conf`, installed as `/etc/nginx/sites-available/staging.isage.org`. It already includes everything in section 3.8 and a `noindex` header.

**Production** uses `deploy/host/nginx-isage.org.conf`, with its own certificate, logs and port. Steps: `DEPLOYMENT_PRODUCTION.md`, section 5.

The main Nginx configuration from before iSage is saved in `/root/nginx-before-isage.tgz`.

### 3.8 Behind Cloudflare: real visitor addresses

Use SSL mode "Full (strict)". Without this section, every visitor appears to come from a few Cloudflare addresses, and the rate limits would block real people.

The app itself trusts no forwarded-address header. The address passes through two trusted hops only: Cloudflare to the main Nginx, then the main Nginx to the internal Nginx (which accepts `X-Real-IP` from 127.0.0.1 only).

**1.** In iSage's file only (`/etc/nginx/sites-available/isage.org`, and the staging file), add this above the `server` blocks. It recognises Cloudflare by the real connection address:

```nginx
geo $realip_remote_addr $isage_from_cloudflare {
    default 0;
    173.245.48.0/20 1;
    103.21.244.0/22 1;
    103.22.200.0/22 1;
    103.31.4.0/22 1;
    141.101.64.0/18 1;
    108.162.192.0/18 1;
    190.93.240.0/20 1;
    188.114.96.0/20 1;
    197.234.240.0/22 1;
    198.41.128.0/17 1;
    162.158.0.0/15 1;
    104.16.0.0/13 1;
    104.24.0.0/14 1;
    172.64.0.0/13 1;
    131.0.72.0/22 1;
    2400:cb00::/32 1;
    2606:4700::/32 1;
    2803:f800::/32 1;
    2405:b500::/32 1;
    2405:8100::/32 1;
    2a06:98c0::/29 1;
    2c0f:f248::/32 1;
}
```

Staging and production each define `geo` under their own name, so either file works without the other.

**2.** Inside iSage's own HTTPS `server` block, never IORO's:

```nginx
    set_real_ip_from 173.245.48.0/20;
    set_real_ip_from 103.21.244.0/22;
    set_real_ip_from 103.22.200.0/22;
    set_real_ip_from 103.31.4.0/22;
    set_real_ip_from 141.101.64.0/18;
    set_real_ip_from 108.162.192.0/18;
    set_real_ip_from 190.93.240.0/20;
    set_real_ip_from 188.114.96.0/20;
    set_real_ip_from 197.234.240.0/22;
    set_real_ip_from 198.41.128.0/17;
    set_real_ip_from 162.158.0.0/15;
    set_real_ip_from 104.16.0.0/13;
    set_real_ip_from 104.24.0.0/14;
    set_real_ip_from 172.64.0.0/13;
    set_real_ip_from 131.0.72.0/22;
    set_real_ip_from 2400:cb00::/32;
    set_real_ip_from 2606:4700::/32;
    set_real_ip_from 2803:f800::/32;
    set_real_ip_from 2405:b500::/32;
    set_real_ip_from 2405:8100::/32;
    set_real_ip_from 2a06:98c0::/29;
    set_real_ip_from 2c0f:f248::/32;
    real_ip_header CF-Connecting-IP;

    # Refuse visitors who go round Cloudflare, and so round its rate limit.
    if ($isage_from_cloudflare = 0) { return 403; }
```

The header is believed only when the connection really comes from a Cloudflare range. The ranges were read from <https://www.cloudflare.com/ips/> on 2026-12-25. Check that page every few months: a missing new range shows up as 403 errors for some visitors.

**3.** Check, then reload: `sudo nginx -t && sudo systemctl reload nginx`

**4.** Test after the first deploy (done for staging on 2026-12-25):

```bash
# Straight to the server with a forged header, from your Mac: must print 403
curl -sk -o /dev/null -w '%{http_code}\n' --resolve isage.org:443:<VM-IP> -H 'CF-Connecting-IP: 198.51.100.7' https://isage.org/verify
# Through Cloudflare, while watching the log on the VM: must show your own address (compare https://ifconfig.me)
sudo tail -f /var/log/nginx/isage/access.log
```

**5.** Pass Cloudflare's country guess to the app, for the country pre-fill at sign-up. In the same `server` block, inside `location /`:

```nginx
        proxy_set_header CF-IPCountry $http_cf_ipcountry;
```

It can be trusted because step 2 refuses connections that don't come from Cloudflare. In the Cloudflare dashboard, turn on **Network → IP Geolocation**.

**6.** Keep access logs for 30 days. Ubuntu's own Nginx rule already covers every `/var/log/nginx/*.log` file, IORO's included, and two rules for one file make logrotate report an error. So iSage's logs get their own folder. Create it before the first `nginx -t` in section 3.7, and use the same two log lines in the staging file:

```bash
sudo install -d -o root -g adm -m 751 /var/log/nginx/isage
```

The `1` in `751` lets Nginx's workers (`www-data`) reach the files by name. Without it they cannot open the new files after the nightly rotation and keep writing to yesterday's. The files stay readable by `adm` only.

```nginx
    access_log /var/log/nginx/isage/access.log;
    error_log  /var/log/nginx/isage/error.log;
```

`/etc/logrotate.d/isage-nginx`:

```
/var/log/nginx/isage/*.log {
    daily
    rotate 29
    maxage 30
    missingok
    notifempty
    compress
    delaycompress
    create 0640 www-data adm
    sharedscripts
    postrotate
        invoke-rc.d nginx rotate >/dev/null 2>&1
    endscript
}
```

Check it without changing anything: `sudo logrotate -d /etc/logrotate.d/isage-nginx`

**The internal web server logs no visitor addresses.** Its log goes to Docker, which limits it by size and not by age, so `deploy/nginx/nginx.conf` only lets failures to start through (`emerg`). To investigate a failed request, use the main Nginx log and the app's own log. `isage-check` tests this.

### 3.9 Cloudflare rate-limit rule for /verify (free plan)

The free plan allows one rate-limiting rule per zone, counting per IP over 10 seconds and blocking for 10 seconds. It is a first filter against bursts; the app's limits do the rest.

1. Cloudflare dashboard → the **isage.org** zone → **Security** → **Security rules**.
2. **Create rule** → **Rate limiting rules**. Name: `Verify lookups`.
3. Choose **Edit expression** and paste:
   `(starts_with(http.request.uri.path, "/verify")) or (http.request.uri.path eq "/api/v1/verify")`
4. **With the same characteristics:** IP.
5. **When rate exceeds:** 10 requests, period 10 seconds.
6. **Then take action:** Block, duration 10 seconds.
7. **Deploy**.
8. Test from your Mac. The first lines should be 200 and later ones 429. Counters can lag by a few seconds:
   `for i in $(seq 1 25); do curl -s -o /dev/null -w '%{http_code} ' https://isage.org/verify; done`

The DNS record must be **Proxied** (orange cloud) for the rule to apply. The rule is in iSage's zone, so ioro.org is not affected. The app also returns 429 after 30 lookups a minute, so wait a minute between tests.

### 3.10 Staging behind Cloudflare Access

> **Off since 2026-12-25, by the owner's choice, until launch preparation.** Staging is public for now. Meanwhile sign-ups are closed (Admin → Settings → Sign-ups), search engines are told not to index it, staff need two-factor sign-in, and it holds test data only. The GitHub variable `STAGING_ACCESS_EXPECTED` is `false`, so the deploy check only warns. When Access is back on, set it to `true`.

With Access on, only the owner can open `staging.isage.org`: Cloudflare asks for a one-time PIN sent by email, and a sign-in lasts 24 hours. This covers every path, including `/verify`, so a certificate's QR code from staging also leads to the login page for anyone else.

- **To let someone in:** Cloudflare Zero Trust → **Access** → the staging application → add their email address to the policy.
- **Going round it:** connections straight to the VM get 403, because the main Nginx accepts only Cloudflare's addresses (section 3.8). iSage does not check Cloudflare's signed Access token itself. That is enough for test data, but not a reason to put real member data on staging.
- **Check from outside:** `curl -sI https://staging.isage.org | grep -i location` must show a `cloudflareaccess.com` address.
- **Production must not have an Access application.** `isage.org` is public.

## 4. Each release

**Automatic, for staging.** Merge a pull request into `main`. When CI passes, GitHub Actions (`.github/workflows/deploy-staging.yml`) builds the assets and uploads the release. The server checks that the new version answers, and GitHub then checks it from outside (section 3.10). If CI fails, staging stays as it is. Database migrations run as part of the release.

- **To pause it:** set the repository variable `STAGING_DEPLOY_ENABLED` to `false`.
- **The deploy key** can only submit a release: it opens no shell and forwards no ports. Its login, `isage-deploy`, cannot read either site's `.env`. Setup steps are in `deploy/README.md`.
- **Anyone who can merge to `main` can change iSage's staging**, but not IORO.

**By hand,** from a clean checkout of `main` on the Mac, if GitHub Actions is unavailable:

```bash
npm ci && npm run build
REL=$(date -u +%Y%m%d%H%M%S)-$(git rev-parse HEAD | cut -c1-7)
COPYFILE_DISABLE=1 tar --no-xattrs --exclude='bootstrap/cache/*.php' -czf - \
  app bootstrap config database modules public resources routes artisan composer.json composer.lock |
  ssh oracle-ioro "sudo /usr/local/sbin/isage-receive $REL"
```

**What `isage-release` does:** links the shared `.env` and `storage`, installs the PHP packages, runs the migrations, caches the config, switches `current` to the new release and restarts PHP, the worker and the scheduler. If a step before the switch fails, the old release keeps running, but migrations that already ran are not undone.

**First release only:**

```bash
A="sudo isage-dc exec -T -e HOME=/tmp app php /var/www/isage.org/current/artisan"
$A db:seed --force
$A staff:grant you@example.org super_admin          # after registering that account
```

Then run the checklist in section 6, and enter the brand in Admin → Settings & branding **before the first real certificate is issued**.

**Rollback:** `sudo ls /var/www/isage.org/releases`, then `sudo isage-release <earlier release>`. Database changes are not undone.

**The database is backed up before every release.** The last 7 of these copies and the last 5 releases are kept.

**The public site** is released only by hand: `deploy/README.md`, "Production deploys".

## 5. Backups

**The scripts are ready, but not installed yet. Required before real members join.** Until then the only copies are the ones made before each deploy, which are on the same disk as the database.

| | Hourly | Nightly (02:50 UTC) |
|---|---|---|
| **Database** | Everything except lists that can be loaded or rebuilt again (ROR records, journal list, search index) | Everything |
| **Files** | – | `public` and `private_documents`: photos, logos, certificates, evidence |

- **Encrypted first:** each copy is encrypted with a public `age` key before it leaves the server. The private key is never stored on the server, so someone who breaks in cannot read old backups.
- **Checked:** an incomplete dump is not uploaded, and the size of every uploaded copy is compared.
- **Separate from IORO:** own bucket, own access key limited to that bucket, own encryption key. The tools run in a container, so nothing is installed on the shared server. The scripts name only iSage's folders.
- **Alerts:** `server:check` runs every 15 minutes in the app. It tells staff when a disk passes 80%, when the newest database copy is over 3 hours old or the file copy over 26 hours, and when background jobs fail. The admin dashboard shows the same.
- **Not in the backup:** `.env` and the server's own secrets. Keep a sealed copy in the password manager. Without the same `APP_KEY`, encrypted evidence and other encrypted fields cannot be read after a restore.

### 5.1 Set up

**Owner, first:**

1. At Backblaze B2 (approved 2026-12-27), turn on two-factor sign-in and create **two private buckets** with **Object Lock** enabled: one for nightly copies, one for hourly copies. A locked file cannot be deleted, and a bucket has one default lock period, so copies kept for different times need different buckets.
2. Set each bucket's default retention before the first upload, because it only covers files uploaded afterwards. Until it ends, a stolen key cannot delete a backup.
3. Add a custom lifecycle rule for all files to each bucket:

   | Bucket | Holds | Default lock | Hide after | Delete after hiding |
   |---|---|---|---|---|
   | Nightly | `db-full/`, `files/` | 30 days | 35 days | 1 day |
   | Hourly | `db-hourly/` | 7 days | 7 days | 1 day |

   The nightly copy is the one daily copy that is kept for 35 days. Lifecycle rules run once a day, so a copy can last a day or two longer.
4. Create one application key for each bucket, limited to that bucket, with read and write access and no expiry. Reading is needed to check each upload and for the restore test.
5. On your own computer, run `age-keygen`. Save the **private** key (`AGE-SECRET-KEY-…`) in the password manager. Only the **public** key (`age1…`) goes on the server.

**On the server,** from a copy of `deploy/`:

```bash
D=/srv/isage.org/deploy
sudo install -d -m 700 $D/backup && sudo install -m 600 backup/Dockerfile $D/backup/Dockerfile
sudo install -o root -g root -m 644 compose.yml $D/compose.yml
sudo install -d -o isage -g isage -m 700 /srv/isage.org/backups/outgoing
sudo install -o root -g root -m 700 host/isage-backup host/isage-restore-test /usr/local/sbin/
sudo install -o root -g root -m 600 /dev/null $D/secrets/backup.conf
sudo install -o isage -g isage -m 400 /dev/null $D/secrets/rclone.conf
sudo nano $D/secrets/backup.conf      # DEST=offsite:nightly-bucket, DEST_HOURLY=hourly:hourly-bucket and RECIPIENT=age1...
sudo nano $D/secrets/rclone.conf      # the two sections below
sudo isage-dc build --pull backup
sudo isage-backup full                # must end with "Backup finished"
sudo isage-backup                     # the same, for the hourly bucket
sudo isage-restore-test               # asks for the private key
sudo install -o root -g root -m 644 host/cron-isage-backup /etc/cron.d/isage-backup
sudo isage-check
```

`rclone.conf`, typed on the server and never sent to anyone:

```ini
[offsite]
type = b2
account = <keyID of the nightly bucket's key>
key = <its applicationKey>

[hourly]
type = b2
account = <keyID of the hourly bucket's key>
key = <its applicationKey>
```

Backups are encrypted on the server before they are uploaded. The setup is finished only when `isage-restore-test` has passed with a real copy from the bucket.

Then set `BACKUPS_EXPECTED=true` in iSage's `.env` and release again. The new `compose.yml` also gives MySQL's slow query log a fixed name, which restarts MySQL at the next `isage-dc up`: do it at a quiet time.

### 5.2 Restore

**Test it before launch, and once a month:** `sudo isage-restore-test`. It downloads the newest nightly copy, restores it into a temporary MySQL without a network, compares row counts with the live database and files with the live ones, and removes everything again. The live database is only read. It cannot run by itself, because it needs the private key.

**After losing the server:** set up a new one with section 3, put back the saved `.env`, download and decrypt the newest copies with `rclone copy` and `age -d -i <key file>`, load the database, and unpack the files into `shared/storage/app`. After an hourly copy, also run `ror:sync`, `journals:sync` and `search:rebuild`. Rehearsed on a Mac on 2026-12-26 with made-up data; not yet on the server.

### 5.3 Logs

| Log | Limit |
|---|---|
| Containers | 3 files of 10 MB each |
| iSage's application log | 14 days |
| Main Nginx, iSage's site | 30 days |
| MySQL slow queries | Emptied by the nightly backup when over 20 MB |
| MySQL binary log | 3 days |

## 6. Isolation checklist

**Run it after any server change:** `sudo isage-check`. It only reads, and it prints no secrets. Every line must say `ok`; if one says `FAIL`, stop and fix it before the site is used. The script is `deploy/host/isage-check`. All 43 checks passed on 2026-12-25.

It tests that:

1. **Secrets:** iSage's `.env`, cached config, passwords and TLS key cannot be read by `www-data`, `nobody` or `ubuntu`, and have the right owner and mode.
2. **Containers:** each runs as `isage` (MySQL as its own user), none is privileged and none can see IORO's folders.
3. **Network:** MySQL and Redis have no port on the VM, the internal web server answers only locally, and Redis needs its password.
4. **Web:** `/.env`, `/.git/config` and parent paths are refused, and the main Nginx has no iSage file path.
5. **Separation:** `isage` cannot read or enter IORO's folder, and iSage's scripts never name it.
6. **Both sites work:** plain `php` is still 8.3, and ioro.org and iSage answer.

This checklist looks at both sites, so it is run by hand. It is not part of the release script, scheduled jobs or backups.

## 7. What sharing a VM still means

Isolation protects data and credentials. It does not remove these:

- An outage, reboot, kernel problem or reclaimed instance takes both sites down.
- Anyone with `ubuntu`/sudo access can reach both, whatever the file modes. IORO's deploys log in as `ubuntu`, which has sudo, so that login key could reach iSage. Limit who holds it, and consider a separate IORO deploy user without general sudo.
- Both sites share one IP address and its reputation. Send email through a provider, never from the VM.
- The sites must still not share data, accounts, credentials or mail senders (PRD 1.2).

**Moving out later:** copy a database dump, `shared/storage` and `.env` to a new VM, run section 3 there, then change DNS. Nothing in the application depends on the shared host.
