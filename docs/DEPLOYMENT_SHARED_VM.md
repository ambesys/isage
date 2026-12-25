# Deploying iSage on the shared Oracle VM

Amends D11 (2026-12-24): iSage runs on the same Oracle Cloud Always Free VM as ioro.org, isolated from it. The general release, monitoring and recovery rules in `DEPLOYMENT_GUIDE.md` still apply; where they differ, this file wins.

**Status: written from a read-only check of the VM. No step below has been run there yet.** Run them in order and stop at any check that fails.

## 1. Headroom (measured 2026-12-24)

Always Free A1 allowance: 2 OCPU and 12 GB in total per tenancy. The VM already uses all of it, so iSage has to fit inside this VM; a second free A1 VM is not possible.

| Resource | Total | In use now | Free for iSage |
|---|---|---|---|
| CPU | 2 cores (ARM64) | about 1.4% (average of the previous day) | ample |
| RAM | 11.6 GB | 1.3 GB | 10.4 GB available |
| Swap | 2 GB | almost none | — |
| Disk | 45 GB | 16 GB | 29 GB (iSage gets its own disk, step 3.0) |

Budget at full load:

| iSage component | Limit |
|---|---|
| MySQL 8.4 (container; 1 GB buffer pool) | 2.0 GB |
| PHP 8.4 FPM, 8 workers at about 80 MB | 0.65 GB |
| 2 queue workers at up to 256 MB | 0.5 GB |
| Redis (own instance) | 0.25 GB |
| Scheduler | 0.1 GB |
| **Total** | **3.5 GB** |

If IORO's PHP pool also fills up (12 workers, about 0.7 GB more than now), roughly 6 GB is still free. **Verdict: it fits.** CPU is the tighter limit under load because the two sites share 2 cores, so run the launch load test while watching ioro.org.

Review the sizing if available RAM stays under 3 GB, CPU stays above 60%, or the disk passes 75%. Adding Meilisearch is also a trigger. The free block storage allowance is 200 GB per tenancy, so there may be room to grow at no cost; step 3.0 shows how to check.

**Idle reclaim:** Oracle may reclaim an *Always Free* instance when, over 7 days, 95th-percentile CPU, network use and (on A1) memory are all under 20%. CPU and memory on this VM are well under that. Check the account type in the OCI console, and keep off-site backups working from day one.

## 2. What is on the VM, and what must not change

- Ubuntu 24.04 ARM64, Nginx, PHP **8.3** (IORO), one Redis on 6379 (IORO), Supervisor (IORO workers), Docker (installed, no containers). There is no local MySQL server; IORO's docs describe a managed HeatWave database.
- Nginx and IORO's PHP both run as `www-data`. **Anything `www-data` can read, IORO's code can read.** iSage must never run as `www-data`.

Traps found:

| Trap | Consequence | Handling |
|---|---|---|
| `php` is in *auto* mode in `update-alternatives` | Installing 8.4 would switch IORO's workers and scripts to 8.4 | Pin it to 8.3 **before** installing (step 3.2) |
| PHP 8.4 comes from a third-party PPA that also ships 8.3 | A routine `apt upgrade` could replace IORO's PHP 8.3 | APT pinning and a dry run (step 3.2) |
| `cache:clear` empties the **whole Redis database**, ignoring the key prefix | One site could wipe the other's cache, sessions or queue | iSage gets its own Redis instance as well as a prefix (step 3.4) |
| IORO's `.env`, its copies, its cached config and many private uploads are readable by every user | Any new Linux user, including iSage's, could read IORO's secrets | Close IORO's folder first (section 2.1) |
| `config:cache` writes every secret to `bootstrap/cache/config.php` | `www-data` could read iSage's keys | `/var/www/isage.org` is closed to `www-data`, and that folder is mode 700 (step 4) |
| A PHP socket that `www-data` can open | IORO's code could run PHP as `isage` | Socket is open to `isage` only; iSage has its own internal Nginx (step 3.7) |

### 2.1 IORO permissions: audit, fix and rollback

Audited read-only on 2026-12-24. Nothing was changed.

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
5. iSage's release script, cron jobs and backups never read or write IORO's paths, and IORO's scripts never touch iSage's. IORO's deploy scripts, cron and Supervisor config were checked on 2026-12-24: they use only their own folders.
6. The folder name is `isage.org` everywhere. Services and the Linux user are called `isage`.

Section 6 tests these rules after the first deploy.

**Why iSage has its own internal Nginx:** the main Nginx and IORO's PHP are the same user. If the main Nginx could open iSage's files or PHP socket, so could IORO's code, and through the socket it could run PHP as `isage` and read the `.env` despite its file mode. The main Nginx therefore only forwards web requests to iSage's own Nginx, which runs as `isage`.

## 3. One-time setup

Run as `ubuntu`. Take a boot volume backup in the OCI console first.

### 3.0 Separate disk

On the shared boot disk, a full iSage log or upload folder could stop ioro.org, and the reverse. Give iSage its own disk.

**First check the free storage limit.** Always Free covers 200 GB in the home region, counting *all* boot and block volumes in the tenancy together, plus five volume backups. This VM's boot volume is 47 GB. Adding 50 GB makes 97 GB, so everything else in the tenancy must total **103 GB or less**.

In the OCI console:

1. Select your **home region** at the top right. Free storage applies only there.
2. Open **Storage → Block Storage → Boot Volumes**. Go through every compartment, including the root one, and every availability domain. Add up the sizes. Include volumes not attached to anything: deleting a VM can leave its boot volume behind.
3. Do the same under **Block Volumes**.
4. Check **Boot Volume Backups** and **Block Volume Backups**: no more than five in total, including the one taken before this setup.
5. Cross-check under **Governance & Administration → Limits, Quotas and Usage**, service *Block Volume*.
6. Boot total + block total + 50 must be **200 or less**. If not, stop. Do not delete a volume to make room until you know what is on it.

Or from the Mac with the OCI CLI (read-only; needs `jq`). Set `T` to the tenancy OCID shown on the console's *Tenancy details* page, and check that the CLI profile belongs to the tenancy that runs ioro.org:

```bash
T=ocid1.tenancy.oc1..REPLACE_ME
{ echo "$T"; oci iam compartment list --compartment-id "$T" --compartment-id-in-subtree true --all | jq -r '.data[] | select(."lifecycle-state"=="ACTIVE") | .id'; } |
while read -r C; do
  oci bv boot-volume list --compartment-id "$C" --all </dev/null
  oci bv volume      list --compartment-id "$C" --all </dev/null
done | jq -rs '[.[].data[]? | select(."lifecycle-state" != "TERMINATED")]
  | (.[] | "\(."size-in-gbs") GB  \(."lifecycle-state")  \(."display-name")"),
    "TOTAL now: \(map(."size-in-gbs") | add // 0) GB, with iSage: \((map(."size-in-gbs") | add // 0) + 50) GB (limit 200)"'
```

If any command prints an error, the total is incomplete; use the console instead.

**Then create the volume:** 50 GB (the minimum), in the VM's availability domain, *Balanced* performance, no cross-region replication. Attach it to the VM as *paravirtualized* and find the new, empty disk:

```bash
lsblk -f          # the new disk has no FSTYPE and no MOUNTPOINTS; it must NOT be sda
```

`mkfs` erases the disk it is given. Replace `sdX` only after checking the name and size above.

```bash
DISK=/dev/sdX
sudo mkfs.ext4 -L isage "$DISK"
sudo mkdir -p /srv/isage.org /var/www/isage.org
sudo chattr +i /srv/isage.org /var/www/isage.org   # nothing can be written here if the disk is not mounted
echo 'LABEL=isage /srv/isage.org ext4 defaults,_netdev,nofail 0 2' | sudo tee -a /etc/fstab
sudo mount /srv/isage.org
sudo mkdir -p /srv/isage.org/www /srv/isage.org/mysql /srv/isage.org/redis
echo '/srv/isage.org/www /var/www/isage.org none bind,nofail,x-systemd.requires-mounts-for=/srv/isage.org 0 0' | sudo tee -a /etc/fstab
sudo systemctl daemon-reload && sudo mount /var/www/isage.org
df -h /srv/isage.org /var/www/isage.org     # both must show the new disk
```

The site is at `/var/www/isage.org`; its database and Redis files are on the same iSage disk but outside the web folder.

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

### 3.2 PHP 8.4 next to 8.3

```bash
sudo update-alternatives --set php /usr/bin/php8.3     # freeze IORO's PHP first
sudo add-apt-repository ppa:ondrej/php

sudo tee /etc/apt/preferences.d/isage-php >/dev/null <<'PIN'
Package: *
Pin: release o=LP-PPA-ondrej-php
Pin-Priority: 100

Package: php8.4* php-common
Pin: release o=LP-PPA-ondrej-php
Pin-Priority: 500
PIN
sudo apt update

PKGS="php8.4-fpm php8.4-cli php8.4-mysql php8.4-redis php8.4-mbstring php8.4-xml php8.4-gd php8.4-intl php8.4-zip php8.4-bcmath php8.4-curl"
sudo apt-get install -s $PKGS | grep '^Inst' 
```

**Check:** the list must contain no `php8.3` package. `php-common` is shared and will be upgraded. If anything from 8.3 appears, or `apt` reports unmet dependencies, stop and resolve that first.

```bash
sudo apt-get install $PKGS
php -v                                   # must still say 8.3
sudo systemctl is-active php8.3-fpm php8.4-fpm
curl -sI https://ioro.org | head -1
sudo mv /etc/php/8.4/fpm/pool.d/www.conf /etc/php/8.4/fpm/pool.d/www.conf.disabled
```

`unattended-upgrades` covers only Ubuntu's own packages, so PHP 8.4 security updates need a manual `sudo apt upgrade` each month. Check the list for 8.3 packages each time.

`/etc/php/8.4/fpm/pool.d/isage.conf`:

```ini
[isage]
user = isage
group = isage
listen = /run/php/isage.sock
listen.owner = isage
listen.group = isage
listen.mode = 0600
pm = dynamic
pm.max_children = 8
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
pm.max_requests = 500
php_admin_value[open_basedir] = /var/www/isage.org/:/run/redis-isage/:/tmp/
php_admin_value[memory_limit] = 256M
php_admin_value[upload_max_filesize] = 10M
php_admin_value[post_max_size] = 12M
php_admin_flag[expose_php] = off
```

Cap the whole service so it cannot starve IORO, with `sudo systemctl edit php8.4-fpm`:

```ini
[Service]
MemoryMax=1500M
CPUWeight=80
InaccessiblePaths=-/var/www/ioro -/var/www/ioro-pyapp
```

`InaccessiblePaths` hides IORO's folders from iSage's PHP completely.

Then `sudo php-fpm8.4 -t && sudo systemctl restart php8.4-fpm`.

### 3.3 MySQL 8.4

Ubuntu packages MySQL 8.0, not 8.4, so use the official ARM64 container image. It listens on localhost only.

```bash
sudo install -d -m 700 /srv/isage.org/mysql /srv/isage.org/mysql/data
openssl rand -base64 32 | sudo tee /srv/isage.org/mysql/root_password >/dev/null
sudo chmod 600 /srv/isage.org/mysql/root_password
```

`/srv/isage.org/mysql/compose.yml`:

```yaml
services:
  mysql:
    image: mysql:8.4
    container_name: isage-mysql
    restart: unless-stopped
    ports: ["127.0.0.1:3306:3306"]
    mem_limit: 2g
    environment:
      MYSQL_ROOT_PASSWORD_FILE: /run/secrets/root_password
    secrets: [root_password]
    volumes: ["/srv/isage.org/mysql/data:/var/lib/mysql"]
    command: >-
      --innodb-buffer-pool-size=1G
      --max-connections=60
      --binlog-expire-logs-seconds=259200
      --slow-query-log=1 --long-query-time=1
secrets:
  root_password:
    file: ./root_password
```

```bash
cd /srv/isage.org/mysql && sudo docker compose up -d
sudo docker exec -it isage-mysql mysql -uroot -p     # enter the generated root password
```

```sql
CREATE DATABASE isage CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'isage'@'%' IDENTIFIED BY 'choose-a-long-password';
GRANT ALL PRIVILEGES ON isage.* TO 'isage'@'%';
```

The user has rights on `isage` only. `%` is needed because connections arrive through Docker's network; the port is not reachable from outside the VM.

### 3.4 Redis

IORO's Redis has no password and shares one process, so a prefix alone is not isolation. Run a second instance on a private socket.

`/etc/redis/isage.conf`:

```conf
port 0
unixsocket /run/redis-isage/redis.sock
unixsocketperm 700
dir /srv/isage.org/redis
appendonly yes
maxmemory 256mb
maxmemory-policy noeviction
```

`/etc/systemd/system/redis-isage.service`:

```ini
[Unit]
Description=Redis for iSage
After=network.target
RequiresMountsFor=/srv/isage.org

[Service]
User=isage
Group=isage
RuntimeDirectory=redis-isage
RuntimeDirectoryMode=0700
ExecStart=/usr/bin/redis-server /etc/redis/isage.conf
Restart=always
MemoryMax=400M

[Install]
WantedBy=multi-user.target
```

```bash
sudo chown isage:isage /srv/isage.org/redis && sudo chmod 700 /srv/isage.org/redis
sudo chown root:isage /etc/redis/isage.conf && sudo chmod 640 /etc/redis/isage.conf
sudo systemctl daemon-reload && sudo systemctl enable --now redis-isage
sudo -u isage redis-cli -s /run/redis-isage/redis.sock ping     # PONG
```

`noeviction` is deliberate: this instance also holds queued jobs, which must not be dropped.

### 3.5 `.env`

The only copy on the server is `/var/www/isage.org/shared/.env`. Edit it with `sudo -u isage nano /var/www/isage.org/shared/.env`, then confirm it is still `isage:isage` and mode 640. Start from `.env.example`. Production values that differ:

```ini
APP_NAME=isage
APP_ENV=production
APP_DEBUG=false
APP_URL=https://isage.org
APP_KEY=                 # generate in step 4; never reuse another site's key
LOG_STACK=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=isage
DB_USERNAME=isage
DB_PASSWORD=

REDIS_CLIENT=phpredis
REDIS_HOST=/run/redis-isage/redis.sock
REDIS_PORT=0
REDIS_PREFIX=isage-
CACHE_PREFIX=isage-cache-
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=redis
REDIS_QUEUE_RETRY_AFTER=180
```

Mail, Turnstile and other keys also go here. Store `APP_KEY` in a password manager as well: verification evidence is encrypted with it and **cannot be recovered without it**.

### 3.6 Queue workers and scheduler

Use systemd rather than IORO's Supervisor, so neither site can restart the other's workers.

`/etc/systemd/system/isage-worker@.service`:

```ini
[Unit]
Description=iSage queue worker %i
After=redis-isage.service docker.service

[Service]
User=isage
Group=isage
WorkingDirectory=/var/www/isage.org/current
ExecStart=/usr/bin/php8.4 artisan queue:work redis --sleep=3 --tries=3 --timeout=120 --max-time=3600 --memory=256
Restart=always
RestartSec=5
MemoryMax=400M
CPUWeight=50
InaccessiblePaths=-/var/www/ioro -/var/www/ioro-pyapp

[Install]
WantedBy=multi-user.target
```

`/etc/cron.d/isage`:

```cron
* * * * * isage cd /var/www/isage.org/current && /usr/bin/php8.4 artisan schedule:run >/dev/null 2>&1
```

Always call `php8.4` by its full name; plain `php` is IORO's 8.3.

### 3.7 Nginx and TLS

Two parts: iSage's own Nginx, running as `isage` on localhost only, and a small forwarding block in the main Nginx.

**iSage's own Nginx.** `/etc/nginx-isage/nginx.conf`:

```nginx
worker_processes 1;
pid /run/isage-web/nginx.pid;
error_log /var/www/isage.org/shared/storage/logs/nginx-error.log warn;

events { worker_connections 512; }

http {
    include /etc/nginx/mime.types;
    default_type application/octet-stream;
    sendfile on;
    server_tokens off;
    access_log off;                                  # the main Nginx keeps the access log
    client_max_body_size 12m;

    client_body_temp_path /run/isage-web/body;
    proxy_temp_path       /run/isage-web/proxy;
    fastcgi_temp_path     /run/isage-web/fastcgi;
    uwsgi_temp_path       /run/isage-web/uwsgi;
    scgi_temp_path        /run/isage-web/scgi;

    server {
        listen 127.0.0.1:8081;
        server_name isage.org;
        root /var/www/isage.org/current/public;
        index index.php;

        set_real_ip_from 127.0.0.1;
        real_ip_header X-Real-IP;

        location ~ /\. { deny all; }                 # first, so it wins over the rules below

        location / { try_files $uri $uri/ /index.php?$query_string; }
        location = /index.php {
            include /etc/nginx/fastcgi_params;
            fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
            fastcgi_param DOCUMENT_ROOT $realpath_root;
            fastcgi_param HTTPS on;                  # TLS ends at the main Nginx
            fastcgi_param SERVER_PORT 443;
            fastcgi_pass unix:/run/php/isage.sock;
        }
        location ~ \.php$ { return 404; }
    }
}
```

`/etc/systemd/system/isage-web.service`:

```ini
[Unit]
Description=iSage internal web server
After=network.target php8.4-fpm.service
RequiresMountsFor=/var/www/isage.org

[Service]
User=isage
Group=isage
RuntimeDirectory=isage-web
RuntimeDirectoryMode=0700
ExecStart=/usr/sbin/nginx -c /etc/nginx-isage/nginx.conf -g "daemon off;"
ExecReload=/bin/kill -HUP $MAINPID
Restart=always
MemoryMax=200M
InaccessiblePaths=-/var/www/ioro -/var/www/ioro-pyapp

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload && sudo systemctl enable --now isage-web
systemctl is-active isage-web            # active
sudo ss -ltnp | grep 8081                # 127.0.0.1 only
```

**Certificate.** iSage uses its own Cloudflare Origin Certificate, separate from IORO's. It lives in `/etc/ssl/isage/`, on the boot disk and outside iSage's folder, on purpose: if iSage's disk failed to mount at a restart, a certificate stored there would stop the main Nginx from starting, and ioro.org with it.

1. Cloudflare dashboard → the **isage.org** zone → **SSL/TLS** → **Origin Server** → **Create Certificate**. Keep the generated key type, the hostnames `isage.org` and `*.isage.org` (this covers `www` and `staging`), and PEM format.
2. Leave that page open: Cloudflare shows the private key **only once**. Never paste it into a chat, ticket or git.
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

Create `/etc/nginx/sites-available/isage.org`. There is no `root` here on purpose: the main Nginx never opens iSage's files. For staging, use a separate file with `staging.isage.org` in place of `isage.org` and no `www` block.

```nginx
server {
    listen 80;
    server_name isage.org www.isage.org;
    location ~ /\. { deny all; }
    location / { return 301 https://isage.org$request_uri; }
}

server {
    listen 443 ssl;
    server_name www.isage.org;
    ssl_certificate     /etc/ssl/isage/origin.pem;
    ssl_certificate_key /etc/ssl/isage/origin.key;
    ssl_protocols       TLSv1.2 TLSv1.3;
    return 301 https://isage.org$request_uri;
}

server {
    listen 443 ssl;
    server_name isage.org;
    client_max_body_size 12m;
    access_log /var/log/nginx/isage.access.log;
    error_log  /var/log/nginx/isage.error.log;

    ssl_certificate     /etc/ssl/isage/origin.pem;
    ssl_certificate_key /etc/ssl/isage/origin.key;
    ssl_protocols       TLSv1.2 TLSv1.3;

    location ~ /\. { deny all; }
    location / {
        proxy_pass http://127.0.0.1:8081;
        proxy_set_header Host isage.org;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $remote_addr;
        proxy_set_header X-Forwarded-Proto https;
        proxy_read_timeout 60s;
    }
}
```

Add the visitor-address lines from section 3.8 to this file, then enable it:

```bash
sudo ln -s /etc/nginx/sites-available/isage.org /etc/nginx/sites-enabled/isage.org
sudo nginx -t && sudo systemctl reload nginx
curl -s -o /dev/null -w '%{http_code}\n' https://ioro.org    # still 200
```

Only now add the **Proxied** DNS records for isage.org and www.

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

If staging and production are both enabled, define `geo` in one of the two files only.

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

**4.** Test after the first deploy:

```bash
# Straight to the server with a forged header, from your Mac: must print 403
curl -sk -o /dev/null -w '%{http_code}\n' --resolve isage.org:443:<VM-IP> -H 'CF-Connecting-IP: 198.51.100.7' https://isage.org/verify
# Through Cloudflare, while watching the log on the VM: must show your own address (compare https://ifconfig.me)
sudo tail -f /var/log/nginx/isage.access.log
```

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

## 4. Each release

On the Mac, from a clean, tested commit. The code is also kept in the private repository `github.com/ambesys/isage`. Assets are built on the Mac, so the VM needs no Node and no repository access.

```bash
composer check && npm ci && npm run build
REL=$(date -u +%Y%m%d%H%M%S); OUT=$(mktemp -d)
git push origin HEAD
git archive HEAD | tar -x -C "$OUT"
cp -R public/build "$OUT/public/"
rsync -az --rsync-path="sudo -u isage rsync" "$OUT/" oracle-ioro:/var/www/isage.org/releases/$REL/
echo $REL
```

On the VM, save this once as `/usr/local/sbin/isage-release` (mode 755, owned by root), then run `sudo isage-release <REL>`.

```bash
#!/usr/bin/env bash
set -euo pipefail
R=/var/www/isage.org/releases/${1:?release name}
S=/var/www/isage.org/shared
as() { sudo -u isage -H "$@"; }
[ "$(stat -c '%U:%G %a' $S/.env)" = "isage:isage 640" ] || { echo ".env must be isage:isage, mode 640"; exit 1; }
cd "$R"

as rm -rf storage
as ln -s $S/storage storage
as ln -s $S/.env .env
as mkdir -p bootstrap/cache
as chmod 700 bootstrap/cache                 # cached config contains secrets
as php8.4 /usr/local/bin/composer install --no-dev -o --no-interaction
as php8.4 artisan storage:link
grep -q '^APP_KEY=base64:' $S/.env || { echo "Set APP_KEY in $S/.env first: sudo -u isage php8.4 $R/artisan key:generate --show"; exit 1; }
as php8.4 artisan migrate --force
for c in config route view event; do as php8.4 artisan $c:cache; done

as ln -sfn "$R" /var/www/isage.org/current.new
as mv -T /var/www/isage.org/current.new /var/www/isage.org/current
systemctl reload php8.4-fpm
as php8.4 artisan queue:restart
curl -fsS -o /dev/null https://isage.org/up && echo "Released $1"
```

First release only, after the script succeeds:

```bash
A=/var/www/isage.org/current/artisan
sudo -u isage php8.4 $A db:seed --force
sudo systemctl daemon-reload && sudo systemctl enable --now isage-worker@1 isage-worker@2
sudo -u isage php8.4 $A staff:grant you@example.org super_admin   # after registering that account
```

Then run the checklist in section 6 **before announcing or using the site**, and enter the brand in Admin → Settings & branding.

**Rollback:** point `current` at the previous release the same way, reload `php8.4-fpm` and run `queue:restart`. Keep the last five releases.

## 5. Backups

Separate from IORO's: own bucket, own access key limited to that bucket, own encryption key. Use a bucket in another region or provider. Oracle's free Object Storage allowance is 10–20 GB depending on account type, shared across the tenancy.

`/usr/local/sbin/isage-backup` (root, mode 700). It needs `age` and `rclone`, which are not on the VM yet: `sudo apt-get install age rclone`, then set up the bucket with `sudo rclone config`. Keep the private `age` key **off** the VM.

```bash
#!/usr/bin/env bash
set -euo pipefail
umask 077
T=$(date -u +%Y%m%dT%H%M%SZ); W=$(mktemp -d); trap 'rm -rf "$W"' EXIT
AGE_KEY=age1...            # public key only
DEST=isage-backup:isage-backups

docker exec isage-mysql sh -c 'MYSQL_PWD=$(cat /run/secrets/root_password) mysqldump -uroot --single-transaction --routines --triggers --set-gtid-purged=OFF isage' \
  | gzip | age -r "$AGE_KEY" > "$W/db-$T.sql.gz.age"
rclone copy "$W/db-$T.sql.gz.age" "$DEST/db/"

if [ "${1:-}" = full ]; then
  tar -C /var/www/isage.org/shared/storage/app -cz public private_documents | age -r "$AGE_KEY" > "$W/files-$T.tgz.age"
  rclone copy "$W/files-$T.tgz.age" "$DEST/files/"
fi
```

`/etc/cron.d/isage-backup`:

```cron
20 * * * * root /usr/local/sbin/isage-backup
50 2 * * * root /usr/local/sbin/isage-backup full
```

- Hourly database dumps meet the 1-hour RPO while the database is small. Move to binlog shipping when a dump takes more than a few minutes.
- Set a bucket lifecycle rule to delete objects after 35 days, and alert when the newest object is over 2 hours old.
- The backup reads only iSage's database and `/var/www/isage.org/shared/storage/app`. It never touches IORO's paths.
- `.env` is not in the backup. Keep a sealed copy in the password manager.
- Before launch, and monthly after that, restore into a scratch database and open an encrypted evidence file with the saved `APP_KEY`.

## 6. Isolation checklist

**Required after the first deploy**, and again after any server change. Save as `/usr/local/sbin/isage-check` (root, mode 755) and run `sudo isage-check`. It only reads. Every line must say `ok`; if one says `FAIL`, stop and fix it before the site is used.

```bash
#!/usr/bin/env bash
# Checks iSage/IORO isolation. Prints no secret values.
I=/var/www/isage.org
IORO_USER=www-data          # the user IORO's PHP runs as
fails=0
yes() { local d=$1; shift; if "$@" >/dev/null 2>&1; then echo "ok    $d"; else echo "FAIL  $d"; fails=$((fails+1)); fi; }
no()  { local d=$1; shift; if "$@" >/dev/null 2>&1; then echo "FAIL  $d"; fails=$((fails+1)); else echo "ok    $d"; fi; }
code() { curl -s -o /dev/null -w '%{http_code}' "$1"; }

# 1. The .env file
yes ".env is isage:isage, mode 640"          test "$(stat -c '%U:%G %a' $I/shared/.env)" = "isage:isage 640"
yes "release .env links to the shared one"   test "$(readlink -f $I/current/.env)" = "$(readlink -f $I/shared/.env)"
yes "isage can read its .env"                sudo -u isage cat $I/shared/.env
yes "isage group has no other members"       test -z "$(getent group isage | cut -d: -f4)"
yes "TLS key is root:root, mode 600"         test "$(stat -c '%U:%G %a' /etc/ssl/isage/origin.key)" = "root:root 600"
for u in $IORO_USER nobody ubuntu; do
  no "$u cannot read .env"                   sudo -u $u cat $I/shared/.env
  no "$u cannot read the cached config"      sudo -u $u cat $I/current/bootstrap/cache/config.php
  no "$u cannot list the iSage folder"       sudo -u $u ls $I
  no "$u cannot read the TLS key"            sudo -u $u cat /etc/ssl/isage/origin.key
done

# 2. Processes, sockets and services
yes "PHP pool runs as isage"                 pgrep -u isage -f 'php-fpm: pool isage'
no  "no iSage PHP pool under another user"   sh -c "ps -eo user:20,args | grep 'php-fpm: pool isage' | grep -v grep | grep -v '^isage '"
yes "internal web server runs as isage"      pgrep -u isage nginx
no  "$IORO_USER cannot open the PHP socket"  sudo -u $IORO_USER test -w /run/php/isage.sock
no  "$IORO_USER cannot use iSage's Redis"    sh -c "sudo -u $IORO_USER redis-cli -s /run/redis-isage/redis.sock ping | grep PONG"
no  "MySQL is not public"                    sh -c "ss -ltn | grep ':3306 ' | grep -v '127.0.0.1:3306'"
no  "internal web server is not public"      sh -c "ss -ltn | grep ':8081 ' | grep -v '127.0.0.1:8081'"

# 3. The web
for f in .env .git/config .htaccess; do
  yes "https://isage.org/$f is denied"       test "$(code https://isage.org/$f)" = 403
done
no  "no .env content through a parent path"  sh -c "curl -s --path-as-is https://isage.org/../.env | grep APP_KEY"
yes "web root is current/public"             grep -qE "^\s*root $I/current/public;" /etc/nginx-isage/nginx.conf
no  "main Nginx has no iSage file path"      grep -q "$I" /etc/nginx/sites-enabled/isage.org

# 4. Scripts and jobs keep to their own side
no  "iSage scripts and jobs never name IORO" grep -l ioro /usr/local/sbin/isage-release /usr/local/sbin/isage-backup /etc/cron.d/isage /etc/cron.d/isage-backup
no  "IORO jobs and scripts never name iSage" sh -c "{ cat /etc/supervisor/conf.d/ioro.conf /var/www/ioro/scripts/deploy.sh /var/www/ioro-pyapp/scripts/deploy.sh; crontab -u ubuntu -l; crontab -u $IORO_USER -l; } 2>/dev/null | grep isage"
no  "isage cannot read IORO's .env"          sudo -u isage cat /var/www/ioro/.env
no  "isage cannot enter IORO's folder"       sudo -u isage ls /var/www/ioro
no  "no iSage .env copy in IORO's folders"   sh -c "find /var/www/ioro /var/www/ioro-pyapp -maxdepth 4 -name '.env*' -exec grep -l 'isage' {} + | grep ."

# 5. Both sites still work
yes "php is still 8.3 for IORO"              sh -c "php -v | grep -q '^PHP 8.3'"
yes "ioro.org answers"                       curl -fsS -o /dev/null https://ioro.org
yes "isage.org answers"                      curl -fsS -o /dev/null https://isage.org/up

echo; [ $fails -eq 0 ] && echo "All checks passed." || { echo "$fails check(s) failed."; exit 1; }
```

This checklist looks at both sites, so it is run by hand. It is not part of the release script, cron or backups.

## 7. What sharing a VM still means

Isolation protects data and credentials. It does not remove these:

- An outage, reboot, kernel problem or reclaimed instance takes both sites down.
- Anyone with `ubuntu`/sudo access can reach both, whatever the file modes. IORO's deploys log in as `ubuntu`, which has sudo, so that login key could reach iSage. Limit who holds it, and consider a separate IORO deploy user without general sudo.
- Both sites share one IP address and its reputation. Send email through a provider, never from the VM.
- The sites must still not share data, accounts, credentials or mail senders (PRD 1.2).

**Moving out later:** copy the database dump, `shared/storage` and `.env` to a new VM, run section 3 there, then change DNS. Nothing in the application depends on the shared host.
