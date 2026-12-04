#!/usr/bin/env bash
# scripts/tests-ci.sh — Corre los evaluadores contra la app en marcha (Semana 11).
# Levanta el servidor embebido de PHP, espera a que responda y ejecuta cada evaluador.
# En CI la base ya viene con sql/schema.sql aplicado y las variables DB_* definidas.
set -euo pipefail

raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
puerto="${APP_PORT:-8080}"

export DOCUMENT_ROOT="$raiz"
export APP_BASE_URL="http://127.0.0.1:${puerto}"

php -S "127.0.0.1:${puerto}" -t "$raiz" >/tmp/app-comentarios-server.log 2>&1 &
servidor=$!
trap 'kill "$servidor" 2>/dev/null || true' EXIT

listo=0
for _ in $(seq 1 30); do
    if curl -sf "${APP_BASE_URL}/index.php" >/dev/null 2>&1; then
        listo=1
        break
    fi
    sleep 1
done

if [ "$listo" -ne 1 ]; then
    echo "No se pudo levantar la app en ${APP_BASE_URL}"
    cat /tmp/app-comentarios-server.log
    exit 1
fi

fallos=0
for evaluador in "$raiz"/tests/evaluacion_*.php "$raiz"/tests/seguridad.php; do
    [ -f "$evaluador" ] || continue
    echo "== $(basename "$evaluador") =="
    if ! php "$evaluador"; then
        fallos=$((fallos + 1))
    fi
done

if [ "$fallos" -ne 0 ]; then
    echo "Evaluadores: $fallos archivo(s) con fallos"
    exit 1
fi

echo "Evaluadores: todos en verde"
