'use strict';

var lib = lib || {}
lib.ui = lib.ui || {}
lib.ui.table = lib.ui.table || {}

lib.ui.table.sorter = function (headerEl, tbodyColIndex) {
    // functions >>>>>>>>>>>>>>>>>>
    function getState(table) {
        const currIsAscending = table.dataset.sortDir;
        const currTbodyColIndex = table.dataset.sortCol;
        return { currIsAscending, currTbodyColIndex };
    }
    function setState(table, currTbodyColIndex, isAscending) {
        table.dataset.sortCol = currTbodyColIndex;
        table.dataset.sortDir = isAscending ? "asc" : "desc";
    }
    function changeIcon(table, headerEl) {
        // Сбрасываем стрелочки во всех заголовках
        table.querySelectorAll("th .sort-icon").forEach(icon => {
            icon.textContent = "⇅";
            icon.classList.add("text-body-secondary");
            icon.classList.remove("text-primary");
        });
        // Ставим активную стрелочку (▲ или ▼) в текущем заголовке
        const activeIcon = headerEl.querySelector(".sort-icon");
        if (activeIcon) {
            activeIcon.textContent = asc ? "▲" : "▼";
            activeIcon.classList.remove("text-body-secondary");
            activeIcon.classList.add("text-primary"); // Подсвечиваем активную стрелку цветом Bootstrap
        }
    }
    function resort(rows, tbodyColIndex) {
        // Сортируем строки
        rows.sort((a, b) => {
            const textA = a.cells[tbodyColIndex].innerText.trim();
            const textB = b.cells[tbodyColIndex].innerText.trim();
            return asc
                ? textA.localeCompare(textB, undefined, { numeric: true })
                : textB.localeCompare(textA, undefined, { numeric: true });
        });
    }
    // functions <<<<<<<<<<<<<<<<<<

    const table = headerEl.closest("table.table");
    const tbody = table.tBodies[0];
    const rows = Array.from(tbody.rows);
    const { currIsAscending, currTbodyColIndex } = getState(table);
    // Определяем направление: если кликнули по той же колонке — меняем на обратное, иначе — по возрастанию
    const asc = currTbodyColIndex == tbodyColIndex ? currIsAscending !== "asc" : true;
    setState(table, tbodyColIndex, asc);
    changeIcon(table, headerEl);
    resort(rows, tbodyColIndex);
    tbody.append(...rows);
}

