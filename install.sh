#!/usr/bin/env bash
set -Eeuo pipefail

PROJECT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"

install_loclive_cloudflare_dependencies() {
    local missing_dependencies=0
    for required_command in php cloudflared curl ss; do
        if ! command -v "$required_command" >/dev/null 2>&1; then
            missing_dependencies=1
            break
        fi
    done

    if [[ "$missing_dependencies" -eq 0 ]]; then
        echo "[+] PHP and Cloudflare requirements are already installed."
        return 0
    fi

    echo "[*] Installing LOCLIVE publishing requirements..."

    if ! command -v apt-get >/dev/null 2>&1; then
        echo "[ERROR] This automatic installer supports Kali/Debian/Ubuntu."
        return 1
    fi

    local SUDO=()
    if [[ "$EUID" -ne 0 ]]; then
        if ! command -v sudo >/dev/null 2>&1; then
            echo "[ERROR] sudo is required to install missing dependencies."
            return 1
        fi
        SUDO=(sudo)
    fi

    if ! "${SUDO[@]}" apt-get update; then
        echo "[ERROR] Could not update apt package metadata."
        return 1
    fi

    if ! "${SUDO[@]}" apt-get install -y \
        php-cli \
        curl \
        ca-certificates \
        iproute2; then
        echo "[ERROR] Could not install LOCLIVE publishing requirements."
        return 1
    fi

    if ! command -v cloudflared >/dev/null 2>&1; then
        echo "[*] Installing Cloudflare Tunnel..."

        if ! "${SUDO[@]}" mkdir -p --mode=0755 /usr/share/keyrings; then
            echo "[ERROR] Could not create the apt keyring directory."
            return 1
        fi

        if ! curl -fsSL https://pkg.cloudflare.com/cloudflare-main.gpg \
            | "${SUDO[@]}" tee /usr/share/keyrings/cloudflare-main.gpg >/dev/null; then
            echo "[ERROR] Could not download the Cloudflare package key."
            return 1
        fi

        if ! echo 'deb [signed-by=/usr/share/keyrings/cloudflare-main.gpg] https://pkg.cloudflare.com/cloudflared any main' \
            | "${SUDO[@]}" tee /etc/apt/sources.list.d/cloudflared.list >/dev/null; then
            echo "[ERROR] Could not configure the Cloudflare apt source."
            return 1
        fi

        if ! "${SUDO[@]}" apt-get update; then
            echo "[ERROR] Could not update apt metadata for Cloudflare."
            return 1
        fi

        if ! "${SUDO[@]}" apt-get install -y cloudflared; then
            echo "[ERROR] Could not install Cloudflare Tunnel."
            return 1
        fi
    fi

    for required_command in php cloudflared curl ss; do
        if ! command -v "$required_command" >/dev/null 2>&1; then
            echo "[ERROR] Required command is unavailable: $required_command"
            return 1
        fi
    done

    echo "[+] PHP ready."
    echo "[+] Cloudflare ready."
}

main() {
    if [[ ! -f "$PROJECT_DIR/loclive/loclive-cli.php" ]]; then
        echo "[ERROR] LocLive files are incomplete. Run this script from the project directory."
        return 1
    fi

    install_loclive_cloudflare_dependencies || return 1

    chmod +x "$PROJECT_DIR/loclive.sh"

    echo "[+] LOCLIVE dependencies are ready."
}

main "$@"
