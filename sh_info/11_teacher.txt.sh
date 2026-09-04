#!/usr/bin/env bash
# =============================================================================
# УРОК 11 — teacher.sh
# НОВОЕ: head, tail, cut, tr, переменные, cat интервью
# ДАТА (git): 2026-09-01 10:20
# =============================================================================
#
# УСЛОВИЕ (учебный сценарий teacher):
#   1) Достать номер интервью из streets/Buckingham_Place, строка 179
#   2) Напечатать номер
#   3) Напечатать файл интервью
#   4) Напечатать MAIN_SUSPECT (из окружения теста)
#
# ЗАПУСК: из папки mystery (или с корректными путями)
# ФАЙЛ РЕШЕНИЯ В КОРНЕ: teacher.sh
# =============================================================================

# step 1: номер ключевого интервью (Annabel Church, Buckingham Place, line 179)
# tr -d '\r' убирает Windows-перенос строки
INTERVIEWNUMBER=$(head -n 179 streets/Buckingham_Place | tail -n 1 | cut -d "#" -f2 | tr -d '\r')

# step 2
echo $INTERVIEWNUMBER

# step 3
cat interviews/interview-"$INTERVIEWNUMBER"

# step 4
echo $MAIN_SUSPECT

# head -n N | tail -n 1  — взять одну N-ю строку
# cut -d "#" -f2         — поле после #
# $VAR                   — подстановка переменной
