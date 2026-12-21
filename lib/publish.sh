#!/usr/bin/env bash
set -Eeuo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WEB_DIR="$PROJECT_DIR/loclive"

HOST="127.0.0.1"
PORT="${LOCLIVE_PORT:-8080}"

PHP_PID=""
TUNNEL_PID=""
LOG_FILE=""

cleanup() {
    echo
    echo "[*] Stopping publishing..."

    if [[ -n "$TUNNEL_PID" ]]; then
        kill "$TUNNEL_PID" 2>/dev/null || true
        wait "$TUNNEL_PID" 2>/dev/null || true
    fi

    if [[ -n "$PHP_PID" ]]; then
        kill "$PHP_PID" 2>/dev/null || true
        wait "$PHP_PID" 2>/dev/null || true
    fi

    [[ -n "$LOG_FILE" ]] && rm -f "$LOG_FILE"

    echo "[+] Publishing stopped."
}

trap cleanup EXIT
trap 'exit 130' INT TERM

install_cloudflared() {
    if command -v cloudflared >/dev/null 2>&1; then
        echo "[+] Cloudflare already installed."
        return
    fi

    echo "[*] Installing Cloudflare..."

    if ! command -v apt-get >/dev/null 2>&1; then
        echo "[ERROR] Automatic installation currently supports Debian/Kali."
        exit 1
    fi

    SUDO=""
    if [[ "$EUID" -ne 0 ]]; then
        SUDO="sudo"
    fi

    $SUDO apt-get update
    $SUDO apt-get install -y curl ca-certificates

    $SUDO mkdir -p --mode=0755 /usr/share/keyrings

    curl -fsSL https://pkg.cloudflare.com/cloudflare-main.gpg \
        | $SUDO tee /usr/share/keyrings/cloudflare-main.gpg >/dev/null

    echo 'deb [signed-by=/usr/share/keyrings/cloudflare-main.gpg] https://pkg.cloudflare.com/cloudflared any main' \
        | $SUDO tee /etc/apt/sources.list.d/cloudflared.list >/dev/null

    $SUDO apt-get update
    $SUDO apt-get install -y cloudflared

    command -v cloudflared >/dev/null || {
        echo "[ERROR] Cloudflare installation failed."
        exit 1
    }

    echo "[+] Cloudflare installed."
}

start_localhost() {
    [[ -f "$WEB_DIR/index.php" ]] || {
        echo "[ERROR] LOCLIVE index.php not found."
        exit 1
    }

    command -v php >/dev/null || {
        echo "[ERROR] PHP is missing. Run the LOCLIVE installer."
        exit 1
    }

    if ! command -v curl >/dev/null; then
        echo "[ERROR] curl is missing."
        exit 1
    fi

    if curl -fsS "http://$HOST:$PORT/" >/dev/null 2>&1; then
        echo "[ERROR] Port $PORT already serves a website."
        echo "Choose another port with LOCLIVE_PORT=8081."
        exit 1
    fi

    echo "[*] Starting local website..."

    php -S "$HOST:$PORT" -t "$WEB_DIR" &
    PHP_PID=$!

    for _ in {1..20}; do
        if curl -fsS "http://$HOST:$PORT/" >/dev/null 2>&1; then
            echo "[+] Localhost ready: http://$HOST:$PORT"
            return
        fi

        kill -0 "$PHP_PID" 2>/dev/null || {
            echo "[ERROR] PHP server failed."
            exit 1
        }

        sleep 1
    done

    echo "[ERROR] Localhost did not respond."
    exit 1
}

publish_public_url() {
    LOG_FILE="$(mktemp)"

    echo "[*] Connecting Cloudflare Tunnel..."

    cloudflared tunnel \
        --url "http://$HOST:$PORT" \
        --no-autoupdate >"$LOG_FILE" 2>&1 &

    TUNNEL_PID=$!

    PUBLIC_URL=""

    for _ in {1..60}; do
        if ! kill -0 "$TUNNEL_PID" 2>/dev/null; then
            echo "[ERROR] Cloudflare tunnel failed."
            cat "$LOG_FILE"
            exit 1
        fi

        PUBLIC_URL="$(
            grep -Eo 'https://[a-zA-Z0-9-]+\.trycloudflare\.com' \
                "$LOG_FILE" | head -n 1 || true
        )"

        [[ -n "$PUBLIC_URL" ]] && break
        sleep 1
    done

    if [[ -z "$PUBLIC_URL" ]]; then
        echo "[ERROR] Public URL not detected."
        cat "$LOG_FILE"
        exit 1
    fi

    echo
    echo "======================================"
    echo "        LOCLIVE PUBLIC WEBSITE"
    echo "======================================"
    echo
    echo "LOCAL:"
    echo "http://$HOST:$PORT"
    echo
    echo "PUBLIC:"
    echo "$PUBLIC_URL"
    echo
    echo "Open the PUBLIC URL in any modern browser."
    echo "Anyone with this URL can access the website."
    echo
    echo "Press CTRL+C to stop publishing."
    echo "======================================"

    wait "$TUNNEL_PID"
}

main() {
    echo "[*] LOCLIVE automatic publishing"

    install_cloudflared
    start_localhost
    publish_public_url
}

main "$@"
