#!/bin/sh
# Wrapper around the official TryPost entrypoint.
# - Uses APP_KEY / PASSPORT_* from the environment when they are set.
# - Otherwise generates them once and keeps them in the persistent storage
#   volume, so redeploys keep the same keys (sessions and API tokens survive).
set -e

SECRETS_DIR=/var/www/html/storage/app/.trypost-secrets
mkdir -p "$SECRETS_DIR"
chmod 700 "$SECRETS_DIR"

# --- APP_KEY ---------------------------------------------------------------
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s "$SECRETS_DIR/app_key" ]; then
        php -r 'echo "base64:" . base64_encode(random_bytes(32));' > "$SECRETS_DIR/app_key"
        echo "[start] generated APP_KEY (stored in storage volume)"
    fi
    APP_KEY="$(cat "$SECRETS_DIR/app_key")"
    export APP_KEY
fi

# --- Passport keys: base64 env vars (optional) ------------------------------
if [ -z "${PASSPORT_PRIVATE_KEY:-}" ] && [ -n "${PASSPORT_PRIVATE_KEY_B64:-}" ]; then
    PASSPORT_PRIVATE_KEY="$(printf '%s' "$PASSPORT_PRIVATE_KEY_B64" | base64 -d)"
    export PASSPORT_PRIVATE_KEY
fi
if [ -z "${PASSPORT_PUBLIC_KEY:-}" ] && [ -n "${PASSPORT_PUBLIC_KEY_B64:-}" ]; then
    PASSPORT_PUBLIC_KEY="$(printf '%s' "$PASSPORT_PUBLIC_KEY_B64" | base64 -d)"
    export PASSPORT_PUBLIC_KEY
fi

# --- Passport keys: generate once and persist -------------------------------
if [ -z "${PASSPORT_PRIVATE_KEY:-}" ] || [ -z "${PASSPORT_PUBLIC_KEY:-}" ]; then
    PRIV="$SECRETS_DIR/oauth-private.key"
    PUB="$SECRETS_DIR/oauth-public.key"
    if [ ! -s "$PRIV" ] || [ ! -s "$PUB" ]; then
        echo "[start] generating Passport keys (stored in storage volume)"
        if ! php -r '
            $k = openssl_pkey_new(["private_key_bits" => 4096, "private_key_type" => OPENSSL_KEYTYPE_RSA]);
            if ($k === false) exit(1);
            openssl_pkey_export($k, $priv);
            $pub = openssl_pkey_get_details($k)["key"];
            file_put_contents($argv[1], $priv);
            file_put_contents($argv[2], $pub);
        ' "$PRIV" "$PUB" || [ ! -s "$PRIV" ]; then
            echo "[start] php openssl failed, falling back to artisan passport:keys"
            php /var/www/html/artisan passport:keys --force >/dev/null
            cp /var/www/html/storage/oauth-private.key "$PRIV"
            cp /var/www/html/storage/oauth-public.key "$PUB"
        fi
        chmod 600 "$PRIV" "$PUB"
    fi
    PASSPORT_PRIVATE_KEY="$(cat "$PRIV")"
    PASSPORT_PUBLIC_KEY="$(cat "$PUB")"
    export PASSPORT_PRIVATE_KEY PASSPORT_PUBLIC_KEY
fi

# --- Telegram webhook (only when a bot token is configured) ---------------------
if [ -n "${TELEGRAM_BOT_TOKEN:-}" ]; then
    (
        sleep 60
        php /var/www/html/artisan telegram:set-webhook || echo "[start] telegram:set-webhook failed"
        chown -R www-data:www-data /var/www/html/storage/logs 2>/dev/null || true
    ) &
fi

exec /usr/local/bin/entrypoint.sh "$@"
