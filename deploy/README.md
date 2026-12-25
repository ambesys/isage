# iSage server setup

These files run staging at https://staging.isage.org on the shared Oracle VM. Staging is behind Cloudflare Access: only the owner can open it, with a one-time PIN sent by email. Everything of iSage's runs in containers, so nothing here changes the PHP, Redis or packages that the other site on the VM uses.

No secrets are in this folder. `setup.sh` creates them on the server, in `/srv/isage.org/deploy/secrets` and `/var/www/isage.org/shared/.env`.

## Files

| File | On the server |
|---|---|
| `compose.yml`, `php/`, `nginx/`, `setup.sh` | `/srv/isage.org/deploy/` (root, mode 700) |
| `host/isage-dc` | `/usr/local/sbin/isage-dc`: Docker Compose for iSage |
| `host/isage-release` | `/usr/local/sbin/isage-release`: activate an uploaded release |
| `host/isage-check` | `/usr/local/sbin/isage-check`: isolation checks, read-only |
| `host/isage-receive` | `/usr/local/sbin/isage-receive`: entry point for automatic deploys |
| `host/nginx-staging.isage.org.conf` | `/etc/nginx/sites-available/staging.isage.org` |
| `host/logrotate-isage-nginx` | `/etc/logrotate.d/isage-nginx` |

## Everyday commands

```bash
sudo isage-dc --profile released ps               # what is running
sudo isage-dc logs --tail 50 app                  # logs of one service
sudo isage-check                                  # after any server change
sudo isage-dc exec -T -e HOME=/tmp app php /var/www/isage.org/current/artisan about
```

**Monthly security update** of PHP, MySQL, Redis and the internal web server:

```bash
sudo isage-dc build --pull app
sudo isage-dc --profile released pull --ignore-buildable
sudo isage-dc --profile released up -d
sudo isage-check
```

**Roll back** to an earlier release (database changes are not undone):

```bash
ls /var/www/isage.org/releases                    # as root
sudo isage-release <earlier release name>
```

## Automatic deploys

**Health check:** `isage-release` checks on the server that the new version answers, and the deploy fails if it does not. GitHub then checks from outside that Cloudflare Access is in front, and fails if staging is open to everyone. No Access token is needed. The outside check cannot see past the login page, so it does not test the path from Cloudflare to the server.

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
