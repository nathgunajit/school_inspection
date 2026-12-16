// 15-12-2026 (round 48, user request "column arrows ascending and descending order"): sorts a [data-sort-table] by the
// heading pressed (.dat-sort[data-sort-key]). Each cell carries data-k (the key) and data-v (the raw value; empty =
// no value, always last). A new column starts A→Z for text and high→low for numbers; pressing it again flips it.
// One delegated listener, so it keeps working after filter-partial.js swaps the dashboard region.
if (!window.__siTableSort) {
    window.__siTableSort = true;
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.dat-sort[data-sort-key]');
        const table = btn?.closest('[data-sort-table]');
        if (!table) return;

        const key = btn.dataset.sortKey;
        const num = btn.dataset.sortType === 'num';
        const wasAsc = btn.classList.contains('is-asc');
        const wasDesc = btn.classList.contains('is-desc');
        const asc = wasAsc || wasDesc ? !wasAsc : !num;

        table.querySelectorAll('.dat-sort').forEach((b) => {
            b.classList.remove('is-asc', 'is-desc');
            b.closest('th')?.setAttribute('aria-sort', 'none');
        });
        btn.classList.add(asc ? 'is-asc' : 'is-desc');
        btn.closest('th')?.setAttribute('aria-sort', asc ? 'ascending' : 'descending');

        const tbody = table.tBodies[0];
        const value = (tr) => tr.querySelector(`[data-k="${key}"]`)?.dataset.v ?? '';
        const name = (tr) => tr.querySelector('[data-k="name"]')?.dataset.v ?? '';
        const rows = [...tbody.rows];
        rows.sort((a, b) => {
            const va = value(a);
            const vb = value(b);
            if (va === '' || vb === '') {
                if (va === vb) return name(a).localeCompare(name(b), undefined, { numeric: true, sensitivity: 'base' });
                return va === '' ? 1 : -1; // no value: always last
            }
            const d = num ? Number(va) - Number(vb) : va.localeCompare(vb, undefined, { numeric: true, sensitivity: 'base' });
            const r = asc ? d : -d;
            return r || name(a).localeCompare(name(b), undefined, { numeric: true, sensitivity: 'base' });
        });
        rows.forEach((tr, i) => {
            const no = tr.querySelector('.dat-no b');
            if (no) no.textContent = String(i + 1);
            tbody.appendChild(tr);
        });
    });
}
