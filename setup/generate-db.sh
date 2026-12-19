#!/usr/bin/env bash
#
# Builds the aowow DB from an AzerothCore DB and dumps it into aowow_db.sql.zip (repo root).
# Defaults match acore-docker (https://github.com/azerothcore/acore-docker) on 127.0.0.1:63306.
# Every setting below can be overridden from the environment.
#
# Needs: php >= 8.4 with the extensions listed in .github/README.md, composer, mysql client, wget, unzip, zip

set -euo pipefail

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-63306}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-password}"
AOWOW_DB="${AOWOW_DB:-tmp_aowow}"
WORLD_DB="${WORLD_DB:-acore_world}"
AUTH_DB="${AUTH_DB:-acore_auth}"
CHARACTERS_DB="${CHARACTERS_DB:-acore_characters}"
CLIENT_DATA_VERSION="${CLIENT_DATA_VERSION:-v20.0}"
# folder with the client DBC files; downloaded from wowgaming/client-data when empty
DBC_DIR="${DBC_DIR:-}"
# 3.3.5 has no map data for most classic and TBC instances (Karazhan, Stratholme, ...). This replaces
# WorldMapArea.dbc and DungeonMap.dbc with the client-data v20.0 ones plus the 4.3.4 rows for those maps
# (the only 3.3.5 row changed is the unused DungeonMap row 28), and adds their floor names for img-maps.
# Set DBC_OVERRIDES=0 to build with the plain files, e.g. when DBC_DIR has custom rows in those two DBCs.
DBC_OVERRIDES="${DBC_OVERRIDES:-1}"
DBC_OVERRIDES_URL="https://github.com/wowgaming/client-data/releases/download/aowow-dbc-overrides-v1/aowow-dbc-overrides.zip"
DBC_OVERRIDES_SHA256="bd03a8c322a7aa8e88739aa584872d29e6aa4358d47ad8d658eac59651b15ebf"
# filegen scripts that work with DBC files only (no extracted images or sounds)
BUILD_SCRIPTS="${BUILD_SCRIPTS:-demo,enchants,gems,globaljs,glyphs,itemscaling,itemsets,pets,profiler,realmmenu,realms,robots,searchbox,searchplugin,spellscaling,statistics,talentcalc,tooltips,weightpresets}"
DUMP="${DUMP:-1}"
# set to 1 to replace an existing config/config.php
OVERWRITE_CONFIG="${OVERWRITE_CONFIG:-0}"

cd "$(dirname "$0")/.."

sql() { mysql -u "$DB_USER" -p"$DB_PASS" -h "$DB_HOST" -P "$DB_PORT" "$@"; }

# fetched before anything is reset, so a failed download leaves config and $AOWOW_DB as they were
if [ "$DBC_OVERRIDES" = "1" ]; then
    if ! wget -q "$DBC_OVERRIDES_URL" -O aowow-dbc-overrides.zip ||
       ! echo "$DBC_OVERRIDES_SHA256  aowow-dbc-overrides.zip" | sha256sum -c --quiet -; then
        echo "Could not get $DBC_OVERRIDES_URL (download failed or checksum mismatch). Set DBC_OVERRIDES=0 to build without it." >&2
        exit 1
    fi
    rm -rf aowow-dbc-overrides
    unzip -q aowow-dbc-overrides.zip -d aowow-dbc-overrides
fi

composer install --no-dev --no-interaction --no-progress

if [ -f config/config.php ] && [ "$OVERWRITE_CONFIG" != "1" ]; then
    echo "config/config.php exists; this script replaces it and rebuilds $AOWOW_DB. Set OVERWRITE_CONFIG=1 to go on." >&2
    exit 1
fi

mkdir -p config
cat > config/config.php <<EOF
<?php

if (!defined('AOWOW_REVISION'))
    die('illegal access');

\$AoWoWconf['aowow'] = ['host' => '$DB_HOST:$DB_PORT', 'user' => '$DB_USER', 'pass' => '$DB_PASS', 'db' => '$AOWOW_DB', 'prefix' => 'aowow_'];
\$AoWoWconf['world'] = ['host' => '$DB_HOST:$DB_PORT', 'user' => '$DB_USER', 'pass' => '$DB_PASS', 'db' => '$WORLD_DB', 'prefix' => ''];
\$AoWoWconf['auth']  = ['host' => '$DB_HOST:$DB_PORT', 'user' => '$DB_USER', 'pass' => '$DB_PASS', 'db' => '$AUTH_DB', 'prefix' => ''];
\$AoWoWconf['characters']['1'] = ['host' => '$DB_HOST:$DB_PORT', 'user' => '$DB_USER', 'pass' => '$DB_PASS', 'db' => '$CHARACTERS_DB', 'prefix' => ''];

?>
EOF

sql -e "DROP DATABASE IF EXISTS \`$AOWOW_DB\`; CREATE DATABASE \`$AOWOW_DB\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
for f in setup/sql/01-db_structure.sql setup/sql/02-db_initial_data.sql setup/sql/03-db_initial_articles.sql; do
    sql --default-character-set=utf8mb4 "$AOWOW_DB" < "$f"
done

mkdir -p setup/mpqdata/enus/DBFilesClient setup/mpqdata/enus/Interface/FrameXML
if [ -z "$DBC_DIR" ]; then
    wget -q "https://github.com/wowgaming/client-data/releases/download/$CLIENT_DATA_VERSION/Data.zip" -O client-data.zip
    unzip -q -o client-data.zip "dbc/*" -d client-data
    DBC_DIR=client-data/dbc
fi
cp "$DBC_DIR"/*.dbc setup/mpqdata/enus/DBFilesClient/
# GlobalStrings.lua is part of the client interface files, not of client-data
wget -q https://raw.githubusercontent.com/wowgaming/3.3.5-interface-files/refs/heads/main/GlobalStrings.lua -O setup/mpqdata/enus/Interface/FrameXML/GlobalStrings.lua

if [ "$DBC_OVERRIDES" = "1" ]; then
    cp aowow-dbc-overrides/*.dbc setup/mpqdata/enus/DBFilesClient/
    cat aowow-dbc-overrides/floor-strings-434.lua >> setup/mpqdata/enus/Interface/FrameXML/GlobalStrings.lua
fi

sql -e "SET GLOBAL range_optimizer_max_mem_size = 0;"
sql "$AOWOW_DB" -e "UPDATE aowow_config SET \`value\` = '3' WHERE \`key\` = 'log_level'; UPDATE aowow_config SET \`value\` = '1' WHERE \`key\` = 'locales';"

# same order as php aowow --setup: updates come last and re-run the sql/build scripts they schedule
php aowow --sql
php aowow --build="$BUILD_SCRIPTS"
php aowow --update

sql "$AOWOW_DB" -e "UPDATE aowow_config SET \`value\` = '0' WHERE \`key\` IN ('log_level', 'maintenance');"

if [ "$DUMP" = "1" ]; then
    mysqldump -u "$DB_USER" -p"$DB_PASS" -h "$DB_HOST" -P "$DB_PORT" "$AOWOW_DB" --ignore-table="$AOWOW_DB.aowow_config" > aowow_update.sql
    mysqldump -u "$DB_USER" -p"$DB_PASS" -h "$DB_HOST" -P "$DB_PORT" "$WORLD_DB" > acore_world.sql
    zip -q aowow_db.sql.zip aowow_update.sql acore_world.sql
fi
