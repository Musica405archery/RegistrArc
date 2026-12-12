// RegistrArc - assets/js/mail.js
// Envoi par e-mail : fenêtre « Envoyer par e-mail » (liste des engagements,
// Tableau de bord), envoi d'une sélection de la liste, filtres de la vue Envois, et
// carte « Envoi par e-mail » des paramètres (messagerie choisie). Les formulaires
// partent vers mail.php ou config_tarifs.php.
(function () {
    'use strict';

    function byId(id) {
        return document.getElementById(id);
    }

    // Pas d'envoi en double : bouton désactivé pendant l'envoi (il prend plusieurs secondes)
    document.querySelectorAll('form[action="mail.php"]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            const button = event.submitter || form.querySelector('[type="submit"]');

            setTimeout(function () {
                if (!event.defaultPrevented && button) {
                    button.disabled = true;
                    button.textContent = 'Envoi…';
                }
            }, 0);
        });
    });

    // -----------------------------------------------------------------------
    // Fenêtre « Envoyer par e-mail »
    // -----------------------------------------------------------------------
    const dialog = byId('mailDialog');

    function syncDialog() {
        const fac = byId('mailFac');
        const fdm = byId('mailFdm');
        const go = byId('mailGo');
        const waiting = fdm.checked && dialog.dataset.done !== '1';
        const now = fac.checked || (fdm.checked && !waiting);

        byId('mailFdmBox').classList.toggle('is-wait', waiting);
        byId('mailTo').required = now;
        go.disabled = !fac.checked && !fdm.checked;

        if (!now || go.dataset.ready !== '1') {
            go.textContent = 'Enregistrer la demande';
        } else if (waiting) {
            go.textContent = 'Envoyer la facture, feuille en attente';
        } else {
            go.textContent = 'Envoyer';
        }
    }

    window.openMailDialog = function (button) {
        if (!dialog) {
            return false;
        }

        const d = button.dataset;
        const hasSession = d.mailSession === '1';
        const fdm = byId('mailFdm');

        dialog.dataset.done = d.mailDone;
        byId('mailId').value = d.mailId;
        byId('mailArcher').textContent = d.mailArcher;
        byId('mailTo').value = d.mailEmail || '';
        byId('mailFac').checked = d.mailFac === '1';
        byId('mailFacInfo').textContent = d.mailInvoice
            ? 'Facture n° ' + d.mailInvoice + ', déjà émise.'
            : "L'envoyer émet la facture (numéro définitif), comme « Émettre la facture ».";

        fdm.disabled = !hasSession;
        fdm.checked = hasSession && d.mailFdm === '1';
        byId('mailFdmBox').classList.toggle('is-off', !hasSession);
        byId('mailFdmInfo').textContent = !hasSession
            ? 'Archer sans départ : pas de feuille de marque.'
            : (d.mailDone === '1'
                ? 'Avec les flèches saisies, le total de chaque volée et le cumul.'
                : "Toutes ses flèches ne sont pas encore saisies : la demande attend, à envoyer ensuite depuis le Tableau de bord (vue Envois).");

        syncDialog();
        dialog.showModal();
        byId('mailTo').focus();

        return false;
    };

    if (dialog) {
        byId('mailFac').addEventListener('change', syncDialog);
        byId('mailFdm').addEventListener('change', syncDialog);
    }

    // -----------------------------------------------------------------------
    // Sélection de la liste : un seul e-mail, à une seule adresse, pour tous
    // les engagements cochés (une facture pour ceux qui n'en ont pas encore,
    // les feuilles de marque des tirs finis). Formulaire envoyé à mail.php
    // (send_selection), retour à la liste avec le message.
    // -----------------------------------------------------------------------
    const bulk = byId('mailBulkDialog');

    if (bulk) {
        const fac = byId('mailBulkFac');
        const fdm = byId('mailBulkFdm');
        const to = byId('mailBulkTo');
        const keep = byId('mailBulkKeep');
        const go = byId('mailBulkGo');
        const ready = bulk.dataset.ready === '1';
        let sel = null;

        const esc = function (s) {
            return String(s).replace(/[&<>"]/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
            });
        };
        const plural = function (n, one, many) {
            return n + ' ' + (n > 1 ? many : one);
        };

        // Engagements cochés, archers comptés par licence
        const collect = function (ids) {
            const archers = new Map();
            const out = { ids: [], archers: [], skipped: 0, withSession: 0, done: 0, invoices: new Set(), missing: 0, emails: new Map() };

            ids.forEach(function (id) {
                const b = document.querySelector('.row-menu-item.icon-mail[data-mail-id="' + id + '"]');

                if (!b) {
                    out.skipped++;
                    return;
                }

                const d = b.dataset;
                const key = d.mailLicence ? 'l:' + d.mailLicence : 'e:' + id;

                if (!archers.has(key)) {
                    archers.set(key, { name: d.mailName, club: d.mailClub, deps: [] });
                }

                if (d.mailDep) {
                    archers.get(key).deps.push(d.mailDep);
                }

                out.ids.push(id);
                out.withSession += d.mailSession === '1' ? 1 : 0;
                out.done += d.mailSession === '1' && d.mailDone === '1' ? 1 : 0;

                if (d.mailInvoice) {
                    out.invoices.add(d.mailInvoice);
                } else {
                    out.missing++;
                }

                if (d.mailEmail) {
                    out.emails.set(d.mailEmail, (out.emails.get(d.mailEmail) || []).concat([key]));
                }
            });

            out.archers = Array.from(archers.values());
            out.keys = Array.from(archers.keys());

            return out;
        };

        // Adresse proposée : celle que tous les archers cochés ont en commun
        const sharedEmail = function () {
            let found = '';

            sel.emails.forEach(function (keys, email) {
                if (sel.keys.every(function (k) { return keys.indexOf(k) >= 0; })) {
                    found = found || email;
                }
            });

            return found;
        };

        const sync = function () {
            const fdmNow = fdm.checked ? sel.done : 0;
            const notDone = fdm.checked ? sel.withSession - sel.done : 0;
            const now = fac.checked || fdmNow > 0;
            const what = [];

            to.required = now;
            byId('mailBulkFdmBox').classList.toggle('is-wait', fdm.checked && notDone > 0);
            go.disabled = !now || !ready;

            if (fac.checked) {
                const n = sel.invoices.size + (sel.missing ? 1 : 0);
                what.push(n > 1 ? n + ' factures' : '1 facture');
            }

            if (fdmNow) {
                what.push(plural(fdmNow, 'feuille de marque', 'feuilles de marque'));
            }

            let text = now
                ? '<strong>Un seul e-mail part</strong> à cette adresse, avec ' + what.join(' et ') + '.'
                : (fac.checked || fdm.checked ? 'Aucune feuille de marque cochée n\'est finie : rien à envoyer.' : 'Cochez au moins une pièce jointe.');

            if (notDone && now) {
                text += ' ' + plural(notDone, 'feuille pas jointe', 'feuilles pas jointes') + ' : tir pas encore fini.';
            }

            if (now && bulk.dataset.bcc === '1') {
                text += ' Copie cachée à l\'adresse d\'envoi.';
            }

            byId('mailBulkSummary').innerHTML = text;
            go.textContent = 'Envoyer';
        };

        fac.addEventListener('change', sync);
        fdm.addEventListener('change', sync);

        window.openMailBulk = function () {
            const ids = typeof getSelectedEngagementIds === 'function' ? getSelectedEngagementIds() : [];

            if (!ids.length) {
                alert('Cochez au moins un engagement à envoyer par e-mail.');
                return false;
            }

            sel = collect(ids);

            if (!sel.ids.length) {
                alert("Aucun des engagements cochés ne peut être envoyé (supprimés d'I@nseo).");
                return false;
            }

            const one = sel.archers.length === 1;
            const count = sel.ids.length;

            byId('mailBulkIds').value = sel.ids.join(',');
            byId('mailBulkSub').textContent = plural(count, 'départ coché', 'départs cochés')
                + ' · ' + plural(sel.archers.length, 'archer', 'archers')
                + (sel.skipped ? ' · ' + plural(sel.skipped, 'ignoré', 'ignorés') + " (supprimés d'I@nseo)" : '');
            byId('mailBulkList').innerHTML = sel.archers.map(function (a) {
                return '<li><strong>' + esc(a.name) + '</strong>' + (a.club ? ' · ' + esc(a.club) : '')
                    + (a.deps.length ? '<small>' + esc(a.deps.join(', ')) + '</small>' : '') + '</li>';
            }).join('');

            // Adresses connues des archers cochés, proposées dans le champ
            byId('mailBulkKnown').innerHTML = Array.from(sel.emails.keys()).map(function (email) {
                return '<option value="' + esc(email) + '"></option>';
            }).join('');
            to.value = sharedEmail();

            // Garder l'adresse : seulement pour un archer seul
            byId('mailBulkKeepBox').hidden = !one;
            keep.disabled = !one;
            keep.checked = one;
            byId('mailBulkKeepText').textContent = one
                ? 'Garder cette adresse pour ' + sel.archers[0].name + ", dans Registr'Arc (I@nseo n'est pas modifié)"
                : '';

            byId('mailBulkFacInfo').textContent = sel.missing === 0
                ? (sel.invoices.size > 1 ? 'Factures n° ' : 'Facture n° ') + Array.from(sel.invoices).join(', ') + ', déjà émise' + (sel.invoices.size > 1 ? 's' : '') + '.'
                : (one
                    ? 'Une facture pour ' + (count > 1 ? 'ses départs cochés' : 'ce départ') + ', émise à l\'envoi (numéro définitif)'
                    : 'Une facture groupée pour les départs cochés, émise à l\'envoi (numéro définitif)')
                    + (sel.invoices.size ? ' ; ' + plural(sel.invoices.size, 'facture déjà émise jointe', 'factures déjà émises jointes') + ' telle quelle.' : '.');

            byId('mailBulkFdmTitle').textContent = sel.withSession > 1 ? 'Feuilles de marque' : 'Feuille de marque';
            fdm.disabled = sel.withSession === 0;
            fdm.checked = sel.withSession > 0 && sel.done === sel.withSession;
            byId('mailBulkFdmBox').classList.toggle('is-off', sel.withSession === 0);
            byId('mailBulkFdmInfo').textContent = sel.withSession === 0
                ? 'Aucun départ coché : pas de feuille de marque.'
                : (sel.done === sel.withSession
                    ? 'Tirs finis : ' + plural(sel.done, 'feuille jointe', 'feuilles jointes') + '.'
                    : plural(sel.done, 'tir fini', 'tirs finis') + ' sur ' + sel.withSession + ' : seules les feuilles des tirs finis sont jointes.');

            go.disabled = false;
            sync();
            bulk.showModal();
            to.focus();

            return false;
        };
    }

    // -----------------------------------------------------------------------
    // Vue Envois du Tableau de bord : filtre et départ choisi
    // -----------------------------------------------------------------------
    const rows = byId('rgMailRows');

    if (rows) {
        const session = byId('rgVizSession');
        const buttons = Array.prototype.slice.call(document.querySelectorAll('[data-mail-filter]'));
        let filter = 'all';

        const apply = function () {
            const chosen = session ? session.value : '*';
            let shown = 0;

            rows.querySelectorAll('tr').forEach(function (tr) {
                const states = (tr.getAttribute('data-mail-states') || '').split(' ');
                const visible = (filter === 'all' || states.indexOf(filter) !== -1)
                    && (chosen === '*' || tr.getAttribute('data-session') === chosen);

                tr.hidden = !visible;
                shown += visible ? 1 : 0;
            });

            const empty = byId('rgMailEmpty');

            if (empty) {
                empty.hidden = shown > 0;
            }
        };

        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                filter = button.getAttribute('data-mail-filter');
                buttons.forEach(function (b) {
                    b.classList.toggle('is-on', b === button);
                });
                apply();
            });
        });

        if (session) {
            session.addEventListener('change', apply);
        }

        apply();
    }

    // -----------------------------------------------------------------------
    // Paramètres : la messagerie choisie remplit serveur, port et sécurité
    // -----------------------------------------------------------------------
    const provider = byId('mailProvider');

    if (provider) {
        const presets = JSON.parse(provider.getAttribute('data-presets'));
        const host = byId('mailHost');
        const port = byId('mailPort');
        const security = byId('mailSecurity');
        const securityValue = byId('mailSecurityValue');
        const test = byId('mailTestButton');
        const testHint = byId('mailTestHint');
        let changed = false;

        // E-mail de test : avec le réglage enregistré ; un champ modifié pas encore
        // enregistré le bloque (le test essaierait l'ancien réglage)
        const syncTest = function () {
            if (!test) {
                return;
            }

            const ready = test.dataset.ready === '1';
            test.disabled = !!presets[provider.value].unsupported || !ready || changed;

            if (testHint) {
                testHint.textContent = changed
                    ? "Enregistrez d'abord vos changements (bouton vert en bas de la page), puis envoyez le test."
                    : (ready ? testHint.dataset.text : "Enregistrez d'abord l'adresse d'envoi et le mot de passe (bouton vert en bas de la page).");
            }
        };

        const applyProvider = function (initial) {
            const p = presets[provider.value];

            // Au chargement, le serveur saisi pour la messagerie du club (ou autre) est gardé
            if (p.fixed || !initial) {
                host.value = p.host;
                port.value = p.port;
                security.value = p.security;
            }

            host.readOnly = p.fixed;
            port.readOnly = p.fixed;
            security.disabled = p.fixed;
            securityValue.value = security.value;
            byId('mailPasswordLabel').textContent = p.password;

            const help = byId('mailHelp');
            byId('mailHelpText').textContent = p.help;
            byId('mailHelpGuide').hidden = !p.guide;
            help.classList.toggle('is-error', !!p.unsupported);

            syncTest();
        };

        provider.addEventListener('change', function () {
            applyProvider(false);
        });
        security.addEventListener('change', function () {
            securityValue.value = security.value;
        });

        ['input', 'change'].forEach(function (type) {
            byId('mail').addEventListener(type, function (e) {
                if (e.target.name && e.target.name.indexOf('mail_') === 0) {
                    changed = true;
                    syncTest();
                }
            });
        });
        applyProvider(true);
    }
})();
