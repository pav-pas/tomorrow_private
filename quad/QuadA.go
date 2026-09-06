package piscine

import "github.com/01-edu/z01"

// drawCellA печатает один символ рамки QuadA
// x, y — ширина и высота всей фигуры
// i — столбец, j — строка
func drawCellA(x, y, i, j int) {
	if (i == 0 || i == x-1) && (j == 0 || j == y-1) { // углы
		z01.PrintRune('o')
	} else if i == 0 || i == x-1 { // левый / правый край
		z01.PrintRune('|')
	} else if j == 0 || j == y-1 { // верх / низ
		z01.PrintRune('-')
	} else { // внутри
		z01.PrintRune(' ')
	}
}

// QuadA рисует прямоугольник шириной x и высотой y.
// Если x или y ≤ 0 — ничего не выводится.
// Пример при x=5, y=5:
//
//	o---o
//	|   |
//	|   |
//	|   |
//	o---o
func QuadA(x, y int) {
	if x <= 0 || y <= 0 { // хоть один аргумент ≤ 0 — пустой вывод
		return
	}
	for j := 0; j < y; j++ { // цикл по высоте (строки)
		for i := 0; i < x; i++ { // цикл по ширине (столбцы)
			drawCellA(x, y, i, j) // i, j — координаты текущей позиции вывода
		}
		z01.PrintRune('\n')
	}
}
