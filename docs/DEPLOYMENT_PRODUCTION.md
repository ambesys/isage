# iSage's public site: setup

**Status (2026-12-27): prepared, not installed.** Owner's decision: `isage.org` runs next to staging on the same server and shares nothing with it. Every step on the server needs the owner's approval. `DEPLOYMENT_SHARED_VM.md` explains the parts; this file is the order of work.

## What is separate

| | Staging | Public site |
|---|---|---|
| Address | `staging.isage.org` | `isage.org` |
| Linux user | `isage` | `isage-live` |
| Folders | `/var/www/isage.org`, `/srv/isage.org` | `/var/www/isage-live`, `/srv/isage-live` |
| Disk | 15 GB file on the boot disk | The new 50 GB volume |
| Containers, including MySQL and Redis | `isage-…` | `isage-live-…`, on their own networks |
| Database and database user | `isage` | `isage_live` |
| Redis prefix and queue | `isage-` in its own Redis | `isage-live-` in its own Redis |
| `.env`, `APP_KEY`, passwords, TLS key | Its own | Its own (`/etc/ssl/isage-live`) |
| E-mail | Its own ZeptoMail agent | Its own ZeptoMail agent |
| Off-server backups | Optional | Required: no release without them |
| Deploys | Automatic after a merge | Only when the owner starts one |
| Deploy login and key | `isage-deploy` | `isage-live-deploy` |

- **Folder name:** the first plan had one folder name, `isage.org`. Staging already uses it, so the public site uses `isage-live`. Inside the containers both appear as `/var/www/isage.org`, so the web server and PHP files are the same.
- **Shared on purpose:** the scripts in `/usr/local/sbin`. `isage-<command>` works on staging, and `isage-live <command>` on the public site. All names are in one table, `/usr/local/lib/isage-site.sh`.

## 1. Before the server (owner)

1. In the Oracle console, create a **50 GB** block volume and attach it to the VM. Do not format it. Check first that boot and block volumes together stay within the free 200 GB.
2. Create the public site's own two backup buckets, their access keys and an `age` key: `DEPLOYMENT_SHARED_VM.md` section 5.1. Nothing is shared with staging.
3. In Cloudflare, create a second **Origin Certificate** for `isage.org` and `*.isage.org`, a real **Turnstile** widget for `isage.org`, and switch off Web Analytics.
4. In ZeptoMail, create a second Mail Agent for the public site.

Do not add DNS records for `isage.org` and `www` yet. That is the last step.

## 2. Disk

Take a boot volume backup first. Find the new disk with `lsblk -o NAME,SIZE,FSTYPE,MOUNTPOINTS`: 50 GB, no file system, not mounted. **Formatting the wrong disk destroys it**, so compare the size twice.

```bash
DISK=/dev/sdX                                             # the new, empty 50 GB disk
test -z "$(lsblk -no FSTYPE $DISK | tr -d ' \n')" && echo "empty: ok"
sudo cp -p /etc/fstab /root/fstab-before-isage-live
sudo mkfs.ext4 -L isage-live $DISK                        # asks before it replaces an existing file system
sudo mkdir -p /srv/isage-live /var/www/isage-live
sudo chattr +i /srv/isage-live /var/www/isage-live        # nothing can be written here if it is not mounted
echo "UUID=$(sudo blkid -s UUID -o value $DISK) /srv/isage-live ext4 defaults,nofail,_netdev 0 2" | sudo tee -a /etc/fstab
sudo systemctl daemon-reload && sudo mount /srv/isage-live
sudo mkdir -p /srv/isage-live/www
echo '/srv/isage-live/www /var/www/isage-live none bind,nofail,x-systemd.requires-mounts-for=/srv/isage-live 0 0' | sudo tee -a /etc/fstab
sudo systemctl daemon-reload && sudo mount /var/www/isage-live
sudo findmnt --verify | tail -3; df -h /srv/isage-live /var/www/isage-live
```

After a restart, Docker must wait for this disk. It only waits, so a problem with this disk never stops staging:

```bash
printf '[Unit]\nAfter=%s %s\n' "$(systemd-escape -p --suffix=mount /srv/isage-live)" "$(systemd-escape -p --suffix=mount /var/www/isage-live)" |
  sudo tee /etc/systemd/system/docker.service.d/isage-live-mount.conf
sudo systemctl daemon-reload
```

If the disk is missing, the public site's containers refuse to start instead of starting with empty folders.

## 3. User, folders and scripts

```bash
sudo adduser --system --group --home /var/www/isage-live --shell /usr/sbin/nologin isage-live
sudo chown isage-live:isage-live /var/www/isage-live && sudo chmod 750 /var/www/isage-live
sudo -u isage-live mkdir -p /var/www/isage-live/{releases,shared/storage/{app/{public,private,private_documents},framework/{cache/data,sessions,views},logs}}
sudo chmod 700 /var/www/isage-live/shared/storage
```

From a copy of `deploy/`. The scripts replace the ones staging uses, so keep the old ones and check staging straight afterwards:

```bash
sudo tar -czpf /root/isage-scripts-before-live.tgz /usr/local/sbin/isage-* /srv/isage.org/deploy/compose.yml /srv/isage.org/deploy/nginx
sudo install -d -m 755 /usr/local/lib
sudo install -o root -g root -m 644 host/isage-site.sh /usr/local/lib/isage-site.sh
sudo install -o root -g root -m 755 host/isage-{dc,live,release,receive,check,setup} /usr/local/sbin/
sudo install -o root -g root -m 700 host/isage-{backup,restore-test} /usr/local/sbin/
sudo install -o root -g root -m 644 compose.yml /srv/isage.org/deploy/compose.yml
sudo install -o root -g root -m 644 nginx/nginx.conf /srv/isage.org/deploy/nginx/nginx.conf
sudo isage-dc --profile released config --quiet && echo "staging: ok"
sudo isage-dc --profile released up -d && sudo isage-dc --profile released restart web && sudo isage-check
```

Then the public site's own copy and secrets:

```bash
D=/srv/isage-live/deploy
sudo install -d -m 700 $D $D/php $D/nginx $D/backup
sudo install -m 644 compose.yml $D/; sudo install -m 644 php/* $D/php/; sudo install -m 644 nginx/nginx.conf $D/nginx/; sudo install -m 600 backup/Dockerfile $D/backup/
sudo isage-live setup                                     # prints no secrets, never overwrites one
sudo isage-live dc --profile released config --quiet && echo ok
```

Fill in the rest with `sudo -u isage-live nano /var/www/isage-live/shared/.env`: the ZeptoMail token, the Turnstile keys and, once ClamAV runs, `CLAMAV_ADDRESS`. **Save the `APP_KEY` in the password manager.** Without it, encrypted evidence cannot be read after a restore.

## 4. Backups

```bash
D=/srv/isage-live/deploy
sudo install -d -o root -g root -m 700 /srv/isage-live/backups
sudo install -d -o isage-live -g isage-live -m 700 /srv/isage-live/backups/outgoing
sudo install -o root -g root -m 600 /dev/null $D/secrets/backup.conf
sudo install -o isage-live -g isage-live -m 400 /dev/null $D/secrets/rclone.conf
sudo nano $D/secrets/backup.conf                          # DEST=offsite:nightly-bucket, DEST_HOURLY=hourly:hourly-bucket and RECIPIENT=age1...
sudo nano $D/secrets/rclone.conf                          # the [offsite] and [hourly] sections
sudo install -o root -g root -m 644 host/cron-isage-live-backup /etc/cron.d/isage-live-backup
```

The first scheduled runs fail until the first release exists. `isage-live release` refuses to start without these three files. After the first release it makes a full copy, and before every later one it makes a new off-server copy of the database.

## 5. Web server

```bash
sudo install -d -o root -g root -m 755 /etc/ssl/isage-live
sudo install -o root -g root -m 600 /dev/null /etc/ssl/isage-live/origin.key
sudo install -o root -g root -m 644 /dev/null /etc/ssl/isage-live/origin.pem
sudo nano /etc/ssl/isage-live/origin.pem; sudo nano /etc/ssl/isage-live/origin.key
sudo install -d -o root -g adm -m 751 /var/log/nginx/isage-live
sudo install -o root -g root -m 644 host/logrotate-isage-nginx /etc/logrotate.d/isage-nginx
sudo install -o root -g root -m 644 host/nginx-isage.org.conf /etc/nginx/sites-available/isage.org
sudo ln -s /etc/nginx/sites-available/isage.org /etc/nginx/sites-enabled/isage.org
sudo nginx -t && sudo systemctl reload nginx
curl -s -o /dev/null -w '%{http_code}\n' https://ioro.org     # still 200
```

To undo: `sudo rm /etc/nginx/sites-enabled/isage.org && sudo nginx -t && sudo systemctl reload nginx`.

## 6. Start, and the first release

```bash
sudo isage-live dc build --pull app backup
sudo isage-live dc up -d mysql redis app
```

Set up the deploy login as in `deploy/README.md`, "Production deploys". Start **Deploy production** on GitHub. Its last check, from outside, fails this first time because the address does not exist yet. Then, on the server:

```bash
A="sudo isage-live dc exec -T -e HOME=/tmp app php /var/www/isage.org/current/artisan"
$A db:seed --force
$A tinker --execute='settings()->set(["registration.open" => false]);'
$A ror:sync; $A journals:sync; $A search:rebuild
sudo isage-live check
sudo isage-check
sudo isage-live restore-test                              # asks for the private age key
```

## 7. Open the address, then launch

1. Add the **proxied** DNS records for `isage.org` and `www`. The site can now be reached. Sign-ups are closed and search engines are told to stay away.
2. Open sign-ups on the server, register the owner's account, close sign-ups again, and give the account its role: `$A staff:grant <address> super_admin`. Set up two-step sign-in.
3. Enter the brand, the formal name and the pages. Nothing is copied from staging.
4. Work through **Admin → Dashboard → Before launch**.
5. Launch: open sign-ups first, and allow search engines last.

`isage.org` must not get a Cloudflare Access application. Staging should have one before launch.

## Memory

Measured on 2026-12-27: 12 GB in total, about 9.4 GB available with staging running. The public site needs roughly 1.5 GB, and its virus scanner 1.3 GB, for a moment up to 2.4 GB. Run the scanner for the public site only. Measure again before each step.
