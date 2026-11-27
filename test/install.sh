#!/usr/bin/env bash
# Banc de test jetable d'InboxInsight (voir compose.yaml). Base de test seulement : « inboxinsight_test », en mémoire.
#   test/install.sh        monte le banc, installe Dolibarr, active les modules, crée les données de test
#   test/install.sh down   supprime le banc
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
if docker compose version >/dev/null 2>&1; then DC=(docker compose); else DC=(docker-compose); fi
DC+=(-f "$HERE/compose.yaml")

if [ "${1:-}" = "down" ]; then
    "${DC[@]}" down -v
    exit 0
fi

ADMIN_LOGIN=admin
ADMIN_PASSWORD=inboxinsight-test
MAIN_URL="http://localhost:8097"
DATA_DIR=/var/www/documents

web() { "${DC[@]}" exec -T web "$@"; }
step() { printf '\n==> %s\n' "$*"; }

install_step() {
    local name="$1"; shift
    local code
    code="$(web curl -sS -o "/tmp/install-$name.html" -w '%{http_code}' -H 'Host: localhost' "http://127.0.0.1/install/$name.php" "$@")"
    if [ "$code" != "200" ]; then
        echo "install/$name.php a répondu $code (voir /tmp/install-$name.html dans le conteneur web)" >&2
        exit 1
    fi
}

step "Conteneurs"
"${DC[@]}" up -d

step "Attente du serveur web"
for attempt in $(seq 1 60); do
    if web curl -fsS -o /dev/null -H 'Host: localhost' http://127.0.0.1/robots.txt 2>/dev/null; then break; fi
    [ "$attempt" = 60 ] && { echo "Le conteneur web ne répond pas" >&2; exit 1; }
    sleep 2
done

if web test -f "$DATA_DIR/install.lock"; then
    step "Dolibarr déjà installé"
else
    step "Installation de Dolibarr"
    web sh -c "mkdir -p $DATA_DIR && chown -R www-data:www-data $DATA_DIR /var/www/html/conf"
    install_step check -G --data-urlencode testget=ok --data-urlencode selectlang=fr_FR
    install_step step1 --data-urlencode testpost=ok --data-urlencode action=set --data-urlencode selectlang=fr_FR \
        --data-urlencode main_dir=/var/www/html --data-urlencode "main_data_dir=$DATA_DIR" --data-urlencode "main_url=$MAIN_URL" \
        --data-urlencode db_type=mysqli --data-urlencode db_host=db --data-urlencode db_port=3306 \
        --data-urlencode db_name=inboxinsight_test --data-urlencode db_prefix=llx_ \
        --data-urlencode db_user=dolibarr --data-urlencode db_pass=dolibarr
    web grep -q "dolibarr_main_db_name='inboxinsight_test'" /var/www/html/conf/conf.php || { echo "step1 n'a pas écrit conf/conf.php" >&2; exit 1; }
    install_step step2 --data-urlencode testpost=ok --data-urlencode action=set --data-urlencode selectlang=fr_FR
    install_step step4 --data-urlencode testpost=ok --data-urlencode selectlang=fr_FR
    install_step step5 --data-urlencode testpost=ok --data-urlencode action=set --data-urlencode selectlang=fr_FR \
        --data-urlencode "login=$ADMIN_LOGIN" --data-urlencode "pass=$ADMIN_PASSWORD" --data-urlencode "pass_verif=$ADMIN_PASSWORD" \
        --data-urlencode installlock=1
    web test -f "$DATA_DIR/install.lock" || { echo "step5 n'a pas créé install.lock" >&2; exit 1; }
fi

step "Modules et données de test"
"${DC[@]}" exec -T -u www-data web php /var/www/html/custom/inboxinsight/test/seed.php

step "Prêt : $MAIN_URL ($ADMIN_LOGIN / $ADMIN_PASSWORD), Inbox : $MAIN_URL/custom/inbox/index.php"
