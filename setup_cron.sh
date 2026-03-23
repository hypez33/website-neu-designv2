#!/bin/bash
set -euo pipefail

BASE_DIR="$(cd "$(dirname "$0")" && pwd)"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"

CRON_CMD="cd \"$BASE_DIR\" && $PHP_BIN htdocs/cron/sync_mobile_de_stats.php >> \"$BASE_DIR/storage/logs/mobile_de_sync.log\" 2>&1"

(crontab -l 2>/dev/null; echo "0 3 * * * $CRON_CMD") | crontab -

echo "Cronjob eingetragen: 3:00 Uhr täglich"
