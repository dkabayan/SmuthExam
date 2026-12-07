#!/usr/bin/env bash
set -euo pipefail

# Installer CLI plugin quizaccess_smuthexam untuk Moodle (AlmaLinux / RHEL / Ubuntu / Debian)
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_SRC="$SCRIPT_DIR/mod/quiz/accessrule/smuthexam"

if [[ ! -f "$PLUGIN_SRC/version.php" ]]; then
  echo "ERROR: Folder plugin tidak ditemukan di $PLUGIN_SRC" >&2
  exit 1
fi

# 1. Deteksi direktori Moodle
MOODLE_DIR="${1:-}"
if [[ -z "$MOODLE_DIR" ]]; then
  CONFIG_FILE="$(find /var/www /home /opt /srv -maxdepth 4 -name "config.php" 2>/dev/null \
    | xargs -r grep -l "CFG->wwwroot" 2>/dev/null | head -n1 || true)"
  if [[ -n "$CONFIG_FILE" ]]; then
    MOODLE_DIR="$(dirname "$CONFIG_FILE")"
  fi
fi

if [[ -z "$MOODLE_DIR" || ! -f "$MOODLE_DIR/version.php" ]]; then
  echo "ERROR: Direktori Moodle tidak ditemukan. Jalankan: sudo $0 /path/ke/moodle" >&2
  exit 1
fi

# 2. Deteksi web user
WEB_USER="${2:-}"
if [[ -z "$WEB_USER" ]]; then
  WEB_USER="$(ps aux | grep -E 'php-fpm|httpd|apache2|nginx' | grep -v root | head -n1 | awk '{print $1}' || true)"
  WEB_USER="${WEB_USER:-apache}"
fi

TARGET_DIR="$MOODLE_DIR/mod/quiz/accessrule/smuthexam"
echo "Moodle   : $MOODLE_DIR"
echo "Web user : $WEB_USER"
echo "Target   : $TARGET_DIR"

# 3. Salin file plugin (backup versi lama jika ada)
if [[ -d "$TARGET_DIR" ]]; then
  BACKUP_DIR="/tmp/smuthexam.bak.$(date +%Y%m%d%H%M%S)"
  echo "Backup plugin lama -> $BACKUP_DIR"
  sudo mv "$TARGET_DIR" "$BACKUP_DIR"
fi

sudo mkdir -p "$TARGET_DIR"
sudo cp -r "$PLUGIN_SRC/." "$TARGET_DIR/"
sudo chown -R "$WEB_USER:$WEB_USER" "$TARGET_DIR"
sudo find "$TARGET_DIR" -type d -exec chmod 755 {} +
sudo find "$TARGET_DIR" -type f -exec chmod 644 {} +

# 4. SELinux context (AlmaLinux / RHEL)
if command -v restorecon >/dev/null 2>&1; then
  sudo restorecon -Rv "$TARGET_DIR" >/dev/null
fi

# 5. Jalankan Moodle CLI upgrade
sudo -u "$WEB_USER" php "$MOODLE_DIR/admin/cli/upgrade.php" --non-interactive
sudo -u "$WEB_USER" php "$MOODLE_DIR/admin/cli/purge_caches.php"

echo "OK: quizaccess_smuthexam terpasang."
