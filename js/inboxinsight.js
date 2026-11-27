/* Copyright (C) 2026 Air MKG
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Inbox, vue d'ensemble du tiers : dessine le bloc du module dans le panneau Dolibarr d'un mail.
 *
 * Le bloc est déclaré par le hook inboxMailPanels (class/actions_inboxinsight.class.php). Inbox lit son résumé
 * (ajax/insight.php) et le dessine lui-même : pastilles, lignes, liens. Ce script remplace ce résumé par le bloc
 * complet à partir de la clé « insight » de la même réponse, sans second appel au serveur : pastilles, chiffres
 * clés, notes de la fiche, puis une section par sujet. Une section repliée tient en une ligne (titre et résumé), pour que tout se lise
 * dans un panneau de 300 px de large ; son état est gardé dans le navigateur.
 *
 * Inbox ne publie pas la réponse lue : elle est prise sur le panneau (propriété _panels). Si une future version
 * d'Inbox la range ailleurs, ce script ne fait rien et le résumé d'Inbox reste affiché.
 *
 * Tous les textes viennent du serveur, déjà traduits et mis en forme ; chaque valeur passe par I.html, qui échappe.
 */
(function () {
	'use strict';

	const D = typeof Dolibarr !== 'undefined' ? Dolibarr : null;
	const I = D && D.tools ? D.tools.inbox : null;
	if (!I || typeof I.html !== 'function' || typeof I.raw !== 'function' || typeof I.ic !== 'function') {
		return;
	}
	const { html, raw, ic } = I;

	const ID = 'inboxinsight';
	const FOLD_KEY = 'inboxinsight.folded';
	const SEC_KEY = 'inboxinsight.sections';
	const LEVELS = ['ok', 'info', 'warning', 'danger', 'neutral'];
	const list = v => (Array.isArray(v) ? v : []);
	const level = v => (LEVELS.includes(v) ? v : 'neutral');
	let uid = 0;

	/** Adresse dans Dolibarr seulement (même règle qu'Inbox : un seul « / » au début, ni espace ni guillemet) */
	function inside(url) {
		return typeof url === 'string' && url.charAt(0) === '/' && url.charAt(1) !== '/' && !/[\s<>"\\]/.test(url);
	}

	function stored(key) {
		try {
			return localStorage.getItem(key);
		} catch (e) {
			return null;
		}
	}
	function store(key, value) {
		try {
			localStorage.setItem(key, value);
		} catch (e) {
			// Stockage refusé (navigation privée) : l'état vaut pour l'affichage en cours seulement
		}
	}
	const isFolded = () => stored(FOLD_KEY) === '1';
	/** Sections ouvertes ou fermées à la main : { id: true | false } ; les autres suivent le choix du serveur */
	function sectionChoices() {
		try {
			const v = JSON.parse(stored(SEC_KEY) || '{}');
			return v && typeof v === 'object' && !Array.isArray(v) ? v : {};
		} catch (e) {
			return {};
		}
	}

	/** Icône d'un niveau : une alerte ne se lit jamais à la couleur seule */
	function mark(lv) {
		return lv === 'danger' || lv === 'warning' ? raw(ic('warning')) : (lv === 'ok' ? raw(ic('check')) : '');
	}

	/** Pastille : une alerte (avec son icône) ou une étiquette du tiers */
	function chip(c, alert) {
		const lv = level(c.level);
		return html`<span class="ibx-mbadge ibx-mbadge--${lv} ibi-chip">${alert && (lv === 'danger' || lv === 'warning') ? raw(ic('warning')) : ''}${c.label}</span>`;
	}

	/** Évolution : signe et flèche, jamais la couleur seule */
	function delta(d) {
		return d ? html`<span class="ibi-delta ibi-delta--${level(d.level)}" title="${d.title || ''}"><span aria-hidden="true">${d.dir === 'down' ? '\u25BC' : '\u25B2'}</span> ${d.text}</span>` : '';
	}

	/** Chiffre clé en tête du bloc */
	function kpi(k) {
		const lv = LEVELS.includes(k.level) ? k.level : '';
		return html`<div class="ibi-kpi${lv ? ' ibi-kpi--' + lv : ''}">
			<dt class="ibi-kpi__label">${k.label}</dt>
			<dd class="ibi-kpi__value">${mark(lv)}${k.value}${delta(k.delta)}</dd>
			${k.note ? html`<dd class="ibi-kpi__note">${k.note}</dd>` : ''}
		</div>`;
	}

	/**
	 * Une ligne : libellé, valeur, détail dessous. Le lien vers la liste ou la fiche de Dolibarr est sur la valeur ;
	 * pour une chose nommée (ticket, projet, produit), il est sur son nom.
	 */
	function row(r) {
		const lv = LEVELS.includes(r.level) ? r.level : '';
		const link = inside(r.url);
		const value = html`${mark(lv)}${r.value}`;
		const a = text => html`<a href="${r.url}" target="_blank" rel="noopener">${text}</a>`;
		return html`<div class="ibi-row${lv ? ' ibi-row--' + lv : ''}${r.item ? ' ibi-row--item' : ''}${r.value === '' ? ' ibi-row--wide' : ''}">
			<dt class="ibi-row__label">${r.item && link ? a(r.label) : r.label}</dt>
			${r.value === '' ? '' : html`<dd class="ibi-row__val">${link && !r.item ? a(value) : value}</dd>`}
			${r.note ? html`<dd class="ibi-row__note">${r.note}</dd>` : ''}
		</div>`;
	}

	/** Chiffre principal d'une section et son évolution */
	function hero(h) {
		const d = h.delta;
		return html`<div class="ibi-hero">
			<span class="ibi-hero__value">${h.value}</span>
			${delta(d)}
			<span class="ibi-hero__label">${h.label}${d && d.title ? html`<span class="ibi-sr"> (${d.title})</span>` : ''}</span>
		</div>`;
	}

	/**
	 * Barres verticales : une par année (valeur écrite au-dessus) ou par mois (petites, sans valeur). Le détail d'une
	 * barre s'écrit sous le graphe (années) ou à la place de son titre (mois) au survol, au focus clavier ou au
	 * toucher ; les lecteurs d'écran lisent chaque barre comme un élément de liste.
	 */
	function bars(c, small) {
		const items = list(c.bars);
		if (!items.length) {
			return '';
		}
		const max = Math.max(0, ...items.map(b => +b.v || 0));
		const last = items.length - 1;
		// Petites barres : la barre en couleur est la dernière (mois en cours), ou celle que le serveur désigne
		const cur = small ? (Number.isInteger(c.current) ? c.current : last) : -1;
		return html`<figure class="ibi-chart${small ? ' ibi-chart--spark' : ''}">
			${small ? html`<figcaption class="ibi-chart__cap"><span class="ibi-readout" aria-hidden="true" data-default="${c.label}">${c.label}</span><b>${c.value || ''}</b></figcaption>` : ''}
			<div class="ibi-bars" role="list" aria-label="${c.label}">
				${items.map((b, i) => {
					const v = Math.max(0, +b.v || 0);
					const h = max > 0 && v > 0 ? Math.max(3, Math.round(v / max * 100)) : 0;
					return html`<div class="ibi-bar${b.partial || i === cur ? ' is-current' : ''}" role="listitem" tabindex="0" aria-label="${b.text}" data-tip="${b.text}">
						${small ? '' : html`<span class="ibi-bar__val" aria-hidden="true">${b.short}</span>`}
						<span class="ibi-bar__track" aria-hidden="true"><span class="ibi-bar__fill" style="height:${h}%"></span></span>
						${small && i !== 0 && i !== last ? '' : html`<span class="ibi-bar__x" aria-hidden="true">${b.x}</span>`}
					</div>`;
				})}
			</div>
			${small ? '' : html`<p class="ibi-readout" aria-hidden="true" data-default="${c.hint || ''}">${c.hint || ''}</p>`}
		</figure>`;
	}

	/** Derniers mails échangés : un clic ouvre le mail dans Inbox (le mail ouvert est seulement marqué) */
	function mails(s, labels) {
		const items = list(s.mails);
		if (!items.length) {
			return '';
		}
		const canGo = typeof D.executeHook === 'function';
		return html`<div class="ibi-sub">${s.mailsLabel || ''}</div>
		<ul class="ibi-mails">${items.map(m => {
			const dir = m.out ? labels.sent : labels.received;
			const inner = html`<span class="ibi-mail__dir" title="${dir || ''}">${raw(ic(m.out ? 'sent' : 'inbox'))}<span class="ibi-sr">${dir || ''}</span></span>
				<span class="ibi-mail__subject">${m.subject}${m.current ? html`<span class="ibi-sr"> (${labels.current || ''})</span>` : ''}</span>
				<span class="ibi-mail__date">${m.date}</span>`;
			return m.current || !canGo || !(m.id > 0)
				? html`<li class="ibi-mail${m.current ? ' is-current' : ''}"><span class="ibi-mail__line">${inner}</span></li>`
				: html`<li class="ibi-mail"><button type="button" class="ibi-mail__line ibi-mail__go" data-mail="${m.id}" data-folder="${m.folder}" title="${labels.open || ''}">${inner}</button></li>`;
		})}</ul>`;
	}

	/** Une section : un bouton (titre, et résumé d'une ligne tant qu'elle est repliée) puis son détail */
	function section(s, labels, choices) {
		const open = typeof choices[s.id] === 'boolean' ? choices[s.id] : !!s.open;
		const rows = list(s.rows);
		const lv = LEVELS.includes(s.sumLevel) ? s.sumLevel : '';
		const bodyId = 'ibi-sec-' + (++uid);
		return html`<section class="ibi-sec${open ? ' is-open' : ''}" data-sec="${s.id}">
			<h4 class="ibi-sec__head">
				<button type="button" class="ibi-sec__toggle" aria-expanded="${open ? 'true' : 'false'}" aria-controls="${bodyId}">
					${raw(ic('chevron-right'))}
					<span class="ibi-sec__text">
						<span class="ibi-sec__title">${s.title}${s.note ? html` <span class="ibi-sec__note">${s.note}</span>` : ''}</span>
						${s.sum ? html`<span class="ibi-sec__sum${lv ? ' ibi-sec__sum--' + lv : ''}">${mark(lv)}${s.sum}</span>` : ''}
					</span>
				</button>
				${inside(s.url) ? html`<a class="ibi-sec__link" href="${s.url}" target="_blank" rel="noopener" title="${s.title}" aria-label="${s.title}">${raw(ic('external'))}</a>` : ''}
			</h4>
			<div class="ibi-sec__body" id="${bodyId}"${open ? '' : raw(' hidden')}>
				${s.hero ? hero(s.hero) : ''}
				${s.chart ? bars(s.chart, false) : ''}
				${s.spark ? bars(s.spark, true) : ''}
				${s.season ? bars(s.season, true) : ''}
				${rows.length ? html`<dl class="ibi-rows">${rows.map(row)}</dl>` : ''}
				${mails(s, labels)}
			</div>
		</section>`;
	}

	function render(d) {
		const folded = isFolded();
		const labels = d.labels || {};
		const label = (folded ? labels.unfold : labels.fold) || '';
		const chips = list(d.alerts).map(c => chip(c, true)).concat(list(d.tags).map(c => chip(c, false)));
		const kpis = list(d.kpis);
		const choices = sectionChoices();
		return html`<div class="ibi${folded ? ' is-folded' : ''}">
			<div class="ibi__top">
				<div class="ibi__chips">${chips}</div>
				<button type="button" class="ibx-btn ibx-btn--icon ibx-btn--sm ibx-btn--ghost ibi__fold" aria-expanded="${folded ? 'false' : 'true'}" aria-label="${label}" title="${label}"
					data-fold="${labels.fold || ''}" data-unfold="${labels.unfold || ''}">${raw(ic('chevron-down'))}</button>
			</div>
			<div class="ibi__main"${folded ? raw(' hidden') : ''}>
				${kpis.length ? html`<dl class="ibi-kpis">${kpis.map(kpi)}</dl>` : ''}
				${d.note && d.note.text ? html`<p class="ibi-note"><b>${d.note.label || ''}</b> ${d.note.text}</p>` : ''}
				<div class="ibi__body">${list(d.sections).map(s => section(s, labels, choices))}</div>
			</div>
		</div>`;
	}

	/** Réponse du module lue par Inbox pour le mail du panneau (null : pas encore lue, ou rangée ailleurs) */
	function dataOf(body) {
		let box = body.parentElement;
		while (box && !box._panels) {
			box = box.parentElement;
		}
		if (!box || (box._panelsMail !== undefined && box.dataset && box._panelsMail !== box.dataset.mail)) {
			return null;
		}
		const d = box._panels[ID];
		return d && typeof d === 'object' && !d.error && !d.pending && d.insight && d.insight.v === 2 ? d.insight : null;
	}

	/**
	 * La fiche du tiers qu'Inbox ouvre dans le panneau latéral fait 320 px au moins, plus que le panneau à sa largeur
	 * d'origine : son bord droit et ses montants sont alors coupés. Elle est ramenée à la largeur de son emplacement.
	 * Seul ajustement du module sur un élément d'Inbox ; à retirer quand Inbox le fait lui-même.
	 */
	function fitCards() {
		document.querySelectorAll('.ibx-pane--dolside .ibx-soccard.is-open').forEach(card => {
			const slot = card.parentElement;
			const w = slot ? Math.floor(slot.getBoundingClientRect().width) : 0;
			if (w > 0 && card.style.maxWidth !== w + 'px') {
				card.style.maxWidth = w + 'px';
			}
		});
	}

	/** Inbox repeint le panneau en entier à chaque changement : le bloc est redessiné dès qu'il réapparaît */
	function scan() {
		document.querySelectorAll('.ibx-mpanel[data-panel="' + ID + '"] > .ibx-mpanel__body').forEach(body => {
			if (body.firstElementChild && body.firstElementChild.classList.contains('ibi')) {
				return;
			}
			const d = dataOf(body);
			if (d) {
				body.innerHTML = render(d);
			}
		});
		fitCards();
	}

	document.addEventListener('click', e => {
		const el = e.target.closest ? e.target : null;
		if (!el) {
			return;
		}
		// Replier, déplier tout le bloc : gardé d'un mail à l'autre (ce navigateur)
		if (el.closest('.ibi__fold')) {
			const folded = !isFolded();
			store(FOLD_KEY, folded ? '1' : '0');
			document.querySelectorAll('.ibi').forEach(root => {
				const b = root.querySelector('.ibi__fold');
				const main = root.querySelector('.ibi__main');
				root.classList.toggle('is-folded', folded);
				if (main) {
					main.hidden = folded;
				}
				if (b) {
					const text = folded ? b.dataset.unfold : b.dataset.fold;
					b.setAttribute('aria-expanded', folded ? 'false' : 'true');
					b.setAttribute('aria-label', text || '');
					b.title = text || '';
				}
			});
			return;
		}
		// Ouvrir, fermer une section : gardé par section
		const toggle = el.closest('.ibi-sec__toggle');
		if (toggle) {
			const sec = toggle.closest('.ibi-sec');
			const open = !sec.classList.contains('is-open');
			const choices = sectionChoices();
			choices[sec.dataset.sec] = open;
			store(SEC_KEY, JSON.stringify(choices));
			document.querySelectorAll('.ibi-sec[data-sec="' + sec.dataset.sec + '"]').forEach(s => {
				const body = s.querySelector('.ibi-sec__body');
				s.classList.toggle('is-open', open);
				s.querySelector('.ibi-sec__toggle').setAttribute('aria-expanded', open ? 'true' : 'false');
				if (body) {
					body.hidden = !open;
				}
			});
			return;
		}
		// Aller à un des derniers mails : même saut que les liens d'Inbox entre deux mails
		const go = el.closest('.ibi-mail__go');
		if (go && typeof D.executeHook === 'function') {
			D.executeHook('inbox:mail:goto', { folder: +go.dataset.folder, mail: +go.dataset.mail });
		}
	});

	// Détail d'une barre sous son graphe : survol, focus clavier, toucher
	function readout(bar, on) {
		const out = bar.closest('.ibi-chart').querySelector('.ibi-readout');
		if (out) {
			out.textContent = on ? bar.dataset.tip : (out.dataset.default || '');
			out.classList.toggle('is-on', on);
		}
		bar.classList.toggle('is-active', on);
	}
	['mouseover', 'focusin', 'click'].forEach(type => document.addEventListener(type, e => {
		const bar = e.target.closest ? e.target.closest('.ibi-bar') : null;
		if (bar) {
			bar.closest('.ibi-bars').querySelectorAll('.ibi-bar.is-active').forEach(b => b !== bar && b.classList.remove('is-active'));
			readout(bar, true);
		}
	}));
	['mouseout', 'focusout'].forEach(type => document.addEventListener(type, e => {
		const bar = e.target.closest ? e.target.closest('.ibi-bar') : null;
		if (bar && !bar.contains(e.relatedTarget)) {
			readout(bar, false);
		}
	}));

	window.addEventListener('resize', fitCards);
	// Dans le rappel de l'observateur, donc avant l'affichage : le résumé d'Inbox ne clignote pas à l'écran
	new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
	scan();
})();
