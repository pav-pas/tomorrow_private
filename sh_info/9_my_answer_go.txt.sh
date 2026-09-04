#!/usr/bin/env bash
# =============================================================================
# УРОК 9 — my_answer_go.sh
# НОВОЕ: cd, while read, IFS, grep -A/-B/-r/-c/-o, ${var#}, continue
# ДАТА (git): 2026-08-31 21:04
# =============================================================================
#
# УСЛОВИЕ:
#   По папке mystery найти имя единственного подозреваемого.
#
# ЗАПУСК:
#   Скрипт ожидает каталог mystery рядом с собой.
#
# ФАЙЛ РЕШЕНИЯ В КОРНЕ: my_answer_go.sh
# =============================================================================

cd "$(dirname "$0")/mystery" || exit 1

# dirname "$0" — папка скрипта; cd … || exit 1

min_height=$(grep "CLUE" crimescene | grep "at least" | grep -o "[0-9]'")

library=$(ls memberships | grep -i library | head -n 1)
museum=$(ls memberships | grep -i museum | grep -i bash | head -n 1)

grep "Annabel" people | grep "	F	" | while IFS=$'\t' read -r pname gender age address; do
	# IFS=$'\t' — поля через таб; read -r — без интерпретации \

	street="${address%, line *}"
	line="${address##*, line }"
	street_file="streets/${street// /_}"

	interview_ref=$(head -n "$line" "$street_file" | tail -n 1)
	num=$(echo "$interview_ref" | grep -o '[0-9]*')

	cat "interviews/interview-$num" | grep "L337" >/dev/null || continue
	cat "interviews/interview-$num" | grep "Honda" >/dev/null || continue
	cat "interviews/interview-$num" | grep -i "Blue" >/dev/null || continue

	grep -A 5 "L337" vehicles | grep -B 1 -A 4 "Honda" | grep -B 2 -A 3 "Blue" | grep -B 4 -A 1 "$min_height" | grep "Owner:" | while read -r owner_line; do
		# grep -A N / -B N — строки после / до совпадения

		name="${owner_line#Owner: }"
		name="${name//$'\r'/}"

		count=$(cat memberships/AAA memberships/Delta_SkyMiles "memberships/$library" "memberships/$museum" | grep -c "$name")
		[ "$count" -eq 4 ] || continue

		cleared=0
		person=$(grep "$name" people)
		if [ -n "$person" ]; then
			paddress="${person##*$'\t'}"
			pstreet="${paddress%, line *}"
			pline="${paddress##*, line }"
			pref=$(head -n "$pline" "streets/${pstreet// /_}" | tail -n 1)
			pnum=$(echo "$pref" | grep -o '[0-9]*')
			grep -i "not considered" "interviews/interview-$pnum" >/dev/null && cleared=1
			grep -i "not a suspect" "interviews/interview-$pnum" >/dev/null && cleared=1
		else
			last="${name##* }"
			grep -r "$last" interviews/ | grep -i "not considered" >/dev/null && cleared=1
			grep -r "$last" interviews/ | grep -i "not a suspect" >/dev/null && cleared=1
		fi
		[ "$cleared" -eq 1 ] && continue

		echo "$name"
	done
done

# ${var#prefix}   — убрать короткий prefix с начала
# ${var##pattern} — убрать longest match с начала
# ${var%suffix}   — убрать suffix с конца
# grep -c / -r    — count / рекурсивно
