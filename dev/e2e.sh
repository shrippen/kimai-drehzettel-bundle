#!/usr/bin/env bash
# End-to-end tests against the local Kimai (dev/reset.sh starts it), invented people only.
# Usage: dev/e2e.sh [filter]
set -euo pipefail
cd "$(dirname "$0")/.."

docker compose -f dev/compose.yaml exec -T --user www-data kimai php /opt/kimai/var/plugins/DrehzettelBundle/dev/e2e/run.php "$@"
