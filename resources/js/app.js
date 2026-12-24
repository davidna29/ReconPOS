// ReconPOS — sidebar mobile (drawer) & desktop (minimize), AJAX delete, & perilaku global.

document.addEventListener('DOMContentLoaded', () => {
    // ============================
    // SIDEBAR (mobile + desktop)
    // ============================
    const btnToggle = document.getElementById('sidebar-toggle');
    const sidebar = document.getElementById('app-sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    const mqDesktop = window.matchMedia('(min-width: 768px)');

    if (localStorage.getItem('sidebar-minimized') === '1') {
        document.body.classList.add('sidebar-minimized');
    }

    if (btnToggle && sidebar) {
        btnToggle.addEventListener('click', () => {
            if (mqDesktop.matches) {
                const minimized = document.body.classList.toggle('sidebar-minimized');
                localStorage.setItem('sidebar-minimized', minimized ? '1' : '0');
            } else {
                sidebar.classList.toggle('-translate-x-full');
                if (overlay) overlay.classList.toggle('hidden');
            }
        });
    }
    if (overlay) {
        overlay.addEventListener('click', () => {
            sidebar.classList.add('-translate-x-full');
            overlay.classList.add('hidden');
        });
    }

    // ============================
    // AJAX SINGLE DELETE
    // ============================
    function removeRow(tr) {
        if (!tr) return;
        const next = tr.nextElementSibling;
        if (next && (next.classList.contains('bg-slate-50') || next.id?.startsWith('det-') || next.id?.startsWith('bayar-'))) {
            next.remove();
        }
        tr.style.transition = 'opacity 0.2s';
        tr.style.opacity = '0';
        setTimeout(() => tr.remove(), 200);
    }

    function showToast(msg) {
        const t = document.createElement('div');
        t.className = 'fixed bottom-4 right-4 z-50 rounded-lg bg-lunas-green px-4 py-2 text-sm font-medium text-white shadow-lg';
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(() => { t.style.transition = 'opacity 0.3s'; t.style.opacity = '0'; setTimeout(() => t.remove(), 300); }, 3000);
    }

    document.querySelectorAll('form[data-delete-ajax]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            if (!window.confirm(form.dataset.confirm)) return;

            const tr = form.closest('tr');
            const csrf = form.querySelector('input[name="_token"]')?.value || document.querySelector('meta[name="csrf-token"]')?.content;

            // kirim(false) = hapus biasa; kirim(true) = force (lanjut walau stok minus).
            const kirim = (force) => {
                const body = new URLSearchParams({ _method: 'DELETE', _token: csrf });
                if (force) body.append('force', '1');
                return fetch(form.action, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: body,
                });
            };

            kirim(false)
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    removeRow(tr);
                    showToast(data.message || 'Berhasil dihapus.');
                    return;
                }
                if (data.stok_warning) {
                    // Hapus invoice pembelian akan membuat stok minus — beri 2 opsi
                    // (Lanjutkan = force, seperti modal non-JS resolve-stok-warning).
                    const lanjut = window.confirm(
                        (data.error || 'Menghapus akan membuat stok minus.') +
                        '\n\nLanjutkan hapus dengan menandai anomali stok?'
                    );
                    if (!lanjut) return; // Batalkan — baris tetap utuh.
                    return kirim(true)
                        .then(r => r.json())
                        .then(d2 => {
                            if (d2.success) {
                                removeRow(tr);
                                showToast(d2.message || 'Berhasil dihapus (stok minus).');
                            } else {
                                alert(d2.error || 'Gagal menghapus.');
                            }
                        })
                        .catch(() => alert('Gagal menghapus. Periksa koneksi.'));
                }
                alert(data.error || 'Gagal menghapus.');
            })
            .catch(() => alert('Gagal menghapus. Periksa koneksi.'));
        });
    });

    // ============================
    // DASHBOARD CHARTS (Batch G — Chart.js code-split, hanya bila ada canvas)
    // Data dari window.DASHBOARD_CHARTS (inline script dashboard/index).
    // ============================
    const chartData = window.DASHBOARD_CHARTS;
    if (chartData && (document.getElementById('chart-trend') || document.getElementById('chart-aging') || document.getElementById('chart-kritik'))) {
        const cssVar = (n) => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
        const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
        let charts = [];

        async function initDashboardCharts() {
            const { Chart, LineController, BarController, CategoryScale, LinearScale, PointElement, LineElement, BarElement, Filler, Tooltip, Legend } = await import('chart.js');
            Chart.register(LineController, BarController, CategoryScale, LinearScale, PointElement, LineElement, BarElement, Filler, Tooltip, Legend);
            charts.forEach((c) => c.destroy());
            charts = [];

            Chart.defaults.font.family = "'Inter', sans-serif";
            Chart.defaults.color = cssVar('--color-secondary') || '#666';
            const grid = cssVar('--color-outline-variant') || '#e5e7eb';
            const primary = cssVar('--color-primary') || '#6d28d9';
            const danger = cssVar('--color-danger-red') || '#dc2626';
            const amber = cssVar('--color-hutang-amber') || '#d97706';
            const slate = cssVar('--color-secondary') || '#666';
            const rp = (v) => 'Rp ' + Number(v).toLocaleString('id-ID');
            const base = {
                animation: reducedMotion ? false : { duration: 600 },
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
            };

            const trendEl = document.getElementById('chart-trend');
            if (trendEl) {
                const ctx = trendEl.getContext('2d');
                const grad = ctx.createLinearGradient(0, 0, 0, 256);
                grad.addColorStop(0, primary + '55');
                grad.addColorStop(1, primary + '00');
                const labels = chartData.trend.labels;
                charts.push(new Chart(trendEl, {
                    type: 'line',
                    data: {
                        labels,
                        datasets: [{
                            data: chartData.trend.values,
                            borderColor: primary,
                            backgroundColor: grad,
                            fill: true,
                            tension: 0.35,
                            pointRadius: labels.length > 60 ? 0 : 2,
                            pointBackgroundColor: primary,
                        }],
                    },
                    options: { ...base,
                        scales: {
                            x: { grid: { display: false }, ticks: { maxTicksLimit: 10 } },
                            y: { grid: { color: grid }, ticks: { maxTicksLimit: 6, callback: (v) => 'Rp ' + Intl.NumberFormat('id-ID', { notation: 'compact' }).format(v) } },
                        },
                        plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => rp(c.parsed.y) } } },
                    },
                }));
            }

            const agingEl = document.getElementById('chart-aging');
            if (agingEl) {
                charts.push(new Chart(agingEl, {
                    type: 'bar',
                    data: {
                        labels: chartData.aging.labels,
                        datasets: [{
                            data: chartData.aging.values,
                            backgroundColor: [danger, amber, slate],
                            borderRadius: 6,
                        }],
                    },
                    options: { ...base,
                        indexAxis: 'y',
                        scales: {
                            x: { grid: { color: grid }, ticks: { precision: 0 } },
                            y: { grid: { display: false } },
                        },
                        plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => c.parsed.x + ' invoice' } } },
                    },
                }));
            }

            const kritikEl = document.getElementById('chart-kritik');
            if (kritikEl) {
                const items = chartData.kritik;
                charts.push(new Chart(kritikEl, {
                    type: 'bar',
                    data: {
                        labels: items.map((it) => it.kode),
                        datasets: [{
                            data: items.map((it) => it.stok),
                            backgroundColor: items.map((it) => it.stok <= 0 ? danger : amber),
                            borderRadius: 6,
                        }],
                    },
                    options: { ...base,
                        indexAxis: 'y',
                        scales: {
                            x: { grid: { color: grid }, ticks: { precision: 0 } },
                            y: { grid: { display: false } },
                        },
                        plugins: { legend: { display: false },
                            tooltip: { callbacks: {
                                title: (cs) => items[cs[0].dataIndex].kode,
                                label: (c) => items[c.dataIndex].nama + ': ' + items[c.dataIndex].stok + ' ' + items[c.dataIndex].satuan,
                            } } },
                    },
                }));
            }
        }

        initDashboardCharts();
        document.getElementById('theme-toggle')?.addEventListener('click', () => setTimeout(initDashboardCharts, 50));
    }

    // ============================
    // DARK MODE TOGGLE
    // ============================
    const themeBtn = document.getElementById('theme-toggle');
    if (themeBtn) {
        themeBtn.addEventListener('click', () => {
            document.documentElement.classList.toggle('dark');
            localStorage.setItem('theme', document.documentElement.classList.contains('dark') ? 'dark' : 'light');
        });
    }

    // ============================
    // AJAX BULK DELETE
    // ============================
    document.querySelectorAll('[data-bulk-delete-btn]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const scope = btn.dataset.bulkDeleteBtn;
            const url = btn.dataset.bulkDeleteUrl;
            const checks = document.querySelectorAll('input.bulk-check[data-bulk="' + scope + '"]:checked');
            const ids = Array.from(checks).map(cb => cb.value);
            if (!ids.length) return;

            if (!window.confirm('Hapus ' + ids.length + ' item terpilih? Tindakan ini tidak bisa dibatalkan.')) return;

            const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
            const body = new URLSearchParams({ _token: csrf });
            ids.forEach(id => body.append('ids[]', id));

            fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: body,
            })
            .then(r => r.json())
            .then(data => {
                if (data.deleted?.length) {
                    data.deleted.forEach(id => {
                        const tr = document.querySelector('tr[data-id="' + id + '"]');
                        removeRow(tr);
                        const cb = document.querySelector('input.bulk-check[data-bulk="' + scope + '"][value="' + id + '"]');
                        if (cb) cb.closest('tr') || cb.remove();
                    });
                }
                showToast(data.message || 'Selesai.');
                // reset count badge
                const countEl = document.getElementById('bulk-delete-count-' + scope);
                if (countEl) countEl.textContent = '0';
                const allEl = document.getElementById('bulk-all-' + scope);
                if (allEl) allEl.checked = false;
                // cek tabel kosong
                checks.forEach(cb => cb.remove());
            })
            .catch(() => alert('Gagal menghapus. Periksa koneksi.'));
        });
    });

    // ============================
    // TOAST AUTO-DISMISS (partials/flash [data-toast], 6 dtk + progress bar CSS)
    // ============================
    document.querySelectorAll('[data-toast]').forEach((el) => {
        setTimeout(() => {
            el.classList.add('toast-hide');
            setTimeout(() => el.remove(), 400);
        }, 6000);
    });

    // ============================
    // IMPORT ERRORS MODAL (partials/import-errors-modal)
    // Persisten: TANPA data-toast sehingga tidak ikut auto-dismiss.
    // Auto-terbuka dari server (session import_errors); tutup eksplisit
    // via tombol Tutup/Mengerti, klik backdrop, atau ESC.
    // ============================
    const ieBackdrop = document.getElementById('import-errors-backdrop');
    if (ieBackdrop) {
        const tutupModalError = () => ieBackdrop.remove();
        ieBackdrop.querySelectorAll('[data-modal-close]').forEach((b) =>
            b.addEventListener('click', tutupModalError));
        ieBackdrop.addEventListener('click', (e) => {
            if (e.target === ieBackdrop) tutupModalError();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && document.body.contains(ieBackdrop)) tutupModalError();
        });

        const ieSearch = document.getElementById('import-errors-search');
        const ieItems = Array.from(ieBackdrop.querySelectorAll('[data-import-error-item]'));
        const ieEmpty = document.getElementById('import-errors-empty');
        const ieCount = document.getElementById('import-errors-count');
        const perbaruiHitung = (n) => {
            if (ieCount) ieCount.textContent = 'Menampilkan ' + n + ' dari ' + ieItems.length + ' masalah';
        };
        ieSearch?.addEventListener('input', () => {
            const kunci = ieSearch.value.trim().toLowerCase();
            let n = 0;
            ieItems.forEach((li) => {
                const cocok = kunci === '' || li.textContent.toLowerCase().includes(kunci);
                li.classList.toggle('hidden', !cocok);
                if (cocok) n++;
            });
            ieEmpty?.classList.toggle('hidden', n > 0);
            perbaruiHitung(n);
        });
        perbaruiHitung(ieItems.length);

        ieBackdrop.querySelector('[data-copy-import-errors]')?.addEventListener('click', (e) => {
            const btn = e.currentTarget;
            const teks = ieItems
                .map((li, i) => (i + 1) + '. ' + li.textContent.replace(/\s+/g, ' ').trim())
                .join('\n');
            const umpanBalik = (ok) => {
                const asli = btn.innerHTML;
                btn.innerHTML = ok
                    ? '<span class="material-symbols-outlined text-[16px]" aria-hidden="true">check</span> Tersalin!'
                    : '<span class="material-symbols-outlined text-[16px]" aria-hidden="true">error</span> Gagal menyalin';
                setTimeout(() => { btn.innerHTML = asli; }, 1800);
            };
            if (navigator.clipboard?.writeText) {
                navigator.clipboard.writeText(teks).then(() => umpanBalik(true), () => umpanBalik(false));
            } else {
                // Fallback browser lama: textarea sementara + execCommand.
                const ta = document.createElement('textarea');
                ta.value = teks;
                document.body.appendChild(ta);
                ta.select();
                let ok = false;
                try { ok = document.execCommand('copy'); } catch { ok = false; }
                ta.remove();
                umpanBalik(ok);
            }
        });
    }

    // ============================
    // FILE PICKER (label-button + nama file; input file sr-only)
    // ============================
    document.addEventListener('change', (e) => {
        const input = e.target.closest?.('input[type="file"]');
        if (!input) return;
        const nameEl = input.closest('form')?.querySelector('[data-filename]');
        if (!nameEl) return;
        nameEl.textContent = input.files?.length
            ? Array.from(input.files).map((f) => f.name).join(', ')
            : 'Belum ada file dipilih';
    });

    // ============================
    // SUBMIT LOADING STATE (spinner + disabled, kecuali GET/AJAX-delete/opt-out)
    // ============================
    document.querySelectorAll('form').forEach((form) => {
        if (form.method.toUpperCase() === 'GET') return;
        if (form.hasAttribute('data-delete-ajax') || form.hasAttribute('data-no-loading')) return;
        form.addEventListener('submit', (e) => {
            const btn = (e.submitter && e.submitter.matches('button, input'))
                ? e.submitter
                : form.querySelector('button[type="submit"], input[type="submit"]');
            if (!btn || btn.disabled) return;
            btn.classList.add('is-loading');
            btn.disabled = true;
            // Pengaman: aktifkan lagi bila navigasi batal/validasi klien menahan submit.
            setTimeout(() => { btn.classList.remove('is-loading'); btn.disabled = false; }, 10000);
        });
    });

    // ============================
    // COMBOBOX — select[data-combobox] jadi searchable dropdown (tanpa dependency)
    // ============================
    (function initCombobox() {
        const MAX_RENDER = 100;
        const esc = (str) => String(str).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const norm = (str) => String(str).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
        let listSeq = 0;

        function highlight(label, q) {
            const tokens = norm(q).split(/\s+/).filter(Boolean);
            if (!tokens.length) return esc(label);
            const lower = label.toLowerCase();
            let idx = -1, len = 0;
            tokens.forEach((t) => {
                const i = lower.indexOf(t);
                if (i !== -1 && (idx === -1 || i < idx)) { idx = i; len = t.length; }
            });
            if (idx === -1) return esc(label);
            return esc(label.slice(0, idx)) + '<mark class="combo-mark">' + esc(label.slice(idx, idx + len)) + '</mark>' + esc(label.slice(idx + len));
        }

        document.querySelectorAll('select[data-combobox]').forEach((select) => {
            if (select.dataset.comboboxReady === '1') return;
            select.dataset.comboboxReady = '1';

            const isRequired = select.hasAttribute('required');
            const placeholder = select.dataset.placeholder || 'Cari…';
            const emptyText = select.dataset.emptyText || 'Tidak ada hasil.';
            const extraInputClass = select.dataset.inputClass || '';

            const options = Array.from(select.options).map((o) => ({
                value: o.value,
                label: o.textContent.trim(),
                disabled: o.disabled,
            }));
            const emptyOpt = options.find((o) => o.value === '');
            const includeEmpty = !isRequired && !!emptyOpt;

            // Wrapper (dari <x-combobox>; bila select polos, bungkus otomatis)
            let wrap = select.closest('.combo-wrap');
            if (!wrap) {
                wrap = document.createElement('span');
                wrap.className = 'combo-wrap';
                select.classList.forEach((c) => { if (/^(w-|md:w-|min-w-|max-w-)/.test(c)) wrap.classList.add(c); });
                select.parentNode.insertBefore(wrap, select);
                wrap.appendChild(select);
            }
            wrap.classList.add('combo-enhanced');
            select.classList.add('combo-native');
            if (isRequired) {
                // required dipindah ke input tampak (select hidden tak bisa difokus browser)
                select.required = false;
                select.dataset.requiredOriginal = '1';
            }

            const control = document.createElement('div');
            control.className = 'combo-control';

            const input = document.createElement('input');
            input.type = 'text';
            input.className = ('input combo-input ' + extraInputClass).trim();
            input.autocomplete = 'off';
            input.spellcheck = false;
            input.placeholder = placeholder;
            input.setAttribute('role', 'combobox');
            input.setAttribute('aria-autocomplete', 'list');
            input.setAttribute('aria-expanded', 'false');
            if (isRequired) { input.required = true; input.setAttribute('aria-required', 'true'); }
            const ariaLabel = select.getAttribute('aria-label') || select.getAttribute('title');
            if (ariaLabel) input.setAttribute('aria-label', ariaLabel);

            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'combo-clear hidden';
            clearBtn.setAttribute('aria-label', 'Kosongkan pilihan');
            clearBtn.title = 'Kosongkan';
            clearBtn.innerHTML = '<span class="material-symbols-outlined text-[16px]" aria-hidden="true">close</span>';

            const caret = document.createElement('span');
            caret.className = 'combo-caret material-symbols-outlined';
            caret.setAttribute('aria-hidden', 'true');
            caret.textContent = 'expand_more';

            control.append(input, clearBtn, caret);
            wrap.appendChild(control);

            const listId = 'combo-list-' + (++listSeq);
            input.setAttribute('aria-controls', listId);
            const list = document.createElement('div');
            list.id = listId;
            list.className = 'combo-list hidden';
            list.setAttribute('role', 'listbox');
            document.body.appendChild(list);

            let rendered = [];
            let activeIdx = -1;

            const selectedOption = () => options.find((o) => o.value === select.value);

            function updateClear() {
                const show = select.value !== '' || input.value !== '';
                clearBtn.classList.toggle('hidden', !show);
            }

            function syncFromSelect() {
                const cur = selectedOption();
                input.value = cur && cur.value !== '' ? cur.label : '';
                input.setCustomValidity('');
                updateClear();
            }

            function positionList() {
                const r = input.getBoundingClientRect();
                const vw = window.innerWidth;
                const vh = window.innerHeight;
                const width = Math.min(Math.max(r.width, 240), vw - 16);
                const left = Math.max(8, Math.min(r.left, vw - width - 8));
                const spaceBelow = vh - r.bottom - 8;
                const spaceAbove = r.top - 8;
                const want = Math.min(320, Math.max(140, rendered.length * 34 + 10));
                list.style.width = width + 'px';
                list.style.left = left + 'px';
                if (spaceBelow >= want || spaceBelow >= spaceAbove) {
                    list.style.top = (r.bottom + 4) + 'px';
                    list.style.bottom = 'auto';
                    list.style.maxHeight = Math.max(120, Math.min(320, spaceBelow - 4)) + 'px';
                } else {
                    list.style.top = 'auto';
                    list.style.bottom = (vh - r.top + 4) + 'px';
                    list.style.maxHeight = Math.max(120, Math.min(320, spaceAbove - 4)) + 'px';
                }
            }

            function render(query) {
                const q = norm(query);
                const tokens = q.split(/\s+/).filter(Boolean);
                let items = options.filter((o) => !o.disabled && (o.value !== '' || includeEmpty));
                if (tokens.length) {
                    items = items.filter((o) => tokens.every((t) => norm(o.label).includes(t)));
                } else if (includeEmpty && emptyOpt) {
                    items = [emptyOpt, ...items.filter((o) => o !== emptyOpt)];
                }
                const total = items.length;
                rendered = items.slice(0, MAX_RENDER);
                activeIdx = -1;
                input.setAttribute('aria-activedescendant', '');

                if (total === 0) {
                    list.innerHTML = '<div class="combo-foot">' + esc(emptyText) + '</div>';
                    return;
                }
                const html = rendered.map((o, i) => {
                    const sel = o.value === select.value ? 'true' : 'false';
                    const emptyCls = o.value === '' ? ' combo-option-empty' : '';
                    return '<button type="button" class="combo-option' + emptyCls + '" role="option" id="' + listId + '-op' + i + '" data-idx="' + i + '" aria-selected="' + sel + '">'
                        + '<span>' + highlight(o.label, tokens.length ? query : '') + '</span></button>';
                }).join('');
                const foot = total > rendered.length
                    ? '<div class="combo-foot">Menampilkan ' + rendered.length + ' dari ' + total + ' — ketik untuk mempersempit</div>'
                    : '';
                list.innerHTML = html + foot;
            }

            function setActive(i) {
                if (i < 0 || i >= rendered.length) return;
                activeIdx = i;
                list.querySelectorAll('.combo-option').forEach((el) => el.classList.toggle('combo-active', Number(el.dataset.idx) === i));
                const el = list.querySelector('.combo-option[data-idx="' + i + '"]');
                if (el) {
                    input.setAttribute('aria-activedescendant', el.id);
                    el.scrollIntoView({ block: 'nearest' });
                }
            }

            function isOpen() { return !list.classList.contains('hidden'); }

            function open() {
                render(input.value);
                list.classList.remove('hidden');
                input.setAttribute('aria-expanded', 'true');
                positionList();
            }

            function close(revert) {
                if (!isOpen()) return;
                list.classList.add('hidden');
                input.setAttribute('aria-expanded', 'false');
                activeIdx = -1;
                if (revert) syncFromSelect();
            }

            function choose(item) {
                if (!item) return;
                select.value = item.value;
                input.value = item.value === '' ? '' : item.label;
                input.setCustomValidity('');
                updateClear();
                close(false);
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }

            input.addEventListener('focus', () => open());
            input.addEventListener('click', () => { if (!isOpen()) open(); });

            input.addEventListener('input', () => {
                // mengetik membatalkan pilihan sebelumnya sampai item dipilih
                if (select.value !== '') select.value = '';
                input.setCustomValidity(input.value.trim() !== '' ? 'Pilih dari daftar yang tersedia.' : '');
                updateClear();
                if (!isOpen()) open(); else { render(input.value); positionList(); }
            });

            input.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (!isOpen()) open();
                    if (!rendered.length) return;
                    const next = e.key === 'ArrowDown'
                        ? (activeIdx < 0 ? 0 : Math.min(activeIdx + 1, rendered.length - 1))
                        : (activeIdx < 0 ? rendered.length - 1 : Math.max(activeIdx - 1, 0));
                    setActive(next);
                } else if (e.key === 'Enter') {
                    if (isOpen() && activeIdx >= 0 && rendered[activeIdx]) {
                        e.preventDefault();
                        choose(rendered[activeIdx]);
                    }
                } else if (e.key === 'Escape') {
                    if (isOpen()) { e.preventDefault(); close(true); }
                } else if (e.key === 'Tab') {
                    close(true);
                }
            });

            input.addEventListener('blur', () => {
                setTimeout(() => { if (isOpen()) close(true); }, 140);
            });

            clearBtn.addEventListener('mousedown', (e) => e.preventDefault());
            clearBtn.addEventListener('click', () => {
                select.value = '';
                input.value = '';
                input.setCustomValidity('');
                updateClear();
                select.dispatchEvent(new Event('change', { bubbles: true }));
                close(false);
                input.focus();
                open();
            });

            caret.addEventListener('mousedown', (e) => e.preventDefault());
            caret.addEventListener('click', () => {
                if (isOpen()) {
                    close(true);
                } else {
                    input.focus();
                    if (!isOpen()) open();
                }
            });

            // Cegah blur saat klik opsi, lalu pilih
            list.addEventListener('mousedown', (e) => e.preventDefault());
            list.addEventListener('click', (e) => {
                const el = e.target.closest('.combo-option');
                if (!el) return;
                const item = rendered[Number(el.dataset.idx)];
                if (!item || item.disabled) return;
                input.focus();
                choose(item);
            });

            document.addEventListener('mousedown', (e) => {
                if (!isOpen()) return;
                if (wrap.contains(e.target) || list.contains(e.target)) return;
                close(true);
            });

            const reposition = () => { if (isOpen()) positionList(); };
            window.addEventListener('resize', reposition);
            window.addEventListener('scroll', reposition, true);

            const form = select.closest('form');
            if (form) form.addEventListener('reset', () => setTimeout(syncFromSelect, 0));

            syncFromSelect();
        });
    })();

});
