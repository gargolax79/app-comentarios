#!/usr/bin/env bash
# scripts/cobertura-spec.sh — Gate de cobertura del spec (SDD, Semana 11).
# Cada REQ-xx de requirements.md debe estar citado en al menos un test.
# Sin test que lo cite, el requisito no es verificable y el gate falla.
set -euo pipefail

raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
spec="${SPEC:-$raiz/specs/001-publicar-comentarios/requirements.md}"

if [ ! -f "$spec" ]; then
    echo "Cobertura del spec: no existe $spec"
    exit 1
fi

ids="$(grep -oE 'REQ-[A-Z]*[0-9]+' "$spec" | sort -u || true)"
if [ -z "$ids" ]; then
    echo "Cobertura del spec: requirements.md no declara ningún REQ-xx"
    exit 1
fi

faltan=0
for id in $ids; do
    if grep -rq --exclude-dir=vendor --exclude-dir=.git "$id" "$raiz/tests/"; then
        echo "[OK] $id citado en tests/"
    else
        echo "[FALTA] $id no está citado en tests/"
        faltan=$((faltan + 1))
    fi
done

if [ "$faltan" -ne 0 ]; then
    echo "Cobertura del spec: $faltan requisito(s) sin test"
    exit 1
fi

echo "Cobertura del spec: OK ($(echo "$ids" | wc -l | tr -d ' ') requisitos citados)"
