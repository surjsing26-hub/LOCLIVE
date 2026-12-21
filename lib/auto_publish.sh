#!/usr/bin/env bash

LOCLIVE_ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
LOCLIVE_WEB="$LOCLIVE_ROOT/loclive"

LOCLIVE_HOST="127.0.0.1"
LOCLIVE_PORT="${LOCLIVE_PORT:-8080}"

LOCLIVE_PHP_PID=""
LOCLIVE_TUNNEL_PID=""

LOCLIVE_PHP_LOG=""
LOCLIVE_TUNNEL_LOG=""

LOCLIVE_PUBLIC_URL=""

loclive_auto_publish_start() {
    echo
    echo "[*] LOCLIVE automatic publishing starting..."

    for command_name in php cloudflared curl ss; do
        if ! command -v "$command_name" >/dev/null 2>&1; then
            echo "[ERROR] Missing dependency: $command_name"
            echo "[INFO] Run the LOCLIVE installer first."
            return 1
        fi
    done

    if [[ ! -f "$LOCLIVE_WEB/index.php" ]]; then
        echo "[ERROR] Website not found: $LOCLIVE_WEB/index.php"
        return 1
    fi

    local listening_sockets
    if ! listening_sockets="$(ss -H -ltn "sport = :$LOCLIVE_PORT")"; then
        echo "[ERROR] Could not check whether port $LOCLIVE_PORT is available."
        return 1
    fi

    if [[ -n "$listening_sockets" ]]; then
        echo "[ERROR] Port $LOCLIVE_PORT is already occupied."
        echo "[INFO] Try LOCLIVE_PORT=8081."
        return 1
    fi

    echo "[*] Starting local website..."

    LOCLIVE_PHP_LOG="$(mktemp)" || {
        echo "[ERROR] Could not create a PHP server log."
        return 1
    }

    php -S "$LOCLIVE_HOST:$LOCLIVE_PORT" \
        -t "$LOCLIVE_WEB" >"$LOCLIVE_PHP_LOG" 2>&1 &

    LOCLIVE_PHP_PID=$!

    local ready=0

    for _ in {1..20}; do
        if curl -fsS \
            "http://$LOCLIVE_HOST:$LOCLIVE_PORT/" \
            >/dev/null 2>&1; then
            ready=1
            break
        fi

        if ! kill -0 "$LOCLIVE_PHP_PID" 2>/dev/null; then
            echo "[ERROR] PHP server stopped unexpectedly."
            cat "$LOCLIVE_PHP_LOG"
            return 1
        fi

        sleep 1
    done

    if [[ "$ready" -ne 1 ]]; then
        echo "[ERROR] Local website failed to start."
        cat "$LOCLIVE_PHP_LOG"
        return 1
    fi

    echo "[+] Local website is ready."
    echo "    http://$LOCLIVE_HOST:$LOCLIVE_PORT"
    echo "[*] Connecting Cloudflare..."

    LOCLIVE_TUNNEL_LOG="$(mktemp)" || {
        echo "[ERROR] Could not create a Cloudflare log."
        return 1
    }

    cloudflared tunnel \
        --url "http://$LOCLIVE_HOST:$LOCLIVE_PORT" \
        --no-autoupdate \
        >"$LOCLIVE_TUNNEL_LOG" 2>&1 &

    LOCLIVE_TUNNEL_PID=$!

    for _ in {1..60}; do
        if ! kill -0 "$LOCLIVE_TUNNEL_PID" 2>/dev/null; then
            echo "[ERROR] Cloudflare tunnel stopped."
            cat "$LOCLIVE_TUNNEL_LOG"
            return 1
        fi

        LOCLIVE_PUBLIC_URL="$(
            grep -Eo 'https://[a-zA-Z0-9-]+\.trycloudflare\.com' \
                "$LOCLIVE_TUNNEL_LOG" | head -n 1 || true
        )"

        if [[ -n "$LOCLIVE_PUBLIC_URL" ]]; then
            break
        fi

        sleep 1
    done

    if [[ -z "$LOCLIVE_PUBLIC_URL" ]]; then
        echo "[ERROR] Public URL was not generated."
        cat "$LOCLIVE_TUNNEL_LOG"
        return 1
    fi

    export LOCLIVE_PUBLIC_URL

    echo
    echo "=========================================="
    echo "        LOCLIVE PUBLIC URL READY"
    echo "=========================================="
    echo
    echo "LOCAL URL:"
    echo "http://$LOCLIVE_HOST:$LOCLIVE_PORT"
    echo
    echo "PUBLIC URL:"
    echo "$LOCLIVE_PUBLIC_URL"
    echo
    echo "=========================================="
    echo "[+] Automatic publishing is active."
    echo "[!] The public website is accessible to"
    echo "    anyone who has the URL."
    echo "=========================================="
}

loclive_auto_publish_stop() {
    if [[ -z "$LOCLIVE_TUNNEL_PID" &&
        -z "$LOCLIVE_PHP_PID" &&
        -z "$LOCLIVE_PHP_LOG" &&
        -z "$LOCLIVE_TUNNEL_LOG" ]]; then
        return 0
    fi

    echo
    echo "[*] Stopping LOCLIVE publishing..."

    if [[ -n "$LOCLIVE_TUNNEL_PID" ]]; then
        kill "$LOCLIVE_TUNNEL_PID" 2>/dev/null || true
        wait "$LOCLIVE_TUNNEL_PID" 2>/dev/null || true
        LOCLIVE_TUNNEL_PID=""
    fi

    if [[ -n "$LOCLIVE_PHP_PID" ]]; then
        kill "$LOCLIVE_PHP_PID" 2>/dev/null || true
        wait "$LOCLIVE_PHP_PID" 2>/dev/null || true
        LOCLIVE_PHP_PID=""
    fi

    [[ -n "$LOCLIVE_PHP_LOG" ]] && rm -f "$LOCLIVE_PHP_LOG"
    [[ -n "$LOCLIVE_TUNNEL_LOG" ]] && rm -f "$LOCLIVE_TUNNEL_LOG"

    LOCLIVE_PHP_LOG=""
    LOCLIVE_TUNNEL_LOG=""
    LOCLIVE_PUBLIC_URL=""

    echo "[+] Publishing stopped."
}
