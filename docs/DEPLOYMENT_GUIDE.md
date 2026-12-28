# Deployment Guide

> **Launch hosting (D11, amended 2026-12-24):** iSage shares one Always Free VM with ioro.org. Setup, releases and backups are described in the owner's private operations notes, which are not in the repository (moved 2026-12-28). This guide covers the general topology, a move to a dedicated VM, and the recovery targets.

## 3. Deployment topology

### 3.1 Launch (modest VPS, e.g. Oracle Cloud Ampere A1, 2–4 OCPU / 12–24 GB, Ubuntu 24.04 LTS)

```mermaid
flowchart TB
  U[Users] --> CF[Cloudflare<br/>DNS, TLS, WAF, CDN, Turnstile]
  CF --> VM
  subgraph VM[Single VM - iSage services isolated from any other site]
    NG[Nginx] --> FPM[PHP 8.4-FPM]
    FPM --> MY[(MySQL 8.4)]
    FPM --> RD[(Redis)]
    SUP[Supervisor: queue workers / Horizon] --> MY & RD
    CRON[cron: schedule:run every minute]
  end
  FPM & SUP --> OBJ[(Object storage: OCI / R2<br/>public_media + private_documents)]
  MY -- nightly dump + binlog --> BK[(Off-site backup bucket,<br/>different region/provider)]
  SUP --> MAIL[Email provider API]
```

Scale path: (1) move MySQL to a managed DB or a second VM; (2) add Meilisearch on its own small VM; (3) a second app VM behind a load balancer (sessions/cache already in Redis, files already in object storage, so the app is stateless).

### 3.2 Server setup checklist (documented step-by-step in `DEPLOYMENT_GUIDE.md` during Phase 1)

1. OS hardening: non-root deploy user, SSH keys only, `ufw` allow 22 (restricted IPs)/80/443. **Oracle Cloud:** open ports in *both* the VCN security list and iptables/ufw (a common OCI gotcha). `unattended-upgrades`, fail2ban.
2. Packages: Nginx, PHP 8.4-FPM (+ intl, mbstring, gd, mysql, redis, zip, bcmath, opcache), MySQL 8.4 LTS, Redis 7+, Supervisor, Composer, Node 22 (build only or build in CI).
3. MySQL: dedicated DB + app user (least privilege, no `SUPER`). Separate audit grant. `innodb_buffer_pool_size` ≈ 40–50% RAM. Slow query log on (1s).
4. PHP-FPM: `pm = dynamic` sized to RAM. OPcache + JIT off (no benefit for web). `expose_php=Off`. Upload limits aligned with validation.
5. Nginx: HTTP→HTTPS, gzip/brotli, static caching, `client_max_body_size 12m`, block dotfiles, real IP from Cloudflare, Cloudflare Origin Certificate with SSL mode Full (strict).
6. Queue: Horizon (if Redis) or `queue:work` via Supervisor, queues `high,default,imports,low`, `--max-time=3600`, restart on deploy.
7. Scheduler: `* * * * * php artisan schedule:run`. Jobs: sitemaps, indexability sweep, evidence purge, claim expiry, ROR dump refresh, analytics rollups, backups, prune logs.
8. Logs: Laravel `daily` channel, 14 days. logrotate for Nginx/PHP. Errors to a self-hosted or hosted tracker (Sentry-compatible, DSN in env).
9. Monitoring: `/up` health route (DB, Redis, queue heartbeat, disk, last backup age) → external uptime monitor. Pulse for slow queries/jobs. Alert on failed jobs > N.

### 3.3 Release process

- Git → CI (Pint, Larastan, Pest incl. MySQL 8.4 service, `composer audit`, `npm audit`, `npm run build`) → tagged release.
- Zero-downtime deploy with atomic symlink releases (Deployer, or a simple script): `releases/{ts}` → `composer install --no-dev -o` → assets from CI artifact → `php artisan migrate --force` (migrations must be backward-compatible: expand → deploy → contract) → `config:cache route:cache view:cache event:cache` → switch `current` symlink → `php-fpm reload` → `queue:restart`.
- **Rollback:** switch the symlink to the previous release + `queue:restart`. DB rollbacks are avoided by expand/contract. For destructive migrations, take a pre-deploy DB snapshot.
- Environments: local / staging (separate VM or same VM with a separate DB + `noindex` + Cloudflare Access) / production. Separate `.env` per environment. Staging uses the ORCID sandbox.

### 3.4 Backups & recovery

| What | How | Frequency | Retention |
|---|---|---|---|
| MySQL | `mysqldump --single-transaction` (or XtraBackup later) → encrypted → object storage outside the server, and a weekly encrypted copy on the owner's computer | nightly, and before every production release | 35 days |
| Object storage | bucket versioning + replication to second provider/region | continuous | 35 days |
| Config/secrets | sealed copy in password manager | on change | — |
| **Restore test** | automated monthly restore into a scratch DB + row-count checks (PRD acceptance: "backups can be restored") | monthly | — |

Targets at launch: RPO ≤ 24 hours, RTO ≤ 4 hours. Hourly copies with a second provider are on the backlog and would bring the RPO to 1 hour.
