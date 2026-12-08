#!/usr/bin/env bash
#
# Shopware compatibility check for YukiTAiMetaGenerator.
# Runs INSIDE the Shopware (Dockware) container; normally started via `make check` / `make compat`.
#
# Usage: bin/compat-check.sh [step ...]
#   steps: lifecycle phpunit phpstan deprecations admin admin-build
#   default: lifecycle phpunit phpstan deprecations admin
#
# deprecations and admin-build only warn, they never fail the run.
# admin-build is opt-in: it runs bin/build-administration.sh, which needs
# npm and REGENERATES the committed bundle in src/Resources/public/administration.

set -uo pipefail

PLUGIN=YukiTAiMetaGenerator
PROJECT_DIR=${PROJECT_DIR:-/var/www/html}
PLUGIN_DIR="$PROJECT_DIR/custom/plugins/$PLUGIN"
PHPSTAN_DIR="$PROJECT_DIR/var/tools/phpstan"
PHPSTAN="$PHPSTAN_DIR/vendor/bin/phpstan"
CONSOLE="php $PROJECT_DIR/bin/console"

cd "$PLUGIN_DIR" || exit 1

if [ $# -gt 0 ]; then
    STEPS=("$@")
else
    STEPS=(lifecycle phpunit phpstan deprecations admin)
fi

RESULTS=()
FAILED=0

header() {
    printf '\n\033[1;34m==> %s\033[0m\n' "$1"
}

step_lifecycle() {
    local routes
    $CONSOLE plugin:refresh -q || return 1
    $CONSOLE plugin:install --activate "$PLUGIN" || return 1
    $CONSOLE cache:clear -q || return 1

    routes=$($CONSOLE debug:router | grep -c 'api.action.yukit.ai_meta_generator') || true
    echo "registered routes: $routes"
    [ "$routes" -eq 2 ] || { echo "expected 2 plugin routes"; return 1; }

    # Full lifecycle once more. --keep-user-data preserves the configured API key.
    $CONSOLE plugin:deactivate "$PLUGIN" || return 1
    $CONSOLE plugin:uninstall --keep-user-data "$PLUGIN" || return 1
    $CONSOLE plugin:install --activate "$PLUGIN" || return 1
    $CONSOLE cache:clear -q || return 1
}

step_phpunit() {
    if [ ! -x "$PROJECT_DIR/vendor/bin/phpunit" ]; then
        echo "phpunit not found in $PROJECT_DIR/vendor/bin (shopware/dev-tools missing?)"
        return 1
    fi
    "$PROJECT_DIR/vendor/bin/phpunit"
}

ensure_phpstan() {
    [ -x "$PHPSTAN" ] && return 0
    echo "installing PHPStan into $PHPSTAN_DIR ..."
    mkdir -p "$PHPSTAN_DIR"
    composer require --quiet --no-interaction --working-dir="$PHPSTAN_DIR" \
        'phpstan/phpstan:^2.1' 'phpstan/phpstan-deprecation-rules:^2.0' 2>/dev/null
    [ -x "$PHPSTAN" ]
}

step_phpstan() {
    ensure_phpstan || return 1
    "$PHPSTAN" analyse -c phpstan.neon.dist --no-progress --memory-limit=1G
}

# Reports usages of PHP APIs marked @deprecated in the installed Shopware version (warning only).
step_deprecations() {
    ensure_phpstan || return 1
    local config="$PHPSTAN_DIR/deprecations.neon"
    cat > "$config" <<EOF
includes:
    - $PLUGIN_DIR/phpstan.neon.dist
    - $PHPSTAN_DIR/vendor/phpstan/phpstan-deprecation-rules/rules.neon
EOF
    "$PHPSTAN" analyse -c "$config" --no-progress --memory-limit=1G
}

step_admin() {
    php bin/check-admin-compat.php
}

step_admin-build() {
    "$PROJECT_DIR/bin/build-administration.sh"
}

is_warn_only() {
    [ "$1" = deprecations ] || [ "$1" = admin-build ]
}

header "Shopware $($CONSOLE --version 2>/dev/null | head -1)"

for step in "${STEPS[@]}"; do
    if ! declare -F "step_$step" > /dev/null; then
        echo "unknown step: $step"
        exit 2
    fi

    header "$step"
    if "step_$step"; then
        RESULTS+=("PASS  $step")
    elif is_warn_only "$step"; then
        RESULTS+=("WARN  $step")
    else
        RESULTS+=("FAIL  $step")
        FAILED=1
    fi
done

header "Summary"
for result in "${RESULTS[@]}"; do
    echo "  $result"
done

exit $FAILED
