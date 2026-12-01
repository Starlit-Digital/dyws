#!/usr/bin/env bash
# Start an isolated MariaDB process and run the storage and migration integration tests.
set -euo pipefail
cd "$(dirname "$0")/.."

for command in mariadb mariadbd mariadb-install-db mariadb-admin php; do
    if ! command -v "$command" > /dev/null; then
        printf 'Required command missing: %s\n' "$command" >&2
        exit 1
    fi
done

work=$(mktemp -d /tmp/dyws-storage.XXXXXX)
server_pid=
cleanup() {
    if [[ -n "$server_pid" ]]; then
        if kill -0 "$server_pid" 2>/dev/null; then
            mariadb-admin --no-defaults --socket="$work/db.sock" --user=root shutdown > /dev/null 2>&1 || kill "$server_pid" 2>/dev/null || true
        fi
        wait "$server_pid" 2>/dev/null || true
    fi
    rm -rf -- "$work"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

if ! mariadb-install-db --no-defaults --datadir="$work/data" --auth-root-authentication-method=normal > "$work/install.log" 2>&1; then
    cat "$work/install.log" >&2
    exit 1
fi

mariadbd --no-defaults --user="$(id -un)" --datadir="$work/data" --socket="$work/db.sock" \
    --pid-file="$work/server.pid" --skip-networking > "$work/server.log" 2>&1 &
server_pid=$!
ready=false
for ((attempt=0; attempt<100; attempt++)); do
    if mariadb-admin --no-defaults --socket="$work/db.sock" --user=root ping > /dev/null 2>&1; then
        ready=true
        break
    fi
    if ! kill -0 "$server_pid" 2>/dev/null; then break; fi
    sleep 0.1
done
if [[ "$ready" != true ]]; then
    cat "$work/server.log" >&2
    exit 1
fi

mariadb --no-defaults --socket="$work/db.sock" --user=root <<'SQL'
CREATE DATABASE dyws_runtime;
CREATE DATABASE dyws_migration;
SQL

php -r '
    $path = $argv[1];
    $config = [
        "database_backend" => "mariadb",
        "database" => $path."/storage.anchor",
        "mariadb" => ["socket" => $path."/db.sock", "name" => "dyws_runtime", "user" => "root", "password" => ""],
        "tenant" => "mariadb-test",
        "tracking_secret" => bin2hex(random_bytes(32)),
        "manager_password_hash" => password_hash("disposable-test-password", PASSWORD_DEFAULT),
        "catalog" => getcwd()."/examples/starlit-diner/catalog.json"
    ];
    file_put_contents($path."/runtime.json", json_encode($config, JSON_THROW_ON_ERROR));
    $config["mariadb"]["name"] = "dyws_migration";
    file_put_contents($path."/migration.json", json_encode($config, JSON_THROW_ON_ERROR));
' "$work"

php server/setup-mariadb.php "$work/runtime.json"
php tests/mariadb.test.php "$work/runtime.json"
php tests/storage-migration.test.php "$work/migration.json"
