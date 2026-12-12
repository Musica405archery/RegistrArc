// RegistrArc - assets/js/dashboard.js (scripts de dashboard.php)
//
// Tableau de bord en deux vues, dessiné en SVG sans bibliothèque externe :
// - Greffe : en bref, passage au greffe par départ, qui vient, outils
// - Trésorier : en bref, caisse, recettes, banque et factures, fin du concours
// Chaque vue est faite de parties numérotées et repliables (dashboard.php) ;
// ce script remplit leurs emplacements data-viz-tiles et data-viz-cards.
// Le filtre Départ s'applique aux deux vues ; chaque graphique a sa vue
// tableau (mêmes données, sans survol). Données : lib/registrarc_dashboard.inc.php
//
// Les noms (clubs, catégories, opérateurs) sont insérés avec textContent, jamais en HTML.

(function () {
    const dataEl = document.getElementById('rgVizData');
    const root = document.getElementById('rgViz');

    if (!dataEl || !root) {
        return;
    }

    const data = JSON.parse(dataEl.textContent);
    const SVG_NS = 'http://www.w3.org/2000/svg';
    const PAGE_KEY = 'RegistrArcDashboardPage';
    const state = { page: 'greffe', session: '*', views: {} };

    try {
        const saved = localStorage.getItem(PAGE_KEY);

        if (saved === 'greffe' || saved === 'tresorier' || saved === 'envois') {
            state.page = saved;
        }
    } catch (e) {
        // stockage indisponible : page Greffe par défaut
    }

    // dashboard.php?page=tresorier (retour après un formulaire de la caisse)
    const askedPage = new URLSearchParams(window.location.search).get('page');

    if (askedPage === 'greffe' || askedPage === 'tresorier' || askedPage === 'envois') {
        state.page = askedPage;
    }

    // Blocs de la page affichés seulement avec leur onglet (la caisse avec Trésorier)
    const pageBlocks = Array.prototype.slice.call(document.querySelectorAll('[data-dashboard-page]'));

    // -----------------------------------------------------------------------
    // Formats
    // -----------------------------------------------------------------------
    // Séparateur de milliers : espace insécable classique (l'espace fine du format
    // français ne s'affiche pas avec toutes les polices des graphiques)
    function numberFormat(options) {
        const f = new Intl.NumberFormat('fr-FR', options);

        return { format: function (v) { return f.format(v).replace(/\u202f/g, '\u00a0'); } };
    }

    const nf0 = numberFormat({ maximumFractionDigits: 0 });
    const nf1 = numberFormat({ maximumFractionDigits: 1 });
    const nf2 = numberFormat({ minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function euro(v) {
        return (Math.abs(v - Math.round(v)) < 0.005 ? nf0.format(Math.round(v)) : nf2.format(v)) + ' €';
    }

    function signedEuro(v) {
        return (v > 0 ? '+' : v < 0 ? '−' : '') + euro(Math.abs(v));
    }

    function compact(v) {
        return Math.abs(v) >= 1000 ? nf1.format(v / 1000) + ' k' : nf0.format(v);
    }

    // Une mesure : comment écrire une valeur, une graduation, et si elle est entière
    const FMT = {
        euro: { v: euro, tick: function (t) { return compact(t) + (Math.abs(t) >= 1000 ? '€' : ' €'); }, integer: false },
        count: { v: function (n) { return nf0.format(n); }, tick: compact, integer: true }
    };

    function plural(n, one, many) {
        return nf0.format(n) + ' ' + (n > 1 ? many : one);
    }

    function percent(part, total) {
        return total > 0 ? Math.round(part * 100 / total) : 0;
    }

    function sessionLabel(s) {
        return s === '' ? 'Sans départ' : 'Départ ' + s;
    }

    function modeLabel(code) {
        return (data.modes && data.modes[code]) || code || 'Non précisé';
    }

    const OPERATION_LABELS = { payment: 'Encaissement', cancel: 'Annulation', refund: 'Remboursement', refund_cancel: 'Remboursement annulé' };

    function parseDate(s) {
        const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/.exec(s || '');

        return m ? new Date(+m[1], m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0)).getTime() : NaN;
    }

    const dateFull = new Intl.DateTimeFormat('fr-FR', { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
    const dateDay = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: '2-digit' });
    const dateTime = new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' });

    // -----------------------------------------------------------------------
    // Petits outils DOM / SVG
    // -----------------------------------------------------------------------
    function el(tag, attrs, text) {
        const node = document.createElement(tag);

        Object.keys(attrs || {}).forEach(function (k) {
            node.setAttribute(k, attrs[k]);
        });

        if (text !== undefined) {
            node.textContent = text;
        }

        return node;
    }

    function svg(tag, attrs, text) {
        const node = document.createElementNS(SVG_NS, tag);

        Object.keys(attrs || {}).forEach(function (k) {
            node.setAttribute(k, attrs[k]);
        });

        if (text !== undefined) {
            node.textContent = text;
        }

        return node;
    }

    const measureCtx = document.createElement('canvas').getContext('2d');

    function textWidth(text, size) {
        measureCtx.font = (size || 12) + 'px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';

        return measureCtx.measureText(text).width;
    }

    function fitText(text, max, size) {
        if (textWidth(text, size) <= max) {
            return text;
        }

        let s = text;

        while (s.length > 1 && textWidth(s + '…', size) > max) {
            s = s.slice(0, -1);
        }

        return s.trimEnd() + '…';
    }

    function niceStep(max, count) {
        const raw = max / Math.max(1, count);
        const pow = Math.pow(10, Math.floor(Math.log10(raw)));
        const n = raw / pow;

        return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * pow;
    }

    function niceTicks(max, count, integer) {
        if (!(max > 0)) {
            return { max: 1, ticks: [0, 1] };
        }

        let step = niceStep(max, count);

        // Des engagements ou des opérations se comptent en entiers
        if (integer) {
            step = Math.max(1, step === 2.5 ? 2 : Math.ceil(step));
        }

        const top = Math.ceil(max / step) * step;
        const ticks = [];

        for (let v = 0; v <= top + step / 2; v += step) {
            ticks.push(Math.round(v * 100) / 100);
        }

        return { max: top, ticks: ticks };
    }

    // Barre horizontale : bout arrondi de 4px côté valeur, carrée côté base
    function barPath(x, y, w, h, rounded) {
        const r = rounded ? Math.min(4, w, h / 2) : 0;

        return 'M' + x + ',' + y
            + 'H' + (x + w - r)
            + (r ? 'Q' + (x + w) + ',' + y + ' ' + (x + w) + ',' + (y + r) : '')
            + 'V' + (y + h - r)
            + (r ? 'Q' + (x + w) + ',' + (y + h) + ' ' + (x + w - r) + ',' + (y + h) : '')
            + 'H' + x + 'Z';
    }

    // -----------------------------------------------------------------------
    // Infobulle (une par carte) : la valeur d'abord, le libellé ensuite
    // -----------------------------------------------------------------------
    function tooltip(card) {
        let tip = card.querySelector('.rg-viz-tip');

        if (!tip) {
            tip = el('div', { class: 'rg-viz-tip', role: 'status' });
            tip.hidden = true;
            card.appendChild(tip);
        }

        return {
            show: function (title, rows, footer, x, y) {
                tip.textContent = '';
                tip.appendChild(el('div', { class: 'rg-viz-tip-title' }, title));

                rows.forEach(function (row) {
                    const line = el('div', { class: 'rg-viz-tip-row' });

                    if (row.color) {
                        const key = el('span', { class: 'rg-viz-tip-key' });
                        key.style.background = row.color;
                        line.appendChild(key);
                    }

                    line.appendChild(el('strong', {}, row.value));
                    line.appendChild(el('span', {}, row.label));
                    tip.appendChild(line);
                });

                if (footer) {
                    tip.appendChild(el('div', { class: 'rg-viz-tip-foot' }, footer));
                }

                tip.hidden = false;

                const cardBox = card.getBoundingClientRect();
                const w = tip.offsetWidth;
                const h = tip.offsetHeight;
                let left = x + 14;
                let top = y - h - 10;

                if (left + w > cardBox.width - 8) {
                    left = x - w - 14;
                }

                if (top < 8) {
                    top = y + 16;
                }

                tip.style.left = Math.max(8, left) + 'px';
                tip.style.top = top + 'px';
            },
            hide: function () {
                tip.hidden = true;
            }
        };
    }

    function pointIn(card, clientX, clientY) {
        const box = card.getBoundingClientRect();

        return { x: clientX - box.left, y: clientY - box.top };
    }

    // -----------------------------------------------------------------------
    // Données : opérations de caisse dans l'ordre du temps, puis calculs
    // pour le départ choisi
    // -----------------------------------------------------------------------
    const OPS = data.journal
        .map(function (op, i) {
            return {
                t: parseDate(op[0]), i: i, type: op[1], amount: op[2], method: op[3],
                session: op[4], operator: op[5]
            };
        })
        .filter(function (op) {
            return !isNaN(op.t);
        })
        .sort(function (a, b) {
            return a.t - b.t || a.i - b.i;
        });


    function add(map, key, fields) {
        const g = map[key] || (map[key] = {});

        Object.keys(fields).forEach(function (k) {
            g[k] = (g[k] || 0) + fields[k];
        });

        return g;
    }

    function compute() {
        const R = data.records.filter(function (r) { return inSession(r.s); });
        const J = OPS.filter(function (op) { return inSession(op.session); });
        // Engagements supprimés d'I@nseo (gardés pour leur paiement) : comptés dans
        // l'argent encaissé seulement, plus dans les archers ni le passage au greffe
        const A = {
            R: R.filter(function (r) { return !r.rm; }),
            J: J,
            counts: { paid: 0, due: 0, free: 0, refunded: 0 },
            collected: 0,
            remaining: 0,
            archers: {},          // archer => tranche d'âge
            payingArchers: {},
            clubArchers: {},      // club => { archer: true }
            sessions: {},
            categories: {},
            clubs: {},
            modes: {},
            tarifs: {},
            checked: 0,           // engagements passés au greffe
            absent: 0,            // engagements signalés absents (Kiosk)
            removed: 0,           // engagements supprimés d'I@nseo, gardés pour leur paiement
            unassigned: 0,
            upgraded: 0,
            special: 0,
            notes: 0,
            chequesPending: { count: 0, amount: 0 },
            faces: {},            // blason => archers présents (absents exclus)
            armes: {},            // arme => { F, H, X } (X : sexe inconnu)
            checkins: [],         // heures de passage au greffe
            dueChecked: 0,        // passés au greffe sans avoir payé
            perArcher: {},        // archer => nombre d'engagements
            places: { capacity: 0, taken: 0, absent: 0, sessions: 0 }
        };

        R.forEach(function (r) {
            const paid = r.st === 'paid' ? 1 : 0;
            const due = r.st === 'due' ? 1 : 0;
            const other = paid || due ? 0 : 1;

            if (r.rm) {
                A.removed++;
                A.collected += r.p;

                if (paid) {
                    add(A.modes, r.m, { amount: r.p, count: 1 });

                    if (r.m === 'CHQ' && !r.dep) {
                        A.chequesPending.count++;
                        A.chequesPending.amount += r.p;
                    }
                }

                add(A.sessions, r.s, { collected: r.p });
                return;
            }

            A.counts[r.st]++;
            A.collected += r.p;
            A.remaining += r.d;
            A.archers[r.a] = r.age;
            (A.clubArchers[r.c] || (A.clubArchers[r.c] = {}))[r.a] = true;

            if (paid) {
                A.payingArchers[r.a] = true;
                add(A.modes, r.m, { amount: r.p, count: 1 });

                if (r.m === 'CHQ' && !r.dep) {
                    A.chequesPending.count++;
                    A.chequesPending.amount += r.p;
                }
            }

            add(A.sessions, r.s, { paid: paid, due: due, other: other, collected: r.p, remaining: r.d, checked: r.ci ? 1 : 0, absent: r.ab ? 1 : 0, count: 1 });
            A.checked += r.ci ? 1 : 0;
            A.absent += r.ab ? 1 : 0;
            add(A.categories, r.cat, { count: 1 });
            add(A.clubs, r.c, { count: 1, due: due, remaining: r.d });

            if (paid || due) {
                add(A.tarifs, r.t, { collected: r.p, remaining: r.d, count: 1 });
            }

            A.unassigned += r.u;
            A.upgraded += r.up;
            A.special += r.t !== 'Standard' ? 1 : 0;
            A.notes += r.n;
            A.dueChecked += r.ci && due ? 1 : 0;
            A.perArcher[r.a] = (A.perArcher[r.a] || 0) + 1;
            add(A.armes, r.dv || '', { F: r.sx === 'F' ? 1 : 0, H: r.sx === 'H' ? 1 : 0, X: r.sx ? 0 : 1 });

            if (!r.ab) {
                add(A.faces, String(r.f), { count: 1 });
            }

            if (r.ct) {
                A.checkins.push(r.ct);
            }
        });

        // Places des départs réglés dans I@nseo : [capacité, prises, absents]
        Object.keys(data.places || {}).forEach(function (s) {
            if (inSession(s)) {
                const p = data.places[s];
                A.places.capacity += p[0];
                A.places.taken += p[1];
                A.places.absent += p[2];
                A.places.sessions++;
            }
        });

        A.expected = A.collected + A.remaining;
        A.refunded = J.reduce(function (s, op) { return s + (op.type === 'refund' ? -op.amount : 0); }, 0);

        return A;
    }

    // Classement décroissant puis par nom, toutes les lignes (aucun regroupement en « Autres »)
    function ranked(rows) {
        return rows.sort(function (a, b) {
            return b.values.reduce(sum, 0) - a.values.reduce(sum, 0) || a.label.localeCompare(b.label, 'fr');
        });
    }

    function inSession(s) {
        return state.session === '*' || s === state.session;
    }

    function bySessionOrder(a, b) {
        return a.localeCompare(b, 'fr', { numeric: true });
    }

    // Passages au greffe par quart d'heure : [{ key: 'AAAA-MM-JJ HH:MM', count }], dans l'ordre
    function checkinSlots(A) {
        const slots = {};

        A.checkins.forEach(function (t) {
            const m = /^(\d{4}-\d{2}-\d{2}) (\d{2}):(\d{2})/.exec(t);

            if (m) {
                const key = m[1] + ' ' + m[2] + ':' + String(Math.floor(Number(m[3]) / 15) * 15).padStart(2, '0');
                slots[key] = (slots[key] || 0) + 1;
            }
        });

        return Object.keys(slots).sort().map(function (key) {
            return { key: key, count: slots[key] };
        });
    }

    // « 8h15 – 8h30 », précédé du jour si le greffe a ouvert plusieurs jours
    function slotLabel(key, withDay) {
        const h = Number(key.slice(11, 13));
        const m = Number(key.slice(14, 16));
        const end = h * 60 + m + 15;
        const hm = function (hh, mm) { return hh + 'h' + String(mm).padStart(2, '0'); };
        const label = hm(h, m) + ' – ' + hm(Math.floor(end / 60) % 24, end % 60);

        if (!withDay) {
            return label;
        }

        const day = new Date(key.slice(0, 10) + 'T12:00:00');

        return day.toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric' }) + ' · ' + label;
    }

    function sum(a, b) {
        return a + b;
    }

    // -----------------------------------------------------------------------
    // Tuiles de chiffres clés
    // tiles : [{ label, value, sub, warn, meter }]
    // -----------------------------------------------------------------------
    function renderTiles(container, tiles) {
        const grid = el('div', { class: 'rg-viz-tiles' });

        tiles.forEach(function (t) {
            const tile = el('div', { class: 'rg-viz-tile' + (t.warn ? ' is-warn' : '') });
            tile.appendChild(el('div', { class: 'rg-viz-tile-label' }, t.label));

            const value = el('div', { class: 'rg-viz-tile-value' });

            if (t.warn) {
                value.appendChild(el('span', { class: 'rg-viz-warn-icon', 'aria-label': 'À vérifier', title: 'À vérifier' }, '⚠'));
            }

            value.appendChild(document.createTextNode(t.value));
            tile.appendChild(value);

            if (t.meter !== undefined) {
                const meter = el('div', { class: 'rg-viz-meter', role: 'meter', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': String(t.meter), 'aria-label': t.label });
                const fill = el('span', {});
                fill.style.width = Math.min(100, t.meter) + '%';
                meter.appendChild(fill);
                tile.appendChild(meter);
            }

            if (t.sub) {
                tile.appendChild(el('div', { class: 'rg-viz-tile-sub' }, t.sub));
            }

            grid.appendChild(tile);
        });

        container.appendChild(grid);
    }

    // -----------------------------------------------------------------------
    // Barres horizontales (empilées si plusieurs séries)
    // rows : [{ label, title, values: [..], extra: [{ value, label }], onSelect, valueLabel }]
    // valueLabel : texte au bout de la barre à la place du total
    // -----------------------------------------------------------------------
    function renderBars(card, body, rows, series, opts) {
        const fmt = opts.format;
        const tip = tooltip(card);
        const width = Math.max(260, body.clientWidth);
        const band = 32;
        const thick = 20;
        const axisBand = 26;
        const valueSpace = 76;
        const labelMax = Math.min(220, Math.round(width * 0.38));
        // Colonne des libellés : la largeur du plus long (+ marge), plafonnée
        const labelWidth = Math.min(labelMax, Math.ceil(Math.max.apply(null, rows.map(function (r) {
            return textWidth(r.label, 12);
        }).concat([40]))) + 20);
        const plotX = labelWidth;
        const plotW = width - labelWidth - valueSpace;
        const totals = rows.map(function (r) {
            return r.values.reduce(sum, 0);
        });
        const scale = niceTicks(Math.max.apply(null, totals.concat([0])), Math.max(2, Math.floor(plotW / 90)), fmt.integer);
        const x = function (v) { return plotX + v / scale.max * plotW; };
        const height = rows.length * band + axisBand;

        if (series.length > 1) {
            body.appendChild(legend(series));
        }

        const chart = svg('svg', {
            width: width,
            height: height,
            viewBox: '0 0 ' + width + ' ' + height,
            role: 'img',
            'aria-label': card.querySelector('h2').textContent + ' : ' + rows.map(function (r, i) { return r.label + ' ' + fmt.v(totals[i]); }).join(', ')
        });

        // Grille et axe : traits fins, en retrait
        scale.ticks.forEach(function (t) {
            chart.appendChild(svg('line', { x1: x(t), x2: x(t), y1: 0, y2: rows.length * band, class: t === 0 ? 'rg-viz-axis' : 'rg-viz-grid' }));
            chart.appendChild(svg('text', { x: x(t), y: rows.length * band + 17, class: 'rg-viz-tick', 'text-anchor': 'middle' }, fmt.tick(t)));
        });

        rows.forEach(function (row, i) {
            const y = i * band + (band - thick) / 2;
            const group = svg('g', { class: 'rg-viz-row' + (row.onSelect ? ' is-clickable' : ''), tabindex: '0' });
            group.appendChild(svg('rect', { x: 0, y: i * band, width: width, height: band, class: 'rg-viz-hit' }));
            group.appendChild(svg('text', { x: labelWidth - 10, y: i * band + band / 2 + 4, class: 'rg-viz-cat', 'text-anchor': 'end' }, fitText(row.label, labelWidth - 12, 12)));

            // Segments : 2px de fond entre deux segments, bout arrondi sur le dernier
            let acc = 0;
            const last = row.values.reduce(function (l, v, j) { return v > 0 ? j : l; }, -1);

            row.values.forEach(function (v, j) {
                if (!(v > 0)) {
                    return;
                }

                const x0 = x(acc);
                let w = x(acc + v) - x0;
                acc += v;

                if (j !== last) {
                    w = Math.max(0, w - 2);
                }

                if (w > 0) {
                    const path = svg('path', { d: barPath(x0, y, w, thick, j === last), class: 'rg-viz-bar' });
                    path.style.fill = series[j].color;
                    group.appendChild(path);
                }
            });

            group.appendChild(svg('text', { x: x(totals[i]) + 6, y: i * band + band / 2 + 4, class: 'rg-viz-value' }, row.valueLabel || fmt.v(totals[i])));

            const show = function (px, py) {
                const lines = series.map(function (s, j) {
                    return { value: fmt.v(row.values[j]), label: s.name, color: series.length > 1 ? s.color : null };
                }).concat(row.extra || []);

                tip.show(
                    row.title || row.label,
                    lines,
                    (series.length > 1 ? 'Total : ' + fmt.v(totals[i]) : '') + (row.onSelect ? (series.length > 1 ? ' · ' : '') + 'cliquer pour filtrer' : ''),
                    px, py
                );
            };

            group.addEventListener('pointermove', function (ev) {
                const p = pointIn(card, ev.clientX, ev.clientY);
                show(p.x, p.y);
            });
            group.addEventListener('pointerleave', tip.hide);
            group.addEventListener('focus', function () {
                const box = group.getBoundingClientRect();
                const p = pointIn(card, box.left + x(totals[i]), box.top);
                show(p.x, p.y + band / 2);
            });
            group.addEventListener('blur', tip.hide);

            if (row.onSelect) {
                group.addEventListener('click', row.onSelect);
                group.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter' || ev.key === ' ') {
                        ev.preventDefault();
                        row.onSelect();
                    }
                });
            }

            chart.appendChild(group);
        });

        body.appendChild(chart);
    }

    function legend(series) {
        const box = el('div', { class: 'rg-viz-legend' });

        series.forEach(function (s) {
            const item = el('span', { class: 'rg-viz-legend-item' });
            const key = el('i', { class: 'rg-viz-key', 'aria-hidden': 'true' });
            key.style.background = s.color;
            item.appendChild(key);
            item.appendChild(document.createTextNode(s.name));
            box.appendChild(item);
        });

        return box;
    }

    function table(headers, rows, numericFrom) {
        const wrap = el('div', { class: 'rg-table-wrap rg-viz-table' });
        const t = el('table', { class: 'rg-table' });
        const head = el('tr');

        headers.forEach(function (h, i) {
            head.appendChild(el('th', i >= numericFrom ? { class: 'right' } : {}, h));
        });

        t.appendChild(el('thead')).appendChild(head);
        const tbody = t.appendChild(el('tbody'));

        rows.forEach(function (r) {
            const tr = el('tr');

            r.forEach(function (cell, i) {
                tr.appendChild(el('td', i >= numericFrom ? { class: 'right num' } : {}, cell));
            });

            tbody.appendChild(tr);
        });

        if (!rows.length) {
            tbody.appendChild(el('tr')).appendChild(el('td', { colspan: String(headers.length), class: 'rg-muted' }, 'Aucune donnée.'));
        }

        wrap.appendChild(t);

        return wrap;
    }

    function empty(body, text) {
        body.appendChild(el('p', { class: 'rg-viz-empty' }, text));
    }

    // Graphique en barres ou son tableau, selon le bouton de la carte
    function barsOrTable(card, body, asTable, rows, series, opts) {
        if (asTable) {
            const extraHeaders = rows.length && rows[0].extra ? rows[0].extra.map(function (e) { return e.label; }) : [];

            body.appendChild(table([opts.header].concat(series.map(function (s) { return s.name; }), series.length > 1 ? ['Total'] : [], extraHeaders), rows.map(function (r) {
                return [r.title || r.label]
                    .concat(r.values.map(opts.format.v))
                    .concat(series.length > 1 ? [opts.format.v(r.values.reduce(sum, 0))] : [])
                    .concat((r.extra || []).map(function (e) { return e.value; }));
            }), 1));
            return;
        }

        if (!rows.length) {
            empty(body, opts.empty || 'Aucune donnée.');
            return;
        }

        renderBars(card, body, rows, series, opts);
    }

    const COLOR = { paid: 'var(--viz-series-1)', due: 'var(--viz-series-2)', other: 'var(--viz-other)' };

    // -----------------------------------------------------------------------
    // Page Greffe : qui est inscrit, où, et ce qu'il faut vérifier
    // -----------------------------------------------------------------------
    function greffeTiles(A) {
        const archers = Object.keys(A.archers);
        const jeunes = archers.filter(function (a) { return A.archers[a] === 'jeunes'; }).length;
        const clubs = Object.keys(A.clubArchers).length;
        const pct = percent(A.checked, A.R.length);
        const toCheck = A.unassigned + A.upgraded + A.absent + A.notes;
        const checks = [];
        const multi = Object.keys(A.perArcher).filter(function (a) { return A.perArcher[a] > 1; }).length;
        const waiting = Math.max(0, A.R.length - A.checked - A.absent);
        const free = Math.max(0, A.places.capacity - A.places.taken);

        if (A.unassigned) {
            checks.push(plural(A.unassigned, 'sans cible', 'sans cible'));
        }

        if (A.upgraded) {
            checks.push(plural(A.upgraded, 'surclassé', 'surclassés'));
        }

        if (A.absent) {
            checks.push(plural(A.absent, 'absent', 'absents'));
        }

        if (A.notes) {
            checks.push(plural(A.notes, 'note pour le greffe', 'notes pour le greffe'));
        }

        const tiles = [
            { label: 'Archers', value: nf0.format(archers.length), sub: plural(jeunes, 'jeune', 'jeunes') + ' · ' + plural(archers.length - jeunes, 'adulte', 'adultes') + ' · ' + plural(clubs, 'club', 'clubs') },
            { label: 'Engagements', value: nf0.format(A.R.length), sub: plural(A.counts.free, 'gratuit', 'gratuits') + ' · ' + plural(A.counts.refunded, 'remboursé', 'remboursés') + (multi ? ' · ' + plural(multi, 'archer sur plusieurs départs', 'archers sur plusieurs départs') : '') },
            { label: 'Passés au greffe', value: nf0.format(A.checked) + ' / ' + nf0.format(A.R.length), meter: pct, sub: waiting ? plural(waiting, 'engagement attendu', 'engagements attendus') : 'tout le monde est passé' }
        ];

        // Places : seulement si les départs sont réglés dans I@nseo (cibles et archers par cible)
        if (A.places.sessions) {
            tiles.push({ label: 'Places occupées', value: nf0.format(A.places.taken) + ' / ' + nf0.format(A.places.capacity), meter: percent(A.places.taken, A.places.capacity), sub: free ? plural(free, 'place libre', 'places libres') + ' pour un engagement sur place' : 'complet' });
        }

        tiles.push(
            { label: 'Non payés', value: nf0.format(A.counts.due), warn: A.dueChecked > 0, sub: A.counts.due ? euro(A.remaining) + ' à encaisser' + (A.dueChecked ? ' · ' + plural(A.dueChecked, 'déjà passé au greffe', 'déjà passés au greffe') : '') : 'tout est réglé' },
            { label: 'À vérifier', value: nf0.format(toCheck), warn: toCheck > 0, sub: toCheck ? checks.join(' · ') : 'rien à signaler' }
        );

        return tiles;
    }

    // Une ligne par départ réglé dans I@nseo (filtre du départ appliqué)
    function placeRows() {
        const keys = Object.keys(data.places || {}).filter(inSession).sort(bySessionOrder);

        return keys.map(function (k) {
            const p = data.places[k];

            return {
                label: sessionLabel(k),
                values: [p[1], Math.max(0, p[0] - p[1])],
                valueLabel: nf0.format(p[1]) + ' / ' + nf0.format(p[0]),
                extra: [{ value: nf0.format(p[2]), label: 'absents (place libérée)' }],
                onSelect: state.session === '*' && keys.length > 1 ? function () { setSession(k); } : null
            };
        });
    }
    const GREFFE_CARDS = [
        {
            id: 'g-checkin',
            wide: true,
            title: 'Archers passés au greffe par départ',
            subtitle: function () { return 'Passés, encore attendus et signalés absents.' + (state.session === '*' && data.sessions.length > 1 ? ' Cliquez sur un départ pour filtrer.' : ''); },
            render: function (card, body, A, asTable) {
                const keys = Object.keys(A.sessions).sort(bySessionOrder);
                const rows = keys.map(function (k) {
                    const g = A.sessions[k];
                    const checked = g.checked || 0;
                    const absent = g.absent || 0;

                    return {
                        label: sessionLabel(k),
                        values: [checked, Math.max(0, (g.count || 0) - checked - absent), absent],
                        extra: [{ value: nf0.format(checked) + ' / ' + nf0.format(g.count || 0), label: 'passés' }],
                        onSelect: state.session === '*' && keys.length > 1 ? function () { setSession(k); } : null
                    };
                });

                barsOrTable(card, body, asTable, rows, [
                    { name: 'Passés au greffe', color: COLOR.paid },
                    { name: 'Attendus', color: COLOR.due },
                    { name: 'Absents', color: COLOR.other }
                ], { format: FMT.count, header: 'Départ', empty: 'Aucun engagement.' });
            }
        },
        {
            id: 'g-affluence',
            wide: true,
            title: 'Affluence au greffe',
            subtitle: function (A) {
                const slots = checkinSlots(A);
                const peak = slots.reduce(function (best, s) { return !best || s.count > best.count ? s : best; }, null);

                return 'Passages au greffe par quart d\'heure, pour prévoir les bénévoles du prochain concours.'
                    + (peak ? ' Pointe : ' + slotLabel(peak.key, false) + ' (' + plural(peak.count, 'passage', 'passages') + ').' : '');
            },
            render: function (card, body, A, asTable) {
                const slots = checkinSlots(A);
                const days = {};

                slots.forEach(function (s) {
                    days[s.key.slice(0, 10)] = true;
                });

                const withDay = Object.keys(days).length > 1;
                const rows = slots.map(function (s) {
                    return { label: slotLabel(s.key, withDay), values: [s.count] };
                });

                barsOrTable(card, body, asTable, rows, [{ name: 'Passages', color: COLOR.paid }],
                    { format: FMT.count, header: 'Quart d\'heure', empty: 'Personne n\'est encore passé au greffe.' });
            }
        },
        {
            id: 'g-places',
            title: 'Places des départs',
            subtitle: function () { return 'Places prises et libres (cibles × archers par cible dans I@nseo) ; un absent libère sa place.'; },
            render: function (card, body, A, asTable) {
                barsOrTable(card, body, asTable, placeRows(), [
                    { name: 'Places prises', color: COLOR.paid },
                    { name: 'Places libres', color: 'var(--viz-series-1-track)' }
                ], { format: FMT.count, header: 'Départ', empty: 'Aucun départ réglé dans I@nseo (nombre de cibles et d\'archers par cible).' });
            }
        },
        {
            id: 'g-faces',
            title: 'Blasons à préparer',
            subtitle: function () { return 'Archers présents par blason, absents exclus.' + (state.session === '*' && data.sessions.length > 1 ? ' Choisissez un départ en haut pour celui-ci seulement.' : ''); },
            render: function (card, body, A, asTable) {
                const rows = Object.keys(A.faces).map(function (f) {
                    return { label: data.faces[Number(f)] || 'Blason non renseigné', values: [A.faces[f].count] };
                });

                barsOrTable(card, body, asTable, ranked(rows), [{ name: 'Archers', color: COLOR.paid }],
                    { format: FMT.count, header: 'Blason', empty: 'Aucun archer présent.' });
            }
        },
        {
            id: 'g-armes',
            title: 'Engagements par arme',
            subtitle: function () { return 'Arcs classiques, à poulies, nus… femmes et hommes.'; },
            render: function (card, body, A, asTable) {
                const codes = Object.keys(A.armes);
                const unknown = codes.some(function (d) { return A.armes[d].X > 0; });
                const series = [
                    { name: 'Femmes', color: COLOR.due },
                    { name: 'Hommes', color: COLOR.paid }
                ].concat(unknown ? [{ name: 'Non précisé', color: COLOR.other }] : []);
                const rows = codes.map(function (d) {
                    const g = A.armes[d];

                    return { label: (data.divisions && data.divisions[d]) || d || 'Arme non précisée', values: [g.F || 0, g.H || 0].concat(unknown ? [g.X || 0] : []) };
                });

                barsOrTable(card, body, asTable, ranked(rows), series, { format: FMT.count, header: 'Arme', empty: 'Aucun engagement.' });
            }
        },
        {
            id: 'g-categories',
            title: 'Engagements par catégorie',
            subtitle: function () { return 'Toutes les catégories, les plus nombreuses en premier.'; },
            render: function (card, body, A, asTable) {
                const rows = Object.keys(A.categories).map(function (c) {
                    return { label: c || 'Sans catégorie', values: [A.categories[c].count] };
                });

                barsOrTable(card, body, asTable, ranked(rows),
                    [{ name: 'Engagements', color: COLOR.paid }], { format: FMT.count, header: 'Catégorie', empty: 'Aucun engagement.' });
            }
        },
        {
            id: 'g-clubs',
            wide: true,
            title: 'Archers par club',
            subtitle: function () { return 'Tous les clubs, les plus représentés en premier.'; },
            render: function (card, body, A, asTable) {
                const rows = Object.keys(A.clubArchers).map(function (c) {
                    const archers = Object.keys(A.clubArchers[c]).length;

                    return { label: data.clubs[c], values: [archers], extra: [{ value: nf0.format(A.clubs[c].count), label: 'engagements' }] };
                });

                barsOrTable(card, body, asTable, ranked(rows),
                    [{ name: 'Archers', color: COLOR.paid }], { format: FMT.count, header: 'Club', empty: 'Aucun engagement.' });
            }
        },
        {
            id: 'g-map',
            wide: true,
            title: 'Carte des clubs',
            subtitle: function () { return 'Une bulle par club, sur sa ville (trouvée dans le nom du club ou corrigée) ; sa taille suit le nombre d\'archers.'; },
            render: renderMap
        }
    ];

    // Carte des clubs : une bulle par club, sur sa ville, sur le fond OpenStreetMap (en ligne)
    let currentMap = null;

    function removeMap() {
        if (currentMap) {
            currentMap.remove();
            currentMap = null;
        }
    }

    // Clubs regroupés par position : leur ville, ou le centre de leur département
    function clubSpots(A) {
        const spots = {};
        const unplaced = [];

        Object.keys(A.clubArchers).forEach(function (c) {
            const club = {
                name: data.clubs[c],
                archers: Object.keys(A.clubArchers[c]).length,
                engagements: A.clubs[c].count,
                due: A.clubs[c].due || 0,
                remaining: A.clubs[c].remaining || 0
            };
            const place = data.club_places ? data.club_places[c] : null;
            const depCode = (data.club_deps && data.club_deps[c]) || '';
            const dep = depCode && data.departements ? data.departements[depCode] : null;

            if (!place || !dep) {
                unplaced.push(club);
                return;
            }

            club.city = place[0];
            club.source = place[3];
            club.depCode = depCode;
            club.depName = dep[0];

            const key = place[1] + ',' + place[2];
            const spot = spots[key] || (spots[key] = { lat: place[1], lon: place[2], clubs: [] });
            spot.clubs.push(club);
        });

        const list = Object.keys(spots).map(function (k) { return spots[k]; });

        list.forEach(function (s) {
            s.clubs.sort(function (a, b) { return b.archers - a.archers || a.name.localeCompare(b.name, 'fr'); });
        });

        return { spots: list, unplaced: unplaced };
    }

    function clubPlaceLabel(club) {
        if (club.source === 'departement') {
            return 'Ville non trouvée : centre de ' + club.depName + ' (' + club.depCode + ')';
        }

        return club.city + ' (' + club.depCode + ')' + (club.source === 'manual' ? ' · ville corrigée' : '');
    }

    function renderMap(card, body, A, asTable) {
        const g = clubSpots(A);
        const approximate = g.spots.some(function (s) { return s.clubs[0].source === 'departement'; });

        if (asTable) {
            const rows = [];

            g.spots.forEach(function (s) {
                s.clubs.forEach(function (c) {
                    rows.push([c.name, c.source === 'departement' ? 'À préciser' : c.city + (c.source === 'manual' ? ' (corrigée)' : ''), c.depName + ' (' + c.depCode + ')', nf0.format(c.archers), nf0.format(c.engagements), euro(c.remaining)]);
                });
            });
            g.unplaced.forEach(function (c) {
                rows.push([c.name, '—', 'Non placé', nf0.format(c.archers), nf0.format(c.engagements), euro(c.remaining)]);
            });

            rows.sort(function (a, b) { return a[0].localeCompare(b[0], 'fr'); });
            body.appendChild(table(['Club', 'Ville', 'Département', 'Archers', 'Engagements', 'Reste dû'], rows, 3));
            body.appendChild(clubsLink());
            return;
        }

        if (!g.spots.length && !g.unplaced.length) {
            empty(body, 'Aucun club.');
            return;
        }

        if (!window.L) {
            empty(body, 'La carte n\'a pas pu être chargée. Le bouton Tableau donne la liste des clubs et de leurs villes.');
        } else {
            const L = window.L;
            const box = el('div', { class: 'rg-viz-map', role: 'region', 'aria-label': 'Carte des clubs' });
            body.appendChild(box);

            // Demi-crans de zoom : la France tient au plus juste dans le cadre
            const map = L.map(box, { scrollWheelZoom: false, zoomSnap: 0.5 });
            currentMap = map;

            const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 13,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">contributeurs OpenStreetMap</a>'
            });
            let warned = false;

            // Sans internet : les bulles restent placées, sans fond de carte
            tiles.on('tileerror', function () {
                if (!warned) {
                    warned = true;
                    body.appendChild(el('p', { class: 'rg-help rg-viz-note' }, 'Fond de carte indisponible (pas de connexion internet ?) : les bulles restent placées.'));
                }
            });
            tiles.addTo(map);

            // Une bulle par club ; surface proportionnelle au nombre d'archers ;
            // bulle pâle à bord pointillé quand la ville n'est pas connue
            let max = 1;

            g.spots.forEach(function (s) {
                s.clubs.forEach(function (c) { max = Math.max(max, c.archers); });
            });

            const items = [];

            g.spots.forEach(function (s) {
                s.clubs.forEach(function (c) {
                    const radius = 5 + 13 * Math.sqrt(c.archers / max);
                    const approx = c.source === 'departement';
                    const marker = L.circleMarker([s.lat, s.lon], {
                        radius: radius,
                        color: approx ? '#2a78d6' : '#ffffff',
                        weight: 2,
                        dashArray: approx ? '3 3' : null,
                        fillColor: '#2a78d6',
                        fillOpacity: approx ? 0.35 : 0.85
                    });
                    const tip = el('div', { class: 'rg-viz-map-tip' });

                    tip.appendChild(el('strong', {}, c.name));
                    tip.appendChild(el('div', {}, plural(c.archers, 'archer', 'archers') + ' · ' + plural(c.engagements, 'engagement', 'engagements')));
                    tip.appendChild(el('div', {}, c.due ? 'Reste dû : ' + euro(c.remaining) + ' (' + plural(c.due, 'engagement', 'engagements') + ')' : 'Tout est réglé'));
                    tip.appendChild(el('div', { class: 'rg-viz-map-club' }, clubPlaceLabel(c)));

                    marker.bindTooltip(tip, { direction: 'top', offset: [0, -radius] });
                    marker.addTo(map);
                    items.push({ lat: s.lat, lon: s.lon, archers: c.archers, r: radius, marker: marker });
                });
            });

            // Les plus gros clubs d'abord : ils restent à leur place exacte
            items.sort(function (a, b) { return b.archers - a.archers; });

            // Bulles qui se toucheraient à l'écran (même ville, ou villes voisines à ce
            // zoom) : le plus gros club à sa place, les autres en couronne autour.
            // Recalculé à chaque zoom : en zoomant, chaque club retrouve sa ville.
            const layout = function () {
                const clusters = [];

                items.forEach(function (item) {
                    const p = map.latLngToLayerPoint([item.lat, item.lon]);
                    const near = clusters.find(function (cl) { return p.distanceTo(cl.p) < cl.anchor.r + item.r + 2; });

                    if (near) {
                        near.members.push(item);
                    } else {
                        clusters.push({ p: p, anchor: item, members: [] });
                    }
                });

                clusters.forEach(function (cl) {
                    cl.anchor.marker.setLatLng([cl.anchor.lat, cl.anchor.lon]);

                    if (!cl.members.length) {
                        return;
                    }

                    const rmax = Math.max.apply(null, cl.members.map(function (i) { return i.r; }));
                    const ring = Math.max(cl.anchor.r + rmax + 3, cl.members.length * (2 * rmax + 3) / (2 * Math.PI));

                    cl.members.forEach(function (item, k) {
                        const angle = -Math.PI / 2 + 2 * Math.PI * k / cl.members.length;
                        item.marker.setLatLng(map.layerPointToLatLng(L.point(cl.p.x + ring * Math.cos(angle), cl.p.y + ring * Math.sin(angle))));
                    });
                });
            };

            const points = g.spots.map(function (s) { return [s.lat, s.lon]; });

            if (points.length > 1) {
                map.fitBounds(points, { padding: [40, 40], maxZoom: 10 });
            } else if (points.length === 1) {
                map.setView(points[0], 10);
            } else {
                map.setView([46.6, 2.4], 5);
            }

            layout();
            map.on('zoomend', layout);
        }

        if (approximate) {
            body.appendChild(el('p', { class: 'rg-help rg-viz-note' }, 'Bulles pâles en pointillé : ville non trouvée dans le nom du club, placées au centre du département.'));
        }

        if (g.unplaced.length) {
            body.appendChild(el('p', { class: 'rg-help rg-viz-note' },
                'Non placés (numéro de club sans département reconnu) : ' + g.unplaced.map(function (u) { return u.name; }).join(', ') + '.'));
        }

        body.appendChild(clubsLink());
    }

    function clubsLink() {
        const p = el('p', { class: 'rg-help rg-viz-note rg-noprint' });
        p.appendChild(el('a', { href: 'clubs.php' }, 'Préciser ou corriger les villes des clubs'));

        return p;
    }

    // -----------------------------------------------------------------------
    // Page Trésorier : l'argent du concours
    // -----------------------------------------------------------------------
    function tresorierTiles(A) {
        const gaps = data.closures.filter(function (c) { return c.diff !== null; });
        const gap = Math.round(gaps.reduce(function (s, c) { return s + c.diff; }, 0) * 100) / 100;
        const pct = percent(A.collected, A.expected);

        return [
            { label: 'Encaissé', value: euro(A.collected), meter: pct, sub: pct + ' % des ' + euro(A.expected) + ' attendus' + (A.refunded > 0 ? ' · ' + euro(A.refunded) + ' remboursés' : '') },
            { label: 'Reste dû', value: euro(A.remaining), warn: A.remaining > 0, sub: A.counts.due ? plural(A.counts.due, 'engagement à payer', 'engagements à payer') : 'tout est réglé' },
            { label: 'Chèques à déposer', value: nf0.format(A.chequesPending.count), warn: A.chequesPending.count > 0, sub: A.chequesPending.count ? euro(A.chequesPending.amount) + ' à porter à la banque' : 'tout est déposé' },
            { label: 'Écart de caisse', value: gaps.length ? signedEuro(gap) : '—', warn: Math.abs(gap) >= 0.01, sub: gaps.length ? plural(gaps.length, 'clôture comptée', 'clôtures comptées') + ' · tous départs' : 'aucune clôture comptée' }
        ];
    }
    const TRESORIER_CARDS = [
        {
            id: 't-timeline',
            wide: true,
            title: 'Encaissé au fil du temps',
            subtitle: function () { return 'Montant encaissé cumulé, d\'après le journal de caisse ; la ligne grise est le montant attendu.'; },
            render: renderTimeline
        },
        {
            id: 't-modes',
            title: 'Encaissé par mode de paiement',
            subtitle: function () { return 'Montant et nombre d\'engagements payés.'; },
            render: function (card, body, A, asTable) {
                const rows = Object.keys(A.modes).map(function (m) {
                    return { label: modeLabel(m), values: [A.modes[m].amount], extra: [{ value: nf0.format(A.modes[m].count), label: 'engagements' }] };
                }).sort(function (a, b) { return b.values[0] - a.values[0]; });

                barsOrTable(card, body, asTable, rows, [{ name: 'Encaissé', color: COLOR.paid }], { format: FMT.euro, header: 'Mode', empty: 'Aucun paiement.' });
            }
        },
        {
            id: 't-sessions',
            title: 'Encaissé et reste dû par départ',
            subtitle: function () { return state.session === '*' && data.sessions.length > 1 ? 'Cliquez sur un départ pour filtrer.' : 'Montants du départ.'; },
            render: function (card, body, A, asTable) {
                const keys = Object.keys(A.sessions).sort(function (a, b) { return a.localeCompare(b, 'fr', { numeric: true }); });
                const rows = keys.map(function (k) {
                    return { label: sessionLabel(k), values: [A.sessions[k].collected || 0, A.sessions[k].remaining || 0], onSelect: state.session === '*' && keys.length > 1 ? function () { setSession(k); } : null };
                });

                barsOrTable(card, body, asTable, rows, [{ name: 'Encaissé', color: COLOR.paid }, { name: 'Reste dû', color: COLOR.due }], { format: FMT.euro, header: 'Départ', empty: 'Aucun engagement.' });
            }
        },
        {
            id: 't-due-clubs',
            wide: true,
            title: 'Reste dû par club',
            subtitle: function () { return 'Pour les relances : les plus gros montants en premier.'; },
            render: function (card, body, A, asTable) {
                const rows = Object.keys(A.clubs).filter(function (c) { return A.clubs[c].remaining > 0; }).map(function (c) {
                    return { label: data.clubs[c], values: [A.clubs[c].remaining], extra: [{ value: nf0.format(A.clubs[c].due), label: 'engagements à payer' }] };
                });

                barsOrTable(card, body, asTable, ranked(rows),
                    [{ name: 'Reste dû', color: COLOR.due }], { format: FMT.euro, header: 'Club', empty: 'Rien à recouvrer : tout est réglé.' });
            }
        },
        {
            id: 't-bank',
            title: 'Remises de chèques et clôtures de caisse',
            tableOnly: true,
            subtitle: function () { return 'Tous départs confondus.'; },
            render: function (card, body) {
                const grid = el('div', { class: 'rg-viz-split' });
                const deposits = el('div', {});
                deposits.appendChild(el('h3', {}, 'Remises déposées'));
                deposits.appendChild(table(['Remise', 'Date', 'Chèques', 'Montant'], data.deposits.map(function (d) {
                    return [d.id, dateFull.format(parseDate(d.at)), nf0.format(d.count), euro(d.total)];
                }), 2));

                const closures = el('div', {});
                closures.appendChild(el('h3', {}, 'Clôtures de caisse'));
                closures.appendChild(table(['Clôture', 'Jusqu\'au', 'Espèces attendues', 'Comptées', 'Écart'], data.closures.map(function (c) {
                    return [c.id, dateFull.format(parseDate(c.to)), euro(c.expected), c.counted === null ? '—' : euro(c.counted), c.diff === null ? '—' : signedEuro(c.diff)];
                }), 2));

                grid.appendChild(deposits);
                grid.appendChild(closures);
                body.appendChild(grid);
            }
        }
    ];

    // Courbe en escalier de l'encaissé cumulé, avec la ligne du montant attendu
    function renderTimeline(card, body, A, asTable) {
        let total = 0;
        const points = A.J.map(function (op) {
            total = Math.round((total + op.amount) * 100) / 100;

            return { t: op.t, type: op.type, delta: op.amount, method: op.method, operator: op.operator, v: total };
        });
        const target = A.expected;
        const last = points.length ? points[points.length - 1].v : 0;
        const fmt = FMT.euro;

        if (asTable) {
            body.appendChild(table(['Date', 'Opération', 'Mode', 'Opérateur', 'Montant', 'Cumul'], points.slice().reverse().map(function (p) {
                return [dateFull.format(p.t), OPERATION_LABELS[p.type] || p.type, modeLabel(p.method), p.operator || '—', signedEuro(p.delta), euro(p.v)];
            }), 4));
            return;
        }

        if (!points.length) {
            empty(body, 'Aucune opération de caisse pour l\'instant.');
            return;
        }

        const tip = tooltip(card);
        const width = Math.max(280, body.clientWidth);
        const height = 260;
        const yScale = niceTicks(Math.max(last, target, Math.max.apply(null, points.map(function (p) { return p.v; }))), 4, false);
        const margin = {
            top: 18,
            right: 18,
            bottom: 28,
            left: Math.ceil(Math.max.apply(null, yScale.ticks.map(function (t) { return textWidth(fmt.tick(t), 11); }))) + 12
        };
        const plotW = width - margin.left - margin.right;
        const plotH = height - margin.top - margin.bottom;

        let t0 = points[0].t;
        let t1 = points[points.length - 1].t;

        if (t1 - t0 < 30 * 60000) {
            t0 -= 15 * 60000;
            t1 += 15 * 60000;
        }

        const x = function (t) { return margin.left + (t - t0) / (t1 - t0) * plotW; };
        const xTicks = timeTicks(t0, t1, Math.max(2, Math.floor(plotW / 95)));
        const y = function (v) { return margin.top + plotH - Math.max(0, v) / yScale.max * plotH; };

        const chart = svg('svg', {
            width: width,
            height: height,
            viewBox: '0 0 ' + width + ' ' + height,
            role: 'img',
            'aria-label': 'Encaissé au total : ' + euro(last) + ' sur ' + euro(target) + ' attendus.'
        });

        yScale.ticks.forEach(function (t) {
            chart.appendChild(svg('line', { x1: margin.left, x2: width - margin.right, y1: y(t), y2: y(t), class: t === 0 ? 'rg-viz-axis' : 'rg-viz-grid' }));
            chart.appendChild(svg('text', { x: margin.left - 8, y: y(t) + 4, class: 'rg-viz-tick', 'text-anchor': 'end' }, fmt.tick(t)));
        });

        xTicks.forEach(function (tk) {
            // Aux extrémités, le libellé reste dans le graphique
            const anchor = x(tk.t) - textWidth(tk.label, 11) / 2 < margin.left ? 'start'
                : x(tk.t) + textWidth(tk.label, 11) / 2 > width ? 'end' : 'middle';
            chart.appendChild(svg('text', { x: x(tk.t), y: height - 8, class: 'rg-viz-tick', 'text-anchor': anchor }, tk.label));
        });

        // Montant attendu : trait fin plein, libellé discret
        if (target > 0) {
            chart.appendChild(svg('line', { x1: margin.left, x2: width - margin.right, y1: y(target), y2: y(target), class: 'rg-viz-ref' }));
            chart.appendChild(svg('text', { x: margin.left + 6, y: y(target) - 6, class: 'rg-viz-ref-label' }, 'Attendu : ' + euro(target)));
        }

        // Escalier : la valeur ne change qu'à chaque opération
        let d = 'M' + x(points[0].t) + ',' + y(0);

        points.forEach(function (p, i) {
            if (i > 0) {
                d += 'H' + x(p.t);
            }

            d += 'V' + y(p.v);
        });

        const endX = x(points[points.length - 1].t);
        chart.appendChild(svg('path', { d: d + 'V' + y(0) + 'H' + x(points[0].t) + 'Z', class: 'rg-viz-area' }));
        chart.appendChild(svg('path', { d: d, class: 'rg-viz-line' }));
        chart.appendChild(svg('circle', { cx: endX, cy: y(last), r: 4, class: 'rg-viz-dot' }));

        const endLabel = euro(last);
        const endLabelX = endX + 8 + textWidth(endLabel, 12) > width ? endX - 8 : endX + 8;
        chart.appendChild(svg('text', {
            x: endLabelX,
            y: y(last) + (y(last) - margin.top < 14 ? 16 : -8),
            class: 'rg-viz-value',
            'text-anchor': endLabelX < endX ? 'end' : 'start'
        }, endLabel));

        // Réticule : suit le pointeur et se cale sur l'opération la plus proche
        const cross = svg('g', { class: 'rg-viz-cross' });
        const crossLine = svg('line', { y1: margin.top, y2: margin.top + plotH });
        const crossDot = svg('circle', { r: 4, class: 'rg-viz-dot' });
        cross.appendChild(crossLine);
        cross.appendChild(crossDot);
        cross.style.display = 'none';
        chart.appendChild(cross);

        const overlay = svg('rect', {
            x: margin.left,
            y: margin.top,
            width: plotW,
            height: plotH,
            class: 'rg-viz-overlay',
            tabindex: '0',
            'aria-label': 'Parcourir les opérations avec les flèches gauche et droite'
        });
        chart.appendChild(overlay);

        let currentIndex = points.length - 1;

        function nearest(px) {
            let best = 0;

            points.forEach(function (p, i) {
                if (Math.abs(x(p.t) - px) < Math.abs(x(points[best].t) - px)) {
                    best = i;
                }
            });

            return best;
        }

        function focusPoint(i) {
            currentIndex = i;
            const p = points[i];
            const px = x(p.t);

            crossLine.setAttribute('x1', px);
            crossLine.setAttribute('x2', px);
            crossDot.setAttribute('cx', px);
            crossDot.setAttribute('cy', y(p.v));
            cross.style.display = '';

            const box = chart.getBoundingClientRect();
            const pos = pointIn(card, box.left + px, box.top + y(p.v));
            const detail = signedEuro(p.delta) + ' · ' + (OPERATION_LABELS[p.type] || p.type) + ' · ' + modeLabel(p.method) + (p.operator ? ' · ' + p.operator : '');

            tip.show(dateFull.format(p.t), [{ value: euro(p.v), label: 'Encaissé au total', color: 'var(--viz-series-1)' }], detail, pos.x, pos.y);
        }

        function leave() {
            cross.style.display = 'none';
            tip.hide();
        }

        overlay.addEventListener('pointermove', function (ev) {
            const box = chart.getBoundingClientRect();
            focusPoint(nearest(ev.clientX - box.left));
        });
        overlay.addEventListener('pointerleave', leave);
        overlay.addEventListener('focus', function () { focusPoint(currentIndex); });
        overlay.addEventListener('blur', leave);
        overlay.addEventListener('keydown', function (ev) {
            if (ev.key === 'ArrowLeft' || ev.key === 'ArrowRight') {
                ev.preventDefault();
                focusPoint(Math.min(points.length - 1, Math.max(0, currentIndex + (ev.key === 'ArrowLeft' ? -1 : 1))));
            }
        });

        body.appendChild(chart);

        // Le journal ne couvre pas tout (paiements antérieurs, tarif changé après coup)
        const gap = Math.round((A.collected - last) * 100) / 100;

        if (Math.abs(gap) >= 0.01) {
            body.appendChild(el('p', { class: 'rg-help rg-viz-note' },
                'Écart de ' + euro(Math.abs(gap)) + ' entre la courbe et l\'encaissé actuel : paiements enregistrés avant la mise en place '
                + 'du journal de caisse, ou tarifs modifiés après encaissement.'));
        }
    }

    // Graduations de temps : heures sur une journée, jours au-delà
    function timeTicks(t0, t1, count) {
        const MIN = 60000;
        const HOUR = 60 * MIN;
        const DAY = 24 * HOUR;
        const steps = [15 * MIN, 30 * MIN, HOUR, 2 * HOUR, 3 * HOUR, 6 * HOUR, 12 * HOUR, DAY, 2 * DAY, 7 * DAY, 14 * DAY, 30 * DAY];
        const step = steps.find(function (s) { return (t1 - t0) / s <= count; }) || 30 * DAY;
        const start = new Date(t0);

        if (step < DAY) {
            start.setMinutes(0, 0, 0);
        } else {
            start.setHours(0, 0, 0, 0);
        }

        const ticks = [];
        let previousDay = '';

        // Par jours du calendrier au-delà d'une journée : un pas fixe de 24 h se
        // décalerait au changement d'heure (dernier dimanche de mars et d'octobre)
        const next = function (t) {
            if (step < DAY) {
                return t + step;
            }

            const d = new Date(t);
            d.setDate(d.getDate() + Math.round(step / DAY));

            return d.getTime();
        };

        for (let t = start.getTime(); t <= t1; t = next(t)) {
            if (t < t0) {
                continue;
            }

            const day = dateDay.format(t);
            const label = step >= DAY ? day : (day !== previousDay ? day + ' ' + dateTime.format(t) : dateTime.format(t));
            previousDay = day;
            ticks.push({ t: t, label: label });
        }

        // Écran étroit : au moins le début et la fin
        if (ticks.length < 2) {
            return [t0, t1].map(function (t) {
                return { t: t, label: dateDay.format(t) + (t1 - t0 < 2 * DAY ? ' ' + dateTime.format(t) : '') };
            });
        }

        return ticks;
    }

    // -----------------------------------------------------------------------
    // Pages : tuiles puis cartes ; chaque carte peut passer en tableau
    // -----------------------------------------------------------------------
    const PAGES = {
        greffe: { tiles: greffeTiles },
        tresorier: { tiles: tresorierTiles }
    };

    const CARDS = {};

    GREFFE_CARDS.concat(TRESORIER_CARDS).forEach(function (def) {
        CARDS[def.id] = def;
    });

    function buildCard(def, grid, A) {
        const card = el('div', { class: 'rg-card rg-viz-card' + (def.wide || def.tableOnly ? ' is-wide' : '') });
        const head = el('div', { class: 'rg-viz-head' });
        const titles = el('div', {});
        titles.appendChild(el('h2', {}, def.title));
        titles.appendChild(el('p', { class: 'rg-help' }, def.subtitle(A)));
        head.appendChild(titles);

        const body = el('div', { class: 'rg-viz-body' });

        if (!def.tableOnly) {
            const seg = el('div', { class: 'rg-seg rg-seg-small rg-noprint', role: 'group', 'aria-label': 'Affichage' });

            [['chart', 'Graphique'], ['table', 'Tableau']].forEach(function (v) {
                const b = el('button', { type: 'button', 'aria-pressed': (state.views[def.id] || 'chart') === v[0] ? 'true' : 'false' }, v[1]);

                b.addEventListener('click', function () {
                    state.views[def.id] = v[0];
                    seg.querySelectorAll('button').forEach(function (other) {
                        other.setAttribute('aria-pressed', other === b ? 'true' : 'false');
                    });
                    renderCardBody(def, card, body, compute());
                });

                seg.appendChild(b);
            });

            head.appendChild(seg);
        }

        card.appendChild(head);
        card.appendChild(body);
        grid.appendChild(card);

        return { def: def, card: card, body: body };
    }

    function renderCardBody(def, card, body, A) {
        const tip = card.querySelector('.rg-viz-tip');

        if (tip) {
            tip.hidden = true;
        }

        if (currentMap && body.contains(currentMap.getContainer())) {
            removeMap();
        }

        body.textContent = '';
        def.render(card, body, A, state.views[def.id] === 'table');
    }

    function renderPage() {
        const page = PAGES[state.page];
        const pageRoot = document.querySelector('[data-dashboard-page="' + state.page + '"]');

        removeMap();

        // Vue Envois : faite par la page (dashboard.php) et assets/js/mail.js, sans graphique
        if (!pageRoot || !page) {
            return;
        }

        const A = compute();

        pageRoot.querySelectorAll('[data-viz-tiles]').forEach(function (slot) {
            slot.textContent = '';
            renderTiles(slot, page.tiles(A));
        });

        // Les cartes sont d'abord placées, puis dessinées à leur largeur réelle ;
        // une partie repliée n'est dessinée qu'à son ouverture
        const built = [];

        pageRoot.querySelectorAll('[data-viz-cards]').forEach(function (slot) {
            slot.textContent = '';

            if (slot.closest('.rg-dash-section.is-collapsed')) {
                return;
            }

            slot.getAttribute('data-viz-cards').split(',').forEach(function (id) {
                if (CARDS[id]) {
                    built.push(buildCard(CARDS[id], slot, A));
                }
            });
        });

        built.forEach(function (c) {
            renderCardBody(c.def, c.card, c.body, A);
        });
    }

    // -----------------------------------------------------------------------
    // Parties repliables (bandeau + chevron) : toutes repliées à l'ouverture ;
    // celles qu'on ouvre restent ouvertes dans cet onglet (retour après un
    // formulaire), et la partie visée par l'adresse (#caisse) s'ouvre
    // -----------------------------------------------------------------------
    const OPEN_KEY = 'registrarc.dashboard.open';
    let opened = [];

    try {
        opened = JSON.parse(sessionStorage.getItem(OPEN_KEY) || '[]') || [];
        localStorage.removeItem('registrarc.dashboard.collapsed');   // ancien réglage (parties ouvertes par défaut)
    } catch (e) {
        opened = [];
    }

    const hashSection = window.location.hash.replace('#', '');

    function saveCollapsed() {
        const list = [];

        document.querySelectorAll('.rg-dash-section:not(.is-collapsed)').forEach(function (section) {
            list.push(section.getAttribute('data-section'));
        });

        try {
            sessionStorage.setItem(OPEN_KEY, JSON.stringify(list));
        } catch (e) {
            // stockage indisponible : l'état n'est simplement pas retenu
        }
    }

    function setCollapsed(section, value) {
        section.classList.toggle('is-collapsed', value);
        section.querySelector('.rg-dash-banner').setAttribute('aria-expanded', value ? 'false' : 'true');
    }

    document.querySelectorAll('.rg-dash-section').forEach(function (section) {
        const banner = section.querySelector('.rg-dash-banner');
        const name = section.getAttribute('data-section');

        if (opened.indexOf(name) === -1 && name !== hashSection) {
            setCollapsed(section, true);
        }

        function toggle() {
            const opening = section.classList.contains('is-collapsed');
            setCollapsed(section, !opening);
            saveCollapsed();

            // Les graphiques se dessinent à la largeur de leur partie : à l'ouverture
            if (opening && section.querySelector('[data-viz-cards]')) {
                renderPage();
            }
        }

        banner.addEventListener('click', toggle);
        banner.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                toggle();
            }
        });
    });

    // -----------------------------------------------------------------------
    // Navigation et filtres
    // -----------------------------------------------------------------------
    const tabs = Array.prototype.slice.call(root.querySelectorAll('[data-page]'));

    function setPage(page) {
        state.page = page;

        tabs.forEach(function (t) {
            t.setAttribute('aria-selected', t.getAttribute('data-page') === page ? 'true' : 'false');
        });

        pageBlocks.forEach(function (block) {
            block.hidden = block.getAttribute('data-dashboard-page') !== page;
        });

        try {
            localStorage.setItem(PAGE_KEY, page);
        } catch (e) {
            // stockage indisponible : sans conséquence
        }

        renderPage();
    }

    tabs.forEach(function (t) {
        t.addEventListener('click', function () {
            setPage(t.getAttribute('data-page'));
        });
    });

    const sessionSelect = document.getElementById('rgVizSession');

    function setSession(s) {
        state.session = s;

        if (sessionSelect) {
            sessionSelect.value = s;
        }

        renderPage();
    }

    if (sessionSelect) {
        sessionSelect.addEventListener('change', function () {
            setSession(sessionSelect.value);
        });
    }

    // Redessine à la bonne largeur quand la fenêtre change
    let lastWidth = root.clientWidth;
    let resizeTimer = null;

    window.addEventListener('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
            if (root.clientWidth !== lastWidth) {
                lastWidth = root.clientWidth;
                renderPage();
            }
        }, 150);
    });

    setPage(state.page);

    // Retour d'un formulaire de la caisse : la caisse, une fois les graphiques dessinés
    if (window.location.hash === '#caisse') {
        const caisse = document.getElementById('caisse');

        if (caisse && !caisse.closest('[data-dashboard-page]').hidden) {
            caisse.scrollIntoView();
        }
    }
})();
