
// ================================================================
//  Recherche dynamique (client-side, instantanée)
// ================================================================
(function () {
    const input     = document.getElementById('search-input');
    const tbody     = document.getElementById('stats-body');
    const noResults = document.getElementById('no-results');
    const countEl   = document.getElementById('count-visible');
    if (!input || !tbody) return;

    const allRows = Array.from(tbody.querySelectorAll('tr'));

    input.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        let visible = 0;

        allRows.forEach(function (row) {
            const name = row.dataset.player || '';
            const match = !q || name.includes(q);
            row.style.display = match ? '' : 'none';
            if (match) visible++;
        });

        if (countEl) countEl.textContent = visible;
        if (noResults) noResults.style.display = visible === 0 ? 'block' : 'none';
    });

    // Focus automatique sur la barre de recherche
    input.focus();
})();

// ================================================================
//  Tri des colonnes
// ================================================================
(function () {
    const table   = document.getElementById('stats-table');
    const tbody   = document.getElementById('stats-body');
    if (!table || !tbody) return;

    let currentCol = 'player';
    let currentDir = 'asc';   // Hero toujours en premier : géré par data-col=hero

    table.querySelectorAll('thead th[data-col]').forEach(function (th) {
        th.addEventListener('click', function () {
            const col = this.dataset.col;
            if (col === currentCol) {
                currentDir = currentDir === 'asc' ? 'desc' : 'asc';
            } else {
                currentCol = col;
                currentDir = 'desc'; // Par défaut décroissant sauf texte
                if (col === 'player') currentDir = 'asc';
            }

            // Mise à jour visuelle des en-têtes
            table.querySelectorAll('thead th').forEach(function (h) {
                h.classList.remove('sorted');
                h.querySelector('.sort-arrow').textContent = '↕';
            });
            this.classList.add('sorted');
            this.querySelector('.sort-arrow').textContent = currentDir === 'asc' ? '▲' : '▼';

            // Tri des lignes
            const rows = Array.from(tbody.querySelectorAll('tr'));
            rows.sort(function (a, b) {
                // Le Hero reste toujours en haut
                const aHero = a.classList.contains('hero-row') ? 1 : 0;
                const bHero = b.classList.contains('hero-row') ? 1 : 0;
                if (aHero !== bHero) return bHero - aHero;

                let av, bv;
                switch (col) {
                    case 'player':
                        av = a.dataset.player; bv = b.dataset.player;
                        return currentDir === 'asc'
                            ? av.localeCompare(bv)
                            : bv.localeCompare(av);
                    case 'profile':
                        av = a.dataset.profile; bv = b.dataset.profile;
                        return currentDir === 'asc'
                            ? av.localeCompare(bv)
                            : bv.localeCompare(av);
                    case 'vpip':
                        av = parseFloat(a.dataset.vpip); bv = parseFloat(b.dataset.vpip);
                        break;
                    case 'pfr':
                        av = parseFloat(a.dataset.pfr); bv = parseFloat(b.dataset.pfr);
                        break;
                    case 'hands':
                        av = parseInt(a.dataset.hands); bv = parseInt(b.dataset.hands);
                        break;
                    case 'date':
                        av = a.dataset.date || ''; bv = b.dataset.date || '';
                        return currentDir === 'asc'
                            ? av.localeCompare(bv)
                            : bv.localeCompare(av);
                    default:
                        return 0;
                }
                if (av === -1 && bv !== -1) return 1;   // valeurs nulles en bas
                if (bv === -1 && av !== -1) return -1;
                return currentDir === 'asc' ? av - bv : bv - av;
            });

            rows.forEach(function (r) { tbody.appendChild(r); });
        });
    });
})();

// ================================================================
//  Affichage du nom des fichiers sélectionnés
// ================================================================
(function () {
    const fileInput = document.getElementById('hand_files');
    const fileNameEl = document.getElementById('file-name');
    if (!fileInput || !fileNameEl) return;

    fileInput.addEventListener('change', function () {
        const files = Array.from(this.files);
        if (files.length === 0) {
            fileNameEl.textContent = '';
        } else if (files.length === 1) {
            fileNameEl.textContent = '📄 ' + files[0].name;
        } else {
            fileNameEl.textContent = '📄 ' + files.length + ' fichiers sélectionnés : '
                + files.map(f => f.name).join(', ');
        }
    });
})();