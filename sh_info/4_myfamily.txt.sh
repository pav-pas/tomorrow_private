#!/bin/bash
# =============================================================================
# УРОК 4 — myfamily.sh
# НОВОЕ: set -e, $VAR, [ -z ], exit, >&2, jq --argjson, tr
# ДАТА (git): 2026-08-31 14:27
# =============================================================================
#
# УСЛОВИЕ:
#   По HERO_ID из окружения вывести relatives героя.
#   Запуск: HERO_ID=70 ./myfamily.sh
#
# ФАЙЛ РЕШЕНИЯ В КОРНЕ: myfamily.sh
# =============================================================================

set -e # остановить скрипт при любой ошибке

if [ -z "$HERO_ID" ]; then
	echo "HERO_ID is not set" >&2
	exit 1
fi

curl -fsSL https://01.tomorrow-school.ai/assets/superhero/all.json |
	jq -r --argjson id "$HERO_ID" '
    .[]
    | select(.id == $id)
    | .connections.relatives
    | gsub("\n"; "\\n")
' |
	tr -d '"'

# set -e              — exit при ошибке команды
# [ -z "$VAR" ]       — переменная пустая?
# >&2                 — сообщение в stderr
# --argjson id "$X"   — передать число в jq
# tr -d '"'           — убрать кавычки
