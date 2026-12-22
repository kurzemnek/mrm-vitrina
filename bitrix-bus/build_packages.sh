#!/usr/bin/env bash
set -euo pipefail

BASE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MODULE_ID="kurzemnek.mrmvitrina"
VERSION="1.0.0"
SRC_DIR="${BASE_DIR}/${MODULE_ID}"
DIST_DIR="${BASE_DIR}/dist"
STAGE_UTF8="${DIST_DIR}/_stage_utf8"
STAGE_CP1251="${DIST_DIR}/_stage_cp1251"

rm -rf "${STAGE_UTF8}" "${STAGE_CP1251}"
mkdir -p "${DIST_DIR}"
mkdir -p "${STAGE_UTF8}/.last_version/${MODULE_ID}"
mkdir -p "${STAGE_CP1251}/.last_version/${MODULE_ID}"

cp -a "${SRC_DIR}/." "${STAGE_UTF8}/.last_version/${MODULE_ID}/"
cp -a "${SRC_DIR}/." "${STAGE_CP1251}/.last_version/${MODULE_ID}/"

while IFS= read -r -d '' lang_file; do
    tmp_file="${lang_file}.cp1251"
    iconv -f UTF-8 -t WINDOWS-1251 "${lang_file}" > "${tmp_file}"
    mv "${tmp_file}" "${lang_file}"
done < <(find "${STAGE_CP1251}/.last_version/${MODULE_ID}/lang/ru" -type f -name "*.php" -print0)

find "${STAGE_UTF8}" "${STAGE_CP1251}" -type d -exec chmod 755 {} +
find "${STAGE_UTF8}" "${STAGE_CP1251}" -type f -exec chmod 644 {} +

UTF8_ARCHIVE="${DIST_DIR}/.last_version.tar.gz"
CP1251_ARCHIVE="${DIST_DIR}/${MODULE_ID}-${VERSION}-cp1251.last_version.tar.gz"

rm -f "${UTF8_ARCHIVE}" "${CP1251_ARCHIVE}"

tar --owner=0 --group=0 -czf "${UTF8_ARCHIVE}" -C "${STAGE_UTF8}" .last_version
tar --owner=0 --group=0 -czf "${CP1251_ARCHIVE}" -C "${STAGE_CP1251}" .last_version

if [[ "${KEEP_STAGE:-0}" != "1" ]]; then
    rm -rf "${STAGE_UTF8}" "${STAGE_CP1251}"
fi

echo "Built UTF-8 archive:  ${UTF8_ARCHIVE}"
echo "Built CP1251 archive: ${CP1251_ARCHIVE}"
