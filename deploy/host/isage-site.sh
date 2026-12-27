# Folders and names of iSage's two sites. Sourced by every isage-* script; installed as /usr/local/lib/isage-site.sh.
# Without ISAGE_SITE a script works on staging. "isage-live <command>" is the only way to work on the public site.
# Nothing in the two rows may be the same.
case "${ISAGE_SITE:-staging}" in
  staging) SITE_PROJECT=isage;      SITE_USER=isage;      SITE_WWW=/var/www/isage.org;  SITE_DATA=/srv/isage.org
           SITE_HOST=staging.isage.org; SITE_PORT=8081; SITE_NET=172.30.81; SITE_DB=isage;      SITE_TLS=/etc/ssl/isage ;;
  live)    SITE_PROJECT=isage-live; SITE_USER=isage-live; SITE_WWW=/var/www/isage-live; SITE_DATA=/srv/isage-live
           SITE_HOST=isage.org;         SITE_PORT=8082; SITE_NET=172.30.82; SITE_DB=isage_live; SITE_TLS=/etc/ssl/isage-live ;;
  *) echo "unknown site: $ISAGE_SITE" >&2; exit 2 ;;
esac
export SITE_PROJECT SITE_USER SITE_WWW SITE_DATA SITE_HOST SITE_PORT SITE_NET SITE_DB SITE_TLS
# Inside the containers both sites use this path. Each container sees only its own site's folder there.
SITE_INSIDE=/var/www/isage.org
