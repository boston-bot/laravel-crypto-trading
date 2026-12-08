#!/usr/bin/env bash
# Install/restart only the dedicated paper worker; never touches trading flags or other services.
set -euo pipefail
umask 077
BASE="${INVESTING_OPS_HOME:-$HOME/Services/investing-ops}"
APP="$BASE/app"
LOGS="$BASE/logs"
BREW="${HOMEBREW_PREFIX:-/opt/homebrew}"
PHP_ROOT="$BREW/opt/php@8.5"
if [[ -e "$BASE/php/current" || -L "$BASE/php/current" ]]; then
    PHP_ROOT="$BASE/php/current"
fi
PHP="${PHP_BIN:-$PHP_ROOT/bin/php}"
DOMAIN="gui/$(id -u)"
TARGET="$HOME/Library/LaunchAgents/local.investing-ops.forward-paper.plist"
cd "$APP"
"$PHP" artisan mcp:doctor >/dev/null
"$PHP" -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config("app.env") !== "production" || config("app.debug") ||
    config("queue.connections.mcp_forward_paper.driver") !== "database" ||
    config("queue.connections.mcp_forward_paper.queue") !== "forward-paper") {
    fwrite(STDERR, "Verify production runtime and the isolated paper queue first.\n"); exit(1);
}
'
mkdir -p "$LOGS" "$(dirname "$TARGET")"
python3 - "$APP/deploy/macos/templates/launchd/forward-paper.plist" "$TARGET" "$PHP" "$APP" "$LOGS" "$BREW" <<'PY'
import os, plistlib, sys
source, target, php, app, logs, brew = sys.argv[1:]
text = open(source).read()
for key, value in {'PHP':php, 'APP':app, 'LOGS':logs, 'BREW':brew}.items():
    text = text.replace('@@'+key+'@@', value)
data = plistlib.loads(text.encode())
with open(target, 'wb') as handle:
    plistlib.dump(data, handle)
os.chmod(target, 0o600)
PY
plutil -lint "$TARGET" >/dev/null
if launchctl print "$DOMAIN/local.investing-ops.forward-paper" >/dev/null 2>&1; then
    launchctl bootout "$DOMAIN/local.investing-ops.forward-paper"
fi
launchctl bootstrap "$DOMAIN" "$TARGET"
echo "Installed dedicated forward-paper worker; no execution or account setting was changed."
