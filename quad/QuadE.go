package piscine

import "github.com/01-edu/z01"

// drawCellE печатает один символ рамки QuadE
// x, y — ширина и высота всей фигуры
// i — столбец, j — строка
func drawCellE(x, y, i, j int) {
	if i == 0 && j == 0 { // левый верх
		z01.PrintRune('A')
	} else if (i == x-1 && j == 0) || (i == 0 && j == y-1) { // правый верх или левый низ
		z01.PrintRune('C')
	} else if i == x-1 && j == y-1 { // правый низ
		z01.PrintRune('A')
	} else if i == 0 || i == x-1 || j == 0 || j == y-1 { // левый край || правый край || верх || низ
		z01.PrintRune('B')
	} else { // внутри
		z01.PrintRune(' ')
	}
}

// QuadE рисует прямоугольник шириной x и высотой y.
// Если x или y ≤ 0 — ничего не выводится.
// Пример при x=5, y=5:
//
//	ABBBC
//	B   B
//	B   B
//	B   B
//	CBBBA
func QuadE(x, y int) {
	if x <= 0 || y <= 0 { // хоть один аргумент ≤ 0 — пустой вывод
		return
	}
	for j := 0; j < y; j++ { // цикл по высоте (строки)
		for i := 0; i < x; i++ { // цикл по ширине (столбцы)
			drawCellE(x, y, i, j) // i, j — координаты текущей позиции вывода
		}
		z01.PrintRune('\n')
	}
}
