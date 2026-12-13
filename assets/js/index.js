// RegistrArc - assets/js/index.js (scripts de index.php)

function getSelectedEngagementIds() {
    const selected = document.querySelectorAll('.engagement-checkbox:checked');
    const uniqueValues = new Set();

    selected.forEach(cb => {
        if (cb.value !== '') {
            uniqueValues.add(cb.value);
        }
    });

    return Array.from(uniqueValues);
}

// Montant affiché comme registrarc_format_montant() : 12 ou 1 234,50
function formatMontant(value) {
    if (Number.isInteger(value)) {
        return String(value);
    }

    return value.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
}

// Vue par engagement : avec une sélection, le nombre et le montant total sont ceux
// des engagements cochés ; sans sélection, ceux des engagements affichés
function updateSelectionTotals(selectedIds) {
    const amounts = new Map();

    document.querySelectorAll('.engagement-checkbox:checked').forEach(cb => {
        if (cb.value !== '') {
            amounts.set(cb.value, Number(cb.dataset.amount) || 0);
        }
    });

    let total = 0;
    amounts.forEach(amount => { total += amount; });
    total = Math.round(total * 100) / 100;

    const selected = selectedIds.length > 0;

    document.querySelectorAll('.js-sel-label').forEach(node => {
        node.textContent = selected ? node.dataset.selectedLabel : node.dataset.shownLabel;
    });
    document.querySelectorAll('.js-sel-count').forEach(node => {
        node.textContent = selected ? selectedIds.length.toLocaleString('fr-FR') : node.dataset.shown;
    });
    document.querySelectorAll('.js-sel-amount').forEach(node => {
        node.textContent = selected ? formatMontant(total) : node.dataset.shown;
    });

    // Texte plus long avec une sélection : le récapitulatif peut passer sur deux lignes
    syncStickyBottoms();
}

function updateBulkInvoiceButton() {
    const btn = document.getElementById('bulk_invoice_btn');
    const selectedIds = getSelectedEngagementIds();

    // Valider, Supprimer le paiement et Rembourser : à partir de 2 engagements cochés
    document.querySelectorAll('[data-bulk-min]').forEach(button => {
        const min = parseInt(button.dataset.bulkMin, 10) || 1;

        button.disabled = selectedIds.length < min;
        button.title = button.disabled
            ? 'Cochez au moins ' + min + ' engagements (pour un seul, utilisez les boutons de sa ligne)'
            : button.dataset.title;
    });

    // Un seul compteur devant les boutons (même avec des milliers d'engagements)
    const counter = document.getElementById('bulkCount');

    if (counter) {
        counter.hidden = selectedIds.length === 0;
        counter.textContent = selectedIds.length.toLocaleString('fr-FR') + (selectedIds.length > 1 ? ' cochés' : ' coché');
    }

    updateSelectionTotals(selectedIds);

    // Facture groupée et Envoyer par e-mail : à partir de 2 engagements cochés
    // (un seul : menu Actions de sa ligne)
    document.querySelectorAll('.bulk-mail-button').forEach(button => {
        button.style.display = selectedIds.length >= 2 ? 'inline-flex' : 'none';
    });

    if (!btn) {
        return;
    }

    btn.style.display = selectedIds.length >= 2 ? 'inline-flex' : 'none';
}

function toggleSelectAll(master) {
    const checked = master.checked;

    document.querySelectorAll('.engagement-checkbox').forEach(cb => {
        cb.checked = checked;
    });

    updateBulkInvoiceButton();
}

function confirmBulkAction(type) {
    const selectedIds = getSelectedEngagementIds();
    const count = selectedIds.length;
    const groupInput = document.getElementById('create_cheque_group_after_payment');
    const bulkMethod = document.getElementById('bulk_payment_method');

    if (groupInput) {
        groupInput.value = '0';
    }

    if (count === 0) {
        alert('Aucun engagement sélectionné.');
        return false;
    }

    // Rembourser : fenêtre de remboursement (openBulkRefundDialog), pas ici
    const actionTexts = {
        validate: 'valider le paiement',
        unvalidate: 'supprimer le paiement (le pointage au greffe est retiré, et le remboursement annulé si besoin)'
    };
    const actionText = actionTexts[type] || type;

    if (type !== 'validate') {
        // Un paiement gratuit ne se supprime pas : le serveur le laisse tel quel
        const freeNote = type === 'unvalidate'
            ? '\n\nLes paiements gratuits (mode Gratuit ou 0 €) sont gardés.'
            : '';

        return confirm(
            'Vous allez ' + actionText + ' pour ' + count + ' engagement(s).' + freeNote + '\n\nConfirmer ?'
        );
    }

    const method = bulkMethod ? String(bulkMethod.value || '').toUpperCase() : '';
    const methodOption = bulkMethod ? bulkMethod.options[bulkMethod.selectedIndex] : null;

    // Mode Gratuit : rien n'est encaissé
    if (methodOption && methodOption.dataset.free === '1') {
        return confirm(
            'Vous allez valider gratuitement ' + count + ' engagement(s) : 0 € encaissé.\n\nConfirmer ?'
        );
    }

    if (method === 'CHQ' && count >= 2) {
        const createGroup = confirm(
            'Vous allez valider ' + count + ' engagement(s) en paiement par chèque.\n\n' +
            'Créer un groupement de chèque pour ces engagements ?'
        );

        if (groupInput) {
            groupInput.value = createGroup ? '1' : '0';
        }

        return true;
    }

    return confirm(
        'Vous allez ' + actionText + ' pour ' + count + ' engagement(s).\n\nConfirmer ?'
    );
}

// Validation d'un engagement : rappelle le montant encaissé, 0 € en mode Gratuit
function confirmRowPayment(button) {
    const select = button.form ? button.form.querySelector('select[name="payment_method"]') : null;
    const option = select ? select.options[select.selectedIndex] : null;
    const free = !!(option && option.dataset.free === '1');

    return confirm(
        'Valider le paiement de ' + (button.dataset.archer || '') + ' : ' +
        (free ? '0 € (gratuit)' : (button.dataset.amount || '0') + ' €') + ' ?'
    );
}

function openNoteDialog(btn) {
    document.getElementById('noteEngagementId').value = btn.dataset.id;
    document.getElementById('noteArcher').textContent = btn.dataset.archer;
    document.getElementById('noteText').value = btn.dataset.note || '';
    document.getElementById('noteDialog').showModal();
}

// Fenêtre Rembourser (mode et motif), la même pour un engagement et pour
// plusieurs : $ids vide = un seul engagement (champ engagement_id)
function showRefundDialog(engagementId, ids, subtitle, note) {
    const dialog = document.getElementById('refundDialog');
    const form = dialog.querySelector('form');
    const bulk = ids.length > 0;
    const noteEl = document.getElementById('refundNote');

    form.querySelectorAll('.refund-bulk-id').forEach(input => input.remove());

    document.getElementById('refundSingleAction').disabled = bulk;
    document.getElementById('refundEngagementId').disabled = bulk;
    document.getElementById('refundEngagementId').value = bulk ? '' : engagementId;
    document.getElementById('refundBulkAction').disabled = !bulk;

    ids.forEach(id => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'engagements[]';
        input.value = id;
        input.className = 'refund-bulk-id';
        form.appendChild(input);
    });

    document.getElementById('refundArcher').textContent = subtitle;
    noteEl.textContent = note || '';
    noteEl.hidden = !note;
    document.getElementById('refundReason').value = '';
    dialog.showModal();
}

function openRefundDialog(btn) {
    showRefundDialog(btn.dataset.id, [], btn.dataset.archer + ' · ' + btn.dataset.amount + ' €', '');
}

// Paiement gratuit (Gratuit ou 0 €) saisi par erreur (menu Actions) : nouveau mode,
// ou retour en non payé. data-from : « Gratuit » ou « Espèces à 0 € »
function openChangeModeDialog(btn) {
    const dialog = document.getElementById('changeModeDialog');

    if (!dialog) {
        return;
    }

    const amount = (btn.dataset.amount || '0') + ' €';
    const method = document.getElementById('changeModeMethod');

    dialog.dataset.from = btn.dataset.from || 'Gratuit';
    document.getElementById('changeModeId').value = btn.dataset.id || '';
    document.getElementById('changeModeArcher').textContent = (btn.dataset.archer || '') + ' · ' + (btn.dataset.where || '');
    document.getElementById('changeModeFrom').textContent = dialog.dataset.from;
    document.getElementById('changeModeTarif').textContent = amount;
    document.getElementById('changeModeAmount').textContent = amount;
    // Paiement à 0 € : son mode d'abord (le tarif y est réencaissé) ; Gratuit n'est pas dans la liste
    const current = Array.from(method.options).findIndex(option => option.value === (btn.dataset.method || ''));
    method.selectedIndex = current >= 0 ? current : 0;
    dialog.querySelector('input[name="change_choice"][value="paid"]').checked = true;
    syncChangeModeDialog();
    dialog.showModal();
}

function syncChangeModeDialog() {
    const dialog = document.getElementById('changeModeDialog');
    const unpaid = dialog.querySelector('input[name="change_choice"][value="unpaid"]').checked;
    const method = document.getElementById('changeModeMethod');
    const from = dialog.dataset.from || 'Gratuit';

    dialog.querySelectorAll('.mode-choice').forEach(choice => {
        choice.classList.toggle('is-on', choice.querySelector('input').checked);
    });

    method.disabled = unpaid;
    document.getElementById('changeModeCaisse').textContent = unpaid
        ? 'La caisse note le paiement ' + from + ' annulé.'
        : 'La caisse note les deux opérations : ' + from + ' annulé, puis le nouveau paiement.';
}

// Menu « Actions » de fin de ligne (facture, note, rembourser, annuler). Ouvert en position
// fixe : le tableau défile en largeur et rognerait un menu placé dans la cellule ; vers le
// haut quand la place manque en bas. Fermé au clic ailleurs, avec Échap ou au défilement.
function toggleRowMenu(btn) {
    const panel = btn.nextElementSibling;
    const wasOpen = panel && !panel.hidden;

    closeRowMenus();

    if (!panel || wasOpen) {
        return;
    }

    panel.hidden = false;
    btn.setAttribute('aria-expanded', 'true');
    btn.classList.add('is-open');

    const r = btn.getBoundingClientRect();
    const width = panel.offsetWidth;
    const height = panel.offsetHeight;
    let top = r.bottom + 4;

    if (top + height > window.innerHeight - 8 && r.top - height - 4 > 8) {
        top = r.top - height - 4;
    }

    panel.style.left = Math.max(8, Math.min(r.right - width, window.innerWidth - width - 8)) + 'px';
    panel.style.top = top + 'px';
}

function closeRowMenus() {
    document.querySelectorAll('.row-menu-panel:not([hidden])').forEach(panel => {
        const btn = panel.previousElementSibling;

        panel.hidden = true;

        if (btn) {
            btn.setAttribute('aria-expanded', 'false');
            btn.classList.remove('is-open');
        }
    });
}

function initRowMenus() {
    document.addEventListener('click', event => {
        if (!event.target.closest('.row-menu')) {
            closeRowMenus();
        }
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            closeRowMenus();
        }
    });

    // Défilement de la page ou du tableau (capture : les défilements internes aussi)
    window.addEventListener('scroll', closeRowMenus, true);
    window.addEventListener('resize', closeRowMenus);
}

// Engagements cochés : seuls ceux payés plus de 0 € (hors Gratuit) sont envoyés
function openBulkRefundDialog() {
    const seen = new Set();
    const ids = [];
    let total = 0;
    let skipped = 0;

    document.querySelectorAll('.engagement-checkbox:checked').forEach(cb => {
        if (cb.value === '' || seen.has(cb.value)) {
            return;
        }

        seen.add(cb.value);

        if (cb.dataset.refund) {
            ids.push(cb.value);
            total += Number(cb.dataset.refund);
        } else {
            skipped++;
        }
    });

    if (ids.length === 0) {
        alert(seen.size === 0 ? 'Aucun engagement sélectionné.' : 'Aucun engagement payé à rembourser parmi les engagements cochés.');
        return false;
    }

    const amount = total.toLocaleString('fr-FR', { minimumFractionDigits: Number.isInteger(total) ? 0 : 2, maximumFractionDigits: 2 });

    showRefundDialog(
        '',
        ids,
        ids.length + ' engagement' + (ids.length > 1 ? 's' : '') + ' · ' + amount + ' €',
        skipped ? skipped + ' engagement' + (skipped > 1 ? 's' : '') + ' coché' + (skipped > 1 ? 's' : '') + ' sans paiement à rembourser (non payé, gratuit ou 0 €) : laissé' + (skipped > 1 ? 's' : '') + ' de côté.' : ''
    );

    return false;
}

// Opérateur : prénom mémorisé sur ce poste et joint à chaque envoi de formulaire
const OPERATOR_KEY = 'RegistrArcOperator';

function initOperator() {
    const input = document.getElementById('operatorName');
    let name = '';

    try {
        name = localStorage.getItem(OPERATOR_KEY) || '';
    } catch (e) {
        name = '';
    }

    if (input) {
        input.value = name;
        input.addEventListener('input', function () {
            try {
                localStorage.setItem(OPERATOR_KEY, input.value.trim());
            } catch (e) {
                // mémorisation impossible : sans conséquence
            }
        });
    }

    document.addEventListener('submit', function (event) {
        const form = event.target;

        if (!form || String(form.method).toUpperCase() !== 'POST') {
            return;
        }

        let field = form.querySelector('input[name="operator"]');

        if (!field) {
            field = document.createElement('input');
            field.type = 'hidden';
            field.name = 'operator';
            form.appendChild(field);
        }

        field.value = input ? input.value.trim() : name;
    }, true);
}

function factureEngagementPrompt(engagementId) {
    if (!engagementId) {
        alert('Aucun engagement sélectionné pour la facture.');
        return false;
    }

    window.open('invoice.php?ids=' + encodeURIComponent(engagementId), '_blank');
    return false;
}

function factureGroupePrompt() {
    const selectedIds = getSelectedEngagementIds();

    if (selectedIds.length < 2) {
        alert('Sélectionne au moins 2 engagements pour générer une facture groupée.');
        updateBulkInvoiceButton();
        return false;
    }

    window.open('invoice.php?ids=' + encodeURIComponent(selectedIds.join(',')), '_blank');
    return false;
}

function openChequeDeposit() {
    const selectedIds = getSelectedEngagementIds();
    let url = 'bankchequedeposite.php';

    if (selectedIds.length > 0) {
        url += '?ids=' + encodeURIComponent(selectedIds.join(','));
    }

    window.open(url, '_blank');
    return false;
}

// Feuille d'accueil du greffe (PDF, accueil.php) : le départ choisi dans le
// filtre « Départ », ou tous les départs (un départ par feuille)
function printGreffeList() {
    const select = document.getElementById('session_filter');
    const session = select && select.value !== 'all' ? select.value : '';

    window.open('accueil.php' + (session !== '' ? '?session=' + encodeURIComponent(session) : ''), '_blank');
    return false;
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.engagement-checkbox').forEach(cb => {
        cb.addEventListener('change', updateBulkInvoiceButton);
    });

    updateBulkInvoiceButton();
    checkModuleUpdate();
    initOperator();
    initLiveFilters();
    initRowMenus();
    initFdm();
    initHorizontalScrollbars();
    window.addEventListener('resize', syncStickyBottoms);
});

// Tableau plus large que la fenêtre : sa barre de défilement horizontale est
// remplacée par une copie collée en bas de l'écran, visible sans descendre
// jusqu'au dernier archer. Les deux restent synchronisées. Rappelée après la
// recherche en direct, qui remplace les tableaux.
function initHorizontalScrollbars() {
    document.querySelectorAll('.table-responsive:not(.has-hscroll)').forEach(box => {
        const bar = document.createElement('div');
        const inner = document.createElement('div');

        bar.className = 'table-hscroll';
        bar.setAttribute('aria-hidden', 'true');
        bar.appendChild(inner);
        box.after(bar);
        box.classList.add('has-hscroll');

        const update = () => {
            inner.style.width = box.scrollWidth + 'px';
            bar.hidden = box.scrollWidth <= box.clientWidth + 1;
            bar.scrollLeft = box.scrollLeft;
        };

        bar.addEventListener('scroll', () => {
            if (box.scrollLeft !== bar.scrollLeft) {
                box.scrollLeft = bar.scrollLeft;
            }
        });

        box.addEventListener('scroll', () => {
            if (bar.scrollLeft !== box.scrollLeft) {
                bar.scrollLeft = box.scrollLeft;
            }
        });

        if (window.ResizeObserver) {
            const observer = new ResizeObserver(update);
            observer.observe(box);

            if (box.firstElementChild) {
                observer.observe(box.firstElementChild);
            }
        } else {
            window.addEventListener('resize', update);
        }

        update();
    });

    syncStickyBottoms();
}

// Marge basse du cadre défilant d'I@nseo (#Content) : compensée pour que les
// barres collées en bas de la liste touchent le bas de l'écran
function scrollerBottomPadding(el) {
    for (let node = el ? el.parentElement : null; node; node = node.parentElement) {
        const style = getComputedStyle(node);

        if (style.overflowY === 'auto' || style.overflowY === 'scroll') {
            return parseFloat(style.paddingBottom) || 0;
        }
    }

    return 0;
}

// Récapitulatif (nombre, montant) collé en bas de l'écran ; la barre de
// défilement horizontal du tableau se place juste au-dessus. Rappelée après la
// recherche en direct, au redimensionnement et quand la sélection change le texte
function syncStickyBottoms() {
    const list = document.getElementById('engagementsList');

    if (!list) {
        return;
    }

    const pad = scrollerBottomPadding(list);
    const summary = list.querySelector('.summary-footer');

    if (summary) {
        summary.style.bottom = (-pad) + 'px';
    }

    const height = summary ? summary.offsetHeight : 0;

    list.querySelectorAll('.table-hscroll').forEach(bar => {
        bar.style.bottom = (height - pad) + 'px';
    });
}

// Feuilles de marque (vue FdM) : cases à cocher et impression de la sélection.
// Écoute au niveau du document : la liste est remplacée par la recherche en direct.
function updateFdmSelection() {
    const button = document.getElementById('fdmPrintSelected');
    const all = document.getElementById('fdmSelectAll');

    if (!button) {
        return;
    }

    const boxes = Array.from(document.querySelectorAll('.fdm-checkbox:not(:disabled)'));
    const count = boxes.filter(cb => cb.checked).length;

    button.disabled = count === 0;
    button.textContent = count > 1 ? 'Imprimer les ' + count + ' feuilles cochées'
        : count === 1 ? 'Imprimer la feuille cochée' : 'Imprimer les feuilles cochées';

    if (all) {
        all.checked = boxes.length > 0 && count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
    }
}

function initFdm() {
    document.addEventListener('change', event => {
        if (event.target.id === 'fdmSelectAll') {
            document.querySelectorAll('.fdm-checkbox:not(:disabled)').forEach(cb => {
                cb.checked = event.target.checked;
            });
        }

        if (event.target.id === 'fdmSelectAll' || event.target.classList.contains('fdm-checkbox')) {
            updateFdmSelection();
        }
    });

    document.addEventListener('click', event => {
        if (!event.target.closest('#fdmPrintSelected')) {
            return;
        }

        const ids = Array.from(document.querySelectorAll('.fdm-checkbox:checked:not(:disabled)'), cb => cb.value);

        if (ids.length) {
            window.open('fdm.php?ids=' + ids.join(','), '_blank', 'noopener');
        }
    });

    updateFdmSelection();
}

// Filtres en direct : la liste est redemandée au serveur à chaque changement,
// sans recharger la page (même filtrage, mêmes totaux, filtres gardés en session).
// Sans JavaScript, Entrée dans la recherche envoie le formulaire.
function initLiveFilters() {
    const form = document.getElementById('filterForm');
    const reset = document.getElementById('filterReset');

    if (!form || !window.fetch || !window.DOMParser) {
        return;
    }

    let timer = null;
    let controller = null;

    function refresh() {
        const params = new URLSearchParams(new FormData(form));
        const current = new URLSearchParams(window.location.search);

        ['sort', 'dir'].forEach(key => {
            if (current.has(key)) {
                params.set(key, current.get(key));
            }
        });

        const url = window.location.pathname + '?' + params.toString();

        if (controller) {
            controller.abort();
        }

        controller = window.AbortController ? new AbortController() : null;

        fetch(url, { credentials: 'same-origin', signal: controller ? controller.signal : undefined })
            .then(response => response.ok ? response.text() : Promise.reject(response.status))
            .then(html => {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const list = doc.getElementById('engagementsList');
                const target = document.getElementById('engagementsList');

                if (!list || !target) {
                    return;
                }

                // Les engagements cochés et encore affichés restent cochés (liste et feuilles de marque)
                const checked = new Set(Array.from(document.querySelectorAll('.engagement-checkbox:checked, .fdm-checkbox:checked'), cb => cb.value));

                target.innerHTML = list.innerHTML;
                target.querySelectorAll('.engagement-checkbox, .fdm-checkbox:not(:disabled)').forEach(cb => {
                    cb.checked = checked.has(cb.value);
                });
                updateFdmSelection();
                initHorizontalScrollbars();

                history.replaceState(null, '', url);
                updateBulkInvoiceButton();
            })
            .catch(() => {});
    }

    function schedule(delay) {
        clearTimeout(timer);
        timer = setTimeout(refresh, delay);
    }

    form.addEventListener('input', event => {
        if (event.target.id === 'search') {
            schedule(250);
        }
    });

    form.addEventListener('change', event => {
        if (event.target.tagName === 'SELECT') {
            schedule(0);
        }
    });

    form.addEventListener('submit', event => {
        event.preventDefault();
        schedule(0);
    });

    if (reset) {
        reset.addEventListener('click', event => {
            event.preventDefault();
            form.querySelectorAll('select').forEach(select => { select.value = 'all'; });
            form.querySelector('#search').value = '';
            schedule(0);
        });
    }

    // Vue par engagement / par archer : boutons rattachés au formulaire des filtres
    document.querySelectorAll('input[name="view"][form="filterForm"]').forEach(radio => {
        radio.addEventListener('change', () => schedule(0));
    });

    // Bouton « ABSENT » en haut de la liste : affiche cet archer (les autres filtres
    // sont remis à zéro pour qu'il soit bien visible). Avec le droit d'écriture, le clic
    // vaut prise en compte par le greffe : l'archer quitte le bandeau au rafraîchissement,
    // mais reste signalé absent
    document.addEventListener('click', event => {
        const chip = event.target.closest ? event.target.closest('.absent-chip') : null;

        if (!chip) {
            return;
        }

        form.querySelectorAll('select').forEach(select => { select.value = 'all'; });
        form.querySelector('#search').value = chip.dataset.search || '';

        const ackForm = document.getElementById('checkinForm');

        if (!ackForm || !chip.dataset.id) {
            schedule(0);
            return;
        }

        chip.disabled = true;

        const data = new FormData(ackForm);
        data.append('ack_absent', chip.dataset.id);

        fetch(window.location.pathname + window.location.search, { method: 'POST', body: data, credentials: 'same-origin' })
            .catch(() => {})
            .then(() => schedule(0));
    });

    // Pointage au greffe (vue par archer) : enregistré sans recharger la page
    const checkinForm = document.getElementById('checkinForm');

    if (checkinForm) {
        checkinForm.addEventListener('submit', event => {
            const button = event.submitter;

            // Pointage (vue par archer) ou signalement « absent » retiré (badge ABSENT)
            if (!button || (button.name !== 'toggle_checkin' && button.name !== 'clear_absent')) {
                return;
            }

            event.preventDefault();
            button.disabled = true;

            const data = new FormData(checkinForm);
            data.append(button.name, button.value);

            fetch(window.location.pathname + window.location.search, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(() => refresh())
                .catch(() => { button.disabled = false; });
        });
    }
}

// Bouton "Mise à jour" affiché seulement si une version plus récente existe
function checkModuleUpdate() {
    const btn = document.getElementById('registrarcUpdateBtn');

    if (!btn || !window.fetch) {
        return;
    }

    fetch('update.php?action=check', { credentials: 'same-origin' })
        .then(response => response.ok ? response.json() : null)
        .then(data => {
            if (data && data.update) {
                btn.textContent = '⬆ Mise à jour ' + data.remote;
                btn.title = 'Version installée : ' + data.local;
                btn.hidden = false;
            }
        })
        .catch(() => {});
}
