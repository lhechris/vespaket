#!/usr/bin/env bash
set -euo pipefail

# === PARAMÈTRES ===
USER_HOME="${HOME}"
BUILD_DIR="${USER_HOME}/builds/vespaket"
RELEASES_BUILD="${BUILD_DIR}/releases"

WEB_ROOT="/var/www/vespaket"

REPO="git@github.com:lhechris/vespaket.git"

TS=$(date +"%Y-%m-%d-%H%M%S")
NEW_BUILD="${RELEASES_BUILD}/${TS}"

function build () {

    echo "=== Build dans ${NEW_BUILD}"
    mkdir -p "${NEW_BUILD}"
    echo ">>> Récupération du code"
    cd ${NEW_BUILD}
    git clone "${REPO}" .
    #git checkout "${BRANCH_OR_TAG}"
    #WORK_DIR="${USER_HOME}/workspace/basket"
    #cp -r ${WORK_DIR}/* ${NEW_BUILD}

    echo ">>> Installation Composer"
    composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

    echo ">>> Installation js"
    cd ${NEW_BUILD}
    npm install --silent
    npm run build

}

# === COPIE VERS /var/www ===
function copy_site_vers_www () {
    local destination="$1"
    echo "=== Copie vers ${destination}"
    sudo mkdir -p "${destination}"
    sudo cp -r ${NEW_BUILD}/app ${destination}
    sudo cp -r ${NEW_BUILD}/bootstrap ${destination}
    sudo cp -r ${NEW_BUILD}/artisan ${destination}
    sudo cp -r ${NEW_BUILD}/config ${destination}
    sudo cp -r ${NEW_BUILD}/database ${destination}
    #sudo cp -r ${NEW_BUILD}/lang ${destination}
    sudo cp -r ${NEW_BUILD}/public ${destination}
    sudo cp -r ${NEW_BUILD}/resources ${destination}
    sudo cp -r ${NEW_BUILD}/routes ${destination}
    sudo cp -r ${NEW_BUILD}/storage ${destination}
    sudo cp -r ${NEW_BUILD}/vendor ${destination}
    sudo cp -r ${NEW_BUILD}/composer.* ${destination}
    sudo cp -r ${NEW_BUILD}/scripts/ ${destination}
    sudo rm -rf ${destination}/scripts/tests
}


# === SYMLINK des éléments partagés ===
function cree_symlink () {
    echo "=== Symlink shared ==="
    local dirwww="$1"
    local dirdst="$2"

    sudo rm -f "${dirwww}/database/database.sqlite"
    sudo ln -s "${dirdst}/database.sqlite" "${dirwww}/database/database.sqlite"

    sudo rm -rf "${dirwww}/storage/app/public"
    sudo ln -s "${dirdst}/app/public" "${dirwww}/storage/app/public"

    sudo rm -rf "${dirwww}/storage/app/csv"
    sudo ln -s "${dirdst}/app/csv" "${dirwww}/storage/app/csv"

    sudo rm -rf "${dirwww}/storage/app/templates"
    sudo ln -s "${dirdst}/app/templates" "${dirwww}/storage/app/templates"

    sudo rm -f "${dirwww}/.env"
    sudo ln -s "${dirdst}/.env" "${dirwww}/.env"

    #sudo rm -rf "${dirwww}/database/seeders"
    #sudo ln -s "${dirdst}/seeders" "${dirwww}/database/seeders"
}

# === PERMISSIONS ===
function permissions() {
    local dirwww="$1"
    echo "=== Permissions ==="
    sudo chown -R www-data:www-data "${dirwww}"
    sudo chmod -R 755 "${dirwww}"
    #sudo chown www-data:www-data "${SHARED}/database.db"
    #sudo chmod 664 "${SHARED}/database.db"
}

function init_laravel() {
    echo ">>> Optimisation laraval"
    local dirwww="$1"

    cd "${dirwww}"
    sudo -u www-data touch storage/logs/laravel.log
    sudo -u www-data php artisan down || true
    sudo -u www-data php artisan migrate || true
    sudo -u www-data php artisan storage:link
    sudo -u www-data php artisan optimize:clear
    sudo -u www-data php artisan optimize
    sudo -u www-data php artisan up || true

    cd -
}

function install_site () {
    local wwwdir="$1"
    local datadir="$2"
    local atomicname="$3"

    sudo mkdir -p "${datadir}/uploads"
    copy_site_vers_www "${wwwdir}"
    cree_symlink "${wwwdir}" "${datadir}"
    permissions "${wwwdir}"
    init_laravel "${wwwdir}"

    sudo -u www-data mkdir -p "${datadir}/uploads"

    # === Activation atomique ===
    echo "=== Activation de la nouvelle release ==="
    sudo ln -sfn "${wwwdir}" "${WEB_ROOT}/${atomicname}"
}


build
install_site "${WEB_ROOT}/${TS}" "${WEB_ROOT}/data" "site"
install_site "${WEB_ROOT}/${TS}-demo" "${WEB_ROOT}/data-demo" "demo"


# === Reload services ===
#echo "=== Reload PHP-FPM & apache ==="
#sudo systemctl reload "${PHP_FPM_SERVICE}"
#sudo systemctl reload "${WEB_SERVICE}"

echo "=== Déploiement terminé ==="
echo "Release active : ${TS}"
