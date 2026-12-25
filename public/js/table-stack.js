// Tabel di layar HP: tiap baris ditampilkan sebagai kartu (label di kiri, isi di kanan),
// supaya tidak perlu digeser ke samping. Label diambil otomatis dari judul kolom (thead).
// Tabel yang tidak ingin diubah cukup diberi class "no-stack".
document.querySelectorAll('.table-responsive > table.table').forEach(function (table) {
    if (table.classList.contains('no-stack') || table.classList.contains('cart-table')) return;
    var headRow = table.tHead && table.tHead.rows[table.tHead.rows.length - 1];
    if (!headRow) return;

    // Judul tiap kolom (memperhitungkan colspan). Judul yang hanya untuk pembaca layar dikosongkan.
    var labels = [];
    Array.prototype.forEach.call(headRow.cells, function (th) {
        var hidden = th.querySelector('.visually-hidden');
        var text = th.textContent.trim();
        if (hidden && hidden.textContent.trim() === text) text = '';
        for (var i = 0; i < (th.colSpan || 1); i++) labels.push(text);
    });

    table.classList.add('table-stack');
    Array.prototype.forEach.call(table.querySelectorAll('tbody tr, tfoot tr'), function (tr) {
        var col = 0;
        var cells = tr.cells;
        if (cells.length === 1 && cells[0].colSpan > 1) {
            tr.classList.add('ts-full');           // baris kosong / judul grup
            return;
        }
        // Baris total di tfoot dengan satu nilai (misalnya "Ongkir  Rp 5.000"): cukup judul + nilai
        // Sel kosong tidak perlu ditampilkan di kartu
        Array.prototype.forEach.call(cells, function (c) {
            if (c.textContent.trim() === '' && !c.querySelector('img, input, select, button, a, form')) c.classList.add('ts-empty');
        });
        var spans = Array.prototype.filter.call(cells, function (c) { return c.colSpan > 1; }).length;
        var filled = Array.prototype.filter.call(cells, function (c) { return c.colSpan <= 1 && !c.classList.contains('ts-empty'); }).length;
        if (spans > 0 && filled === 1) tr.classList.add('ts-pair');
        Array.prototype.forEach.call(cells, function (cell) {
            var span = cell.colSpan || 1;
            cell.setAttribute('data-label', span > 1 ? '' : (labels[col] || ''));
            if (span > 1) cell.classList.add('ts-span');
            col += span;
        });
    });
});
