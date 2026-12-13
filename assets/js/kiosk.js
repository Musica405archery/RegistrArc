// RegistrArc - assets/js/kiosk.js (scripts de kiosk.php)

let KIOSK_FILTERS_LOADING = false;

function sessionCheckboxes() {
    return Array.from(document.querySelectorAll('.session-filter'));
}

function ensureAtLeastTwoSessionsSelected() {
    const boxes = sessionCheckboxes();

    if (boxes.length === 0) {
        return;
    }

    const checked = boxes.filter(cb => cb.checked);

    if (checked.length > 0) {
        return;
    }

    boxes.slice(0, Math.min(2, boxes.length)).forEach(cb => {
        cb.checked = true;
    });
}

function selectedSessions() {
    ensureAtLeastTwoSessionsSelected();

    const checked = Array.from(document.querySelectorAll('.session-filter:checked'));
    return checked.map(input => String(input.value || ''));
}

function saveKioskFiltersState() {
    if (KIOSK_FILTERS_LOADING) {
        return;
    }

    ensureAtLeastTwoSessionsSelected();

    const searchInput = document.getElementById('kioskSearch');
    const showPaidCheckbox = document.getElementById('showPaidCheckbox');

    const state = {
        selectedSessions: selectedSessions(),
        showPaid: showPaidCheckbox ? !!showPaidCheckbox.checked : false,
        search: searchInput ? String(searchInput.value || '') : ''
    };

    try {
        localStorage.setItem(KIOSK_FILTERS_KEY, JSON.stringify(state));
    } catch (e) {
        // localStorage indisponible : pas bloquant
    }
}

function loadKioskFiltersState() {
    KIOSK_FILTERS_LOADING = true;

    let state = null;

    try {
        const raw = localStorage.getItem(KIOSK_FILTERS_KEY);

        if (raw) {
            state = JSON.parse(raw);
        }
    } catch (e) {
        state = null;
    }

    const boxes = sessionCheckboxes();
    const searchInput = document.getElementById('kioskSearch');
    const showPaidCheckbox = document.getElementById('showPaidCheckbox');

    if (state && Array.isArray(state.selectedSessions)) {
        boxes.forEach(cb => {
            cb.checked = state.selectedSessions.indexOf(String(cb.value || '')) !== -1;
        });
    } else {
        boxes.forEach(cb => {
            cb.checked = true;
        });
    }

    ensureAtLeastTwoSessionsSelected();

    if (showPaidCheckbox) {
        showPaidCheckbox.checked = state ? !!state.showPaid : false;
    }

    if (searchInput) {
        searchInput.value = state && typeof state.search === 'string' ? state.search : '';
    }

    // Ouverture depuis un QR code (kiosk.php?q=licence) : on montre l'archer, même payé
    const params = new URLSearchParams(window.location.search);
    const q = params.get('q');

    if (q && searchInput) {
        searchInput.value = q;
        boxes.forEach(cb => {
            cb.checked = true;
        });

        if (showPaidCheckbox) {
            showPaidCheckbox.checked = true;
        }

        params.delete('q');

        try {
            history.replaceState(null, '', window.location.pathname + (params.toString() ? '?' + params.toString() : ''));
        } catch (e) {
            // adresse inchangée : sans conséquence
        }
    }

    document.querySelectorAll('.bulk-checkbox').forEach(cb => {
        cb.checked = false;
    });

    document.querySelectorAll('.kiosk-card').forEach(card => {
        card.classList.remove('is-selected');
    });

    const groupInput = document.getElementById('create_cheque_group_after_payment');

    if (groupInput) {
        groupInput.value = '0';
    }

    KIOSK_FILTERS_LOADING = false;
}

function formatEuro(value) {
    const amount = Number(value || 0);

    if (Number.isNaN(amount)) {
        return '0 €';
    }

    if (Math.floor(amount) === amount) {
        return String(amount) + ' €';
    }

    return amount.toLocaleString('fr-FR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    }) + ' €';
}

function filterCards() {
    ensureAtLeastTwoSessionsSelected();

    const input = document.getElementById('kioskSearch');
    const query = String(input ? input.value : '').toLowerCase();
    const showPaid = document.getElementById('showPaidCheckbox')
        ? document.getElementById('showPaidCheckbox').checked
        : false;

    const selected = selectedSessions();
    const hasSessionFilter = selected.length > 0;
    const cards = document.querySelectorAll('.kiosk-card');
    let visible = 0;

    cards.forEach(card => {
        const haystack = String(card.dataset.search || '');
        const session = String(card.dataset.session || '');
        const isPaid = String(card.dataset.paid || '0') === '1';

        const matchesSearch = query === '' || haystack.indexOf(query) !== -1;
        const matchesSession = !hasSessionFilter || selected.indexOf(session) !== -1;
        const matchesPaid = showPaid || !isPaid;

        if (matchesSearch && matchesSession && matchesPaid) {
            card.style.display = '';
            visible++;
        } else {
            card.style.display = 'none';

            const checkbox = card.querySelector('.bulk-checkbox');

            if (checkbox) {
                checkbox.checked = false;
            }

            card.classList.remove('is-selected');
        }
    });

    const visibleCount = document.getElementById('visibleCount');

    if (visibleCount) {
        visibleCount.textContent = String(visible);
    }

    const noResults = document.getElementById('noResults');

    if (noResults) {
        noResults.hidden = visible > 0;
    }

    syncPlacesCard(selected);
    syncToggles();
    updateBulkSummary();
    saveKioskFiltersState();
}

// Carte des places : seulement les départs sélectionnés qui ont peu de places (les autres
// ne sont pas dans la carte) ; pastille rouge sur le bouton
// si l'un d'eux a une place libérée par un absent ou un engagement supprimé d'I@nseo
// (data-freed n'est renseigné que pour un départ avec peu de places)
function syncPlacesCard(selected) {
    let freed = false;
    let first = true;

    document.querySelectorAll('.pc-sec').forEach(section => {
        const shown = selected.length === 0 || selected.indexOf(String(section.dataset.session || '')) !== -1;

        section.hidden = !shown;
        section.classList.toggle('is-first', shown && first);

        if (shown) {
            first = false;
            // Pastille rouge : une place libérée par un absent ou un engagement supprimé d'I@nseo
            freed = freed || Number(section.dataset.freed || 0) > 0;
        }
    });

    const dot = document.getElementById('placesDot');

    if (dot) {
        dot.hidden = !freed;
    }

    // La carte ne montre que les départs à peu de places : message si aucun n'est choisi
    const empty = document.getElementById('placesEmpty');

    if (empty) {
        empty.hidden = !first;
    }
}

// Bouton butte de tir : ouvre ou referme la carte des places (refermée à l'ouverture)
function togglePlacesCard() {
    const card = document.getElementById('placesCard');
    const button = document.getElementById('placesBtn');

    if (!card || !button) {
        return;
    }

    card.hidden = !card.hidden;
    button.setAttribute('aria-expanded', card.hidden ? 'false' : 'true');
}

// Flèches des départs (plus de 4 départs) : un départ de plus à gauche ou à droite
function scrollSessions(direction) {
    const scroller = document.getElementById('sessionsScroll');
    const pill = scroller ? scroller.querySelector('.session-pill') : null;

    if (!scroller || !pill) {
        return;
    }

    scroller.scrollBy({ left: direction * (pill.offsetWidth + 1), behavior: 'smooth' });
}

function updateSessionArrows() {
    const scroller = document.getElementById('sessionsScroll');

    if (!scroller) {
        return;
    }

    const max = scroller.scrollWidth - scroller.clientWidth;

    // Flèches seulement quand les départs ne tiennent pas sur la largeur (noms longs, ou
    // beaucoup de départs) ; sans elles la rangée a plus de place, l'état reste stable
    document.querySelectorAll('.sessions-arrow').forEach(arrow => {
        const direction = Number(arrow.dataset.dir || 0);
        arrow.hidden = max <= 1;
        arrow.disabled = direction < 0 ? scroller.scrollLeft <= 1 : scroller.scrollLeft >= max - 1;
    });
}

// Aspect "activé" des pastilles de départ, de l'interrupteur Payés et du bouton Reçu
function syncToggles() {
    document.querySelectorAll('.session-pill, .tile-toggle, .pay-receipt').forEach(label => {
        const input = label.querySelector('input');
        label.classList.toggle('is-on', !!(input && input.checked));
    });
}

// Les boutons de mode de paiement pilotent la liste cachée bulk_payment_method
function selectPaymentMode(btn) {
    const select = document.getElementById('bulk_payment_method');

    if (select) {
        select.value = String(btn.dataset.code || '');
    }

    syncPaymentModes();
    // Le total et le bouton suivent le mode : 0 € en mode Gratuit
    updateBulkSummary();
}

// Mode de paiement choisi gratuit (Gratuit) : rien n'est encaissé
function isFreePaymentMode() {
    const select = document.getElementById('bulk_payment_method');
    const option = select ? select.options[select.selectedIndex] : null;

    return !!(option && option.dataset.free === '1');
}

function syncPaymentModes() {
    const current = currentBulkPaymentMethod();

    document.querySelectorAll('.pay-mode').forEach(btn => {
        btn.classList.toggle('is-active', String(btn.dataset.code || '').toUpperCase() === current);
    });
}

// Croix rouge à côté de la recherche, comme dans la liste : efface la recherche et remet
// tous les filtres (tous les départs cochés, payés et gratuits masqués), puis le curseur
// revient dans la recherche
function resetKioskFilters() {
    const input = document.getElementById('kioskSearch');
    const showPaidCheckbox = document.getElementById('showPaidCheckbox');
    const scroller = document.getElementById('sessionsScroll');

    if (input) {
        input.value = '';
    }

    sessionCheckboxes().forEach(cb => {
        cb.checked = true;
    });

    if (showPaidCheckbox) {
        showPaidCheckbox.checked = false;
    }

    if (scroller) {
        scroller.scrollLeft = 0;
    }

    filterCards();
    updateSessionArrows();

    if (input) {
        input.focus();
    }
}

function selectedBulkCheckboxes() {
    return Array.from(document.querySelectorAll('.bulk-checkbox:checked'));
}

function selectedBulkCount() {
    return selectedBulkCheckboxes().length;
}

// Déjà payé ou remboursé : jamais réencaissé (le serveur le laisse tel quel)
function isSettledCard(card) {
    const state = card ? String(card.dataset.state || '') : '';
    return state === 'paid' || state === 'refunded';
}

function selectedCards() {
    return selectedBulkCheckboxes().map(cb => cb.closest('.kiosk-card')).filter(Boolean);
}

// Archers cochés qui seront vraiment encaissés
function selectedPayableCount() {
    return selectedCards().filter(card => !isSettledCard(card)).length;
}

// Mode reçu : tous les archers cochés sont déjà payés
function isReceiptMode() {
    const cards = selectedCards();
    return cards.length > 0 && cards.every(card => String(card.dataset.state || '') === 'paid');
}

function selectedBulkTotal() {
    let total = 0;

    if (isFreePaymentMode()) {
        return 0;
    }

    selectedBulkCheckboxes().forEach(cb => {
        const card = cb.closest('.kiosk-card');

        if (!card || isSettledCard(card)) {
            return;
        }

        const amount = Number(card.dataset.amount || 0);

        if (!Number.isNaN(amount)) {
            total += amount;
        }
    });

    return total;
}

function visibleCards() {
    return Array.from(document.querySelectorAll('.kiosk-card')).filter(card => card.style.display !== 'none');
}

// Coche toutes les lignes affichées, ou les décoche si elles le sont déjà toutes
function toggleSelectAllVisible() {
    const boxes = visibleCards()
        .map(card => card.querySelector('.bulk-checkbox'))
        .filter(cb => cb);
    const allChecked = boxes.length > 0 && boxes.every(cb => cb.checked);

    boxes.forEach(cb => {
        cb.checked = !allChecked;
    });

    updateBulkSummary();
}

function updateSelectAllButton() {
    const btn = document.getElementById('selectAllBtn');

    if (!btn) {
        return;
    }

    const boxes = visibleCards()
        .map(card => card.querySelector('.bulk-checkbox'))
        .filter(cb => cb);
    const allChecked = boxes.length > 0 && boxes.every(cb => cb.checked);

    btn.disabled = boxes.length === 0;

    // Le libellé seulement : le nombre d'archers affichés reste dessous
    const label = document.getElementById('selectAllLabel');
    (label || btn).textContent = allChecked ? 'Tout désélectionner' : 'Tout sélectionner';
}

function updateBulkSummary() {
    const count = selectedBulkCount();
    const total = selectedBulkTotal();

    const countEl = document.getElementById('bulkCount');
    const totalEl = document.getElementById('bulkTotal');

    if (countEl) {
        countEl.textContent = String(count);
    }

    if (totalEl) {
        totalEl.textContent = formatEuro(total);
    }

    const form = document.getElementById('bulkForm');

    // Mode reçu : archers cochés tous déjà payés ; la barre propose le reçu à la place
    // des modes de paiement (« Retirer le reçu » s'ils l'ont tous déjà demandé)
    const receiptMode = isReceiptMode();
    const allHaveReceipt = receiptMode && selectedCards().every(card => card.dataset.receipt === '1');

    if (form) {
        form.classList.toggle('has-selection', count > 0);
        form.classList.toggle('is-receipt-mode', receiptMode);
    }

    const countLabel = document.getElementById('bulkCountLabel');

    if (countLabel) {
        countLabel.textContent = receiptMode ? 'déjà payé(s)' : 'sélectionné(s)';
    }

    const receiptValue = document.getElementById('receiptValue');
    const receiptLabel = document.getElementById('bulkReceiptLabel');

    if (receiptValue) {
        receiptValue.value = allHaveReceipt ? '0' : '1';
    }

    if (receiptLabel) {
        receiptLabel.textContent = allHaveReceipt ? 'Retirer le reçu' : 'Demander un reçu';
    }

    const submit = document.getElementById('bulkSubmit');

    if (submit) {
        submit.disabled = count === 0;
        submit.textContent = count === 0
            ? 'Valider'
            : (total > 0 ? 'Encaisser ' + formatEuro(total) : 'Valider · ' + formatEuro(0));
    }

    document.querySelectorAll('.kiosk-card').forEach(card => {
        const cb = card.querySelector('.bulk-checkbox');

        if (cb && cb.checked) {
            card.classList.add('is-selected');
        } else {
            card.classList.remove('is-selected');
        }
    });

    updateAbsentButton();
    updateSelectAllButton();
}

// Bouton Absent : « Présent » quand tous les archers cochés sont déjà signalés absents
function updateAbsentButton() {
    const btn = document.getElementById('bulkAbsent');

    if (!btn) {
        return;
    }

    const selected = selectedBulkCheckboxes();
    const allAbsent = selected.length > 0 && selected.every(cb => {
        const card = cb.closest('.kiosk-card');
        return card && card.dataset.absent === '1';
    });
    const label = btn.querySelector('.btn-absent-label');

    btn.disabled = selected.length === 0;
    btn.value = allAbsent ? 'present' : 'absent';
    btn.classList.toggle('is-present', allAbsent);
    btn.title = allAbsent
        ? 'Retirer le signalement : les archers cochés sont bien là'
        : 'Signaler au greffe les archers cochés comme absents';

    if (label) {
        label.textContent = allAbsent ? 'Présent' : 'Absent';
    }
}

// Départs déjà payés parmi les archers cochés : ceux qu'on propose de rembourser
function selectedPaidDeparts() {
    let count = 0;
    let total = 0;

    selectedBulkCheckboxes().forEach(cb => {
        const card = cb.closest('.kiosk-card');
        const amount = Number(card ? card.dataset.paidAmount || 0 : 0);

        if (amount > 0) {
            count++;
            total += amount;
        }
    });

    return { count: count, total: total };
}

// Bouton Absent : fenêtre « Signaler absent », avec la question du remboursement
// si des départs sont déjà payés ; bouton Présent : simple confirmation
function openAbsentDialog(btn) {
    const count = selectedBulkCount();

    if (count === 0) {
        alert('Aucun archer sélectionné.');
        return;
    }

    if (btn.value === 'present') {
        if (confirm('Retirer le signalement « absent » de ' + count + ' archer(s) ?')) {
            submitAbsentAction('present', false, '');
        }

        return;
    }

    const paid = selectedPaidDeparts();
    const text = 'Signaler ' + count + ' archer(s) absent(s) : le greffe le verra en haut de la liste des engagements.';
    const question = paid.count + ' départ(s) déjà payé(s), ' + formatEuro(paid.total) + '. Rembourser le départ ?';
    const dialog = document.getElementById('absentDialog');

    // Navigateur sans fenêtre de dialogue : deux questions simples
    if (!dialog || typeof dialog.showModal !== 'function') {
        if (!confirm(text)) {
            return;
        }

        const refund = paid.count > 0 && confirm(question + '\n\nOK : rembourser, dans le mode de chaque paiement\nAnnuler : garder le paiement');
        submitAbsentAction('absent', refund, '');
        return;
    }

    document.getElementById('absentDialogText').textContent = text;
    document.getElementById('absentRefundText').textContent = question;
    document.getElementById('absentRefundBlock').hidden = paid.count === 0;
    dialog.querySelector('input[name="absentRefundChoice"][value="0"]').checked = true;
    document.getElementById('absentRefundMethodSelect').value = '';
    syncAbsentRefund();
    dialog.showModal();
}

// Le mode du remboursement n'est demandé que si l'on rembourse
function syncAbsentRefund() {
    const choice = document.querySelector('input[name="absentRefundChoice"]:checked');
    const field = document.getElementById('absentRefundMethodField');

    if (field) {
        field.hidden = !(choice && choice.value === '1');
    }
}

function submitAbsentDialog() {
    const dialog = document.getElementById('absentDialog');
    const choice = document.querySelector('input[name="absentRefundChoice"]:checked');
    const refund = !document.getElementById('absentRefundBlock').hidden && !!choice && choice.value === '1';
    const method = document.getElementById('absentRefundMethodSelect').value;

    dialog.close();
    submitAbsentAction('absent', refund, refund ? method : '');
}

function submitAbsentAction(action, refund, method) {
    document.getElementById('absentAction').value = action;
    document.getElementById('absentRefund').value = refund ? '1' : '0';
    document.getElementById('absentRefundMethod').value = method;
    document.getElementById('bulkForm').submit();
}

function currentBulkPaymentMethod() {
    const select = document.getElementById('bulk_payment_method');
    return select ? String(select.value || '').toUpperCase() : '';
}

function confirmBulk() {
    const count = selectedPayableCount();
    const settled = selectedBulkCount() - count;
    const total = selectedBulkTotal();
    const method = currentBulkPaymentMethod();
    const groupInput = document.getElementById('create_cheque_group_after_payment');
    // Archers cochés déjà payés ou remboursés : laissés tels quels
    const settledNote = settled > 0 ? '\n\n' + settled + ' archer(s) déjà réglé(s), laissé(s) tel(s) quel(s).' : '';

    if (groupInput) {
        groupInput.value = '0';
    }

    if (selectedBulkCount() === 0) {
        alert('Aucun engagement sélectionné.');
        return false;
    }

    if (count === 0) {
        alert('Ces archers sont déjà réglés : rien à encaisser.');
        return false;
    }

    // Mode Gratuit : rien n'est encaissé
    if (isFreePaymentMode()) {
        return confirm(
            'Valider gratuitement ' + count + ' engagement(s) ?\n\n' +
            'Montant encaissé : ' + formatEuro(0) + settledNote
        );
    }

    if (method === 'CHQ' && count >= 2) {
        const createGroup = confirm(
            'Valider le paiement par chèque pour ' + count + ' engagement(s) ?\n\n' +
            'Total dû : ' + formatEuro(total) + settledNote + '\n\n' +
            'Créer un chèque groupé pour ces engagements ?'
        );

        if (groupInput) {
            groupInput.value = createGroup ? '1' : '0';
        }

        return true;
    }

    return confirm(
        'Valider le paiement pour ' + count + ' engagement(s) ?\n\n' +
        'Total dû : ' + formatEuro(total) + settledNote
    );
}

// Reçu après coup : demander sans question ; retirer, après confirmation
function confirmReceipt() {
    const count = selectedBulkCount();

    if (count === 0 || !isReceiptMode()) {
        return false;
    }

    const value = document.getElementById('receiptValue');

    if (value && value.value === '0') {
        return confirm('Retirer la demande de reçu pour ' + count + ' engagement(s) ?');
    }

    return true;
}

// Opérateur : prénom mémorisé sur ce téléphone et joint à chaque envoi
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

function toggleCardSelection(event, card) {
    if (event.target.closest('input, button, select, a, label, summary')) {
        return;
    }

    const checkbox = card.querySelector('.bulk-checkbox');

    if (!checkbox) {
        return;
    }

    checkbox.checked = !checkbox.checked;
    updateBulkSummary();
}

document.addEventListener('DOMContentLoaded', function() {
    initOperator();
    loadKioskFiltersState();
    syncPaymentModes();
    updateBulkSummary();
    filterCards();

    const scroller = document.getElementById('sessionsScroll');

    if (scroller) {
        scroller.addEventListener('scroll', updateSessionArrows, { passive: true });
        window.addEventListener('resize', updateSessionArrows);
        updateSessionArrows();
    }
});

window.addEventListener('pageshow', function() {
    loadKioskFiltersState();
    syncPaymentModes();
    updateBulkSummary();
    filterCards();
});
