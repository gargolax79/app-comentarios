#!/usr/bin/env bash
# scripts/lint-php.sh — Lint de sintaxis PHP para el quality gate (Semana 11).
# Falla con código distinto de cero si algún archivo no compila.
set -euo pipefail

raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
fallos=0
total=0

while IFS= read -r -d '' archivo; do
    total=$((total + 1))
    if ! salida="$(php -l "$archivo" 2>&1)"; then
        echo "[FALLA] ${archivo#"$raiz"/}"
        echo "$salida"
        fallos=$((fallos + 1))
    fi
done < <(find "$raiz" -name '*.php' \
    -not -path '*/vendor/*' \
    -not -path '*/.git/*' \
    -print0)

if [ "$fallos" -ne 0 ]; then
    echo "Lint PHP: $fallos de $total archivos con errores"
    exit 1
fi

echo "Lint PHP: OK ($total archivos)"
