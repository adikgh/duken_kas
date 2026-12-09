/* Berik күнтізбесі (bcal) — күн өрістері үшін. БҰЛ ФАЙЛ adm.duken.c және pos.duken.c assets/js/ ішінде БІРДЕЙ.
   1) <div class="bdr"><input type="date" name="d1"><input type="date" name="d2"></div> — кезең (бастап–дейін): жылдам батырмалар + екі басумен таңдау
   2) кез келген басқа <input type="date"> — бір күн (Berik өрісі, браузердің күнтізбесі ашылмайды)
   Шығару: .on_sort_time (кассадағы ← күн →, berik_admin.js), data-bdp="off". Мән input-та қалады, таңдағанда 'change' жіберіледі. */
;(function () {
	'use strict';
	var D = document, L = window.ui_lang || 'kz';
	// 5 тіл: kz, ru, en, uz, ky (белгісіз тіл — kz)
	var I18N = {
		kz: { mn: ['қаңтар', 'ақпан', 'наурыз', 'сәуір', 'мамыр', 'маусым', 'шілде', 'тамыз', 'қыркүйек', 'қазан', 'қараша', 'желтоқсан'],
			mn1: ['Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан'],
			wd: ['Дс', 'Сс', 'Ср', 'Бс', 'Жм', 'Сб', 'Жс'],
			t: { today: 'Бүгін', yest: 'Кеше', d7: 'Соңғы 7 күн', d30: 'Соңғы 30 күн', mon: 'Осы ай', pmon: 'Өткен ай', ok: 'Қолдану', no: 'Бас тарту', pick: 'Күнді таңдаңыз', end: 'Соңғы күнді басыңыз', clr: 'Тазалау' } },
		ru: { mn: ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'],
			mn1: ['Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'],
			wd: ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'],
			t: { today: 'Сегодня', yest: 'Вчера', d7: 'Последние 7 дней', d30: 'Последние 30 дней', mon: 'Этот месяц', pmon: 'Прошлый месяц', ok: 'Применить', no: 'Отмена', pick: 'Выберите дату', end: 'Выберите конечную дату', clr: 'Очистить' } },
		en: { mn: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
			mn1: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
			wd: ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'],
			t: { today: 'Today', yest: 'Yesterday', d7: 'Last 7 days', d30: 'Last 30 days', mon: 'This month', pmon: 'Last month', ok: 'Apply', no: 'Cancel', pick: 'Choose a date', end: 'Choose the end date', clr: 'Clear' } },
		uz: { mn: ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'],
			mn1: ['Yanvar', 'Fevral', 'Mart', 'Aprel', 'May', 'Iyun', 'Iyul', 'Avgust', 'Sentabr', 'Oktabr', 'Noyabr', 'Dekabr'],
			wd: ['Du', 'Se', 'Cho', 'Pa', 'Ju', 'Sha', 'Ya'],
			t: { today: 'Bugun', yest: 'Kecha', d7: 'Oxirgi 7 kun', d30: 'Oxirgi 30 kun', mon: 'Shu oy', pmon: 'O‘tgan oy', ok: 'Qo‘llash', no: 'Bekor qilish', pick: 'Sanani tanlang', end: 'Oxirgi sanani bosing', clr: 'Tozalash' } },
		ky: { mn: ['январь', 'февраль', 'март', 'апрель', 'май', 'июнь', 'июль', 'август', 'сентябрь', 'октябрь', 'ноябрь', 'декабрь'],
			mn1: ['Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'],
			wd: ['Дш', 'Шш', 'Шр', 'Бш', 'Жм', 'Иш', 'Жк'],
			t: { today: 'Бүгүн', yest: 'Кечээ', d7: 'Акыркы 7 күн', d30: 'Акыркы 30 күн', mon: 'Ушул ай', pmon: 'Өткөн ай', ok: 'Колдонуу', no: 'Жокко чыгаруу', pick: 'Күндү тандаңыз', end: 'Акыркы күндү басыңыз', clr: 'Тазалоо' } }
	};
	var LG = I18N[L] || I18N.kz;
	var MN = LG.mn, MN1 = LG.mn1, WD = LG.wd, T = LG.t;

	function ymd(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2) }
	function parse(v) { var p = String(v || '').split('-'); return p.length === 3 && +p[0] ? new Date(+p[0], +p[1] - 1, +p[2]) : null }
	function add(v, n) { var d = parse(v); d.setDate(d.getDate() + n); return ymd(d) }
	// Кезең (есеп) үшін «бүгін» — жұмыс күні, 06:00-де басталады (Berik: sl::today, bdt workToday). Бір күн өрісінде — күнтізбе бойынша
	var WORK = true;
	function today() { return ymd(WORK ? new Date(Date.now() - 6 * 3600 * 1000) : new Date()) }
	function nice(v, yr) { var d = parse(v); if (!d) return ''; return d.getDate() + ' ' + MN[d.getMonth()] + (yr || d.getFullYear() !== new Date().getFullYear() ? ' ' + d.getFullYear() : '') }
	function range_txt(a, b) {
		if (!a && !b) return T.pick;
		if (!b || a === b) return (a === today() ? T.today + ' · ' : a === add(today(), -1) ? T.yest + ' · ' : '') + nice(a || b);
		var x = parse(a), y = parse(b);
		if (x.getFullYear() === y.getFullYear() && x.getMonth() === y.getMonth()) return x.getDate() + ' – ' + nice(b);
		return nice(a, x.getFullYear() !== y.getFullYear()) + ' – ' + nice(b);
	}
	function presets() {
		var t = today(), d = new Date(), m0 = ymd(new Date(d.getFullYear(), d.getMonth(), 1));
		var pm0 = ymd(new Date(d.getFullYear(), d.getMonth() - 1, 1)), pm1 = ymd(new Date(d.getFullYear(), d.getMonth(), 0));
		return [[T.today, t, t], [T.yest, add(t, -1), add(t, -1)], [T.d7, add(t, -6), t], [T.d30, add(t, -29), t], [T.mon, m0, t], [T.pmon, pm0, pm1]];
	}
	function el(tag, cls, html) { var e = D.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e }
	function fire(i) { i.dispatchEvent(new Event('input', { bubbles: true })); i.dispatchEvent(new Event('change', { bubbles: true })) }

	// ---------- ортақ қалқымалы терезе ----------
	var cal = null, cur = null; // cur: {box, range, a, b, vm, onpick}
	function close() { if (!cal) return; cal.classList.remove('pop_on'); if (cur) cur.box.classList.remove('bdt_open'); cur = null }
	function place() {
		if (!cur) return;
		if (window.innerWidth < 600) { cal.classList.add('bcal_sheet'); cal.style.left = cal.style.top = ''; return }
		cal.classList.remove('bcal_sheet');
		var r = cur.box.getBoundingClientRect(), cw = cal.offsetWidth, ch = cal.offsetHeight;
		var top = r.bottom + 8; if (top + ch > window.innerHeight - 8 && r.top - ch - 8 > 8) top = r.top - ch - 8;
		cal.style.top = Math.max(8, top) + 'px'; cal.style.left = Math.max(8, Math.min(r.left, window.innerWidth - cw - 8)) + 'px';
	}
	function draw() {
		var c = cur, y = c.vm.getFullYear(), m = c.vm.getMonth(), t = today();
		var lo = c.a, hi = c.b || c.a; if (lo && hi && hi < lo) { var s = lo; lo = hi; hi = s }
		var h = '';
		if (c.range) {
			h += '<div class="bcal_pre">';
			presets().forEach(function (p) { h += '<div class="bcal_pi' + (p[1] === c.a && p[2] === c.b ? ' bcal_pi_on' : '') + '" data-a="' + p[1] + '" data-b="' + p[2] + '">' + p[0] + '</div>' });
			h += '</div>';
		}
		h += '<div class="bcal_m"><div class="bcal_head"><div class="bcal_nav bcal_pm" role="button" aria-label="‹"><i class="far fa-angle-left"></i></div><b>' + MN1[m] + ' ' + y + '</b><div class="bcal_nav bcal_nm" role="button" aria-label="›"><i class="far fa-angle-right"></i></div></div><div class="bcal_grid">';
		WD.forEach(function (n, i) { h += '<span class="bcal_wd' + (i > 4 ? ' bcal_we' : '') + '">' + n + '</span>' });
		var st = new Date(y, m, 1); st.setDate(1 - (st.getDay() + 6) % 7);
		for (var i = 0; i < 42; i++) {
			var d = new Date(st); d.setDate(st.getDate() + i);
			var v = ymd(d), k = 'bcal_d';
			if (d.getMonth() !== m) k += ' bcal_out';
			if (v === t) k += ' bcal_tod';
			if (c.min && v < c.min || c.max && v > c.max) k += ' bcal_off';
			if (c.range) { if (lo && v >= lo && v <= hi) k += ' bcal_in'; if (v === lo || v === hi) k += ' bcal_sel' }
			else if (v === c.a) k += ' bcal_sel';
			h += '<div class="' + k + '" data-v="' + v + '">' + d.getDate() + '</div>';
			if (i === 34 && d.getMonth() !== m) break;
		}
		h += '</div><div class="bcal_foot">';
		if (c.range) h += '<span class="bcal_hint">' + (c.a && !c.b ? T.end : range_txt(lo, hi)) + '</span><div class="bcal_btn bcal_no">' + T.no + '</div><div class="bcal_btn bcal_ok' + (c.a ? '' : ' bcal_dis') + '">' + T.ok + '</div>';
		else h += (c.clear ? '<div class="bcal_btn bcal_clr">' + T.clr + '</div>' : '') + '<div class="bcal_today">' + T.today + '</div>';
		cal.innerHTML = h + '</div></div>';
		cal.classList.toggle('bcal_rng', !!c.range);
	}
	function build() {
		cal = el('div', 'bcal bcal_x'); cal.setAttribute('role', 'dialog'); D.body.appendChild(cal);
		cal.addEventListener('click', function (e) {
			e.stopPropagation();
			var c = cur, t = e.target.closest('[data-v],[data-a],.bcal_pm,.bcal_nm,.bcal_ok,.bcal_no,.bcal_today,.bcal_clr'); if (!c || !t) return;
			if (t.classList.contains('bcal_pm') || t.classList.contains('bcal_nm')) { c.vm.setMonth(c.vm.getMonth() + (t.classList.contains('bcal_nm') ? 1 : -1)); draw(); return }
			if (t.classList.contains('bcal_no')) { close(); return }
			if (t.classList.contains('bcal_today')) { c.onpick(today()); close(); return }
			if (t.classList.contains('bcal_clr')) { c.onpick(''); close(); return }
			if (t.hasAttribute('data-a')) { c.onpick(t.getAttribute('data-a'), t.getAttribute('data-b')); close(); return }
			if (t.classList.contains('bcal_ok')) { if (!c.a) return; var a = c.a, b = c.b || c.a; if (b < a) { var s = a; a = b; b = s } c.onpick(a, b); close(); return }
			if (t.classList.contains('bcal_off')) return;
			var v = t.getAttribute('data-v');
			if (!c.range) { c.onpick(v); close(); return }
			if (!c.a || c.b) { c.a = v; c.b = '' } else c.b = v;
			draw();
		});
		// бастапқы күн таңдалған соң: тышқан тұрған күнге дейін бояу (қайта салмай, тек класс — басу жоғалмайды)
		cal.addEventListener('mouseover', function (e) {
			var t = e.target.closest('[data-v]'); if (!cur || !cur.range || !cur.a || cur.b || !t) return;
			var v = t.getAttribute('data-v'), lo = cur.a < v ? cur.a : v, hi = cur.a < v ? v : cur.a;
			cal.querySelectorAll('.bcal_d').forEach(function (d) { var x = d.getAttribute('data-v'); d.classList.toggle('bcal_in', x >= lo && x <= hi); d.classList.toggle('bcal_sel', x === lo || x === hi) });
		});
		D.addEventListener('click', function (e) { if (cur && !cur.box.contains(e.target)) close() });
		D.addEventListener('keydown', function (e) { if (e.key === 'Escape') close() });
		window.addEventListener('resize', place);
		D.addEventListener('scroll', function (e) { if (cur && !cal.contains(e.target)) place() }, true);
	}
	function open(c) {
		if (!cal) build();
		var was = cur && cur.box === c.box; close(); if (was) return;
		cur = c; WORK = !!c.range; c.vm = parse(c.a) || parse(today()); c.vm.setDate(1);
		draw(); cal.classList.add('pop_on'); c.box.classList.add('bdt_open'); place();
	}

	// ---------- 1) кезең ----------
	function init_range(box) {
		var ia = box.querySelectorAll('input')[0], ib = box.querySelectorAll('input')[1]; if (!ia || !ib) return;
		box.setAttribute('data-bd', '1');
		[ia, ib].forEach(function (i) { i.type = 'hidden' });
		var btn = el('button', 'bdr_btn', '<i class="fal fa-calendar-alt"></i><span class="bdr_txt"></span><i class="far fa-angle-down bdr_ch"></i>');
		btn.type = 'button'; box.appendChild(btn);
		function sync() { btn.querySelector('.bdr_txt').textContent = range_txt(ia.value, ib.value) }
		sync();
		btn.addEventListener('click', function (e) {
			e.preventDefault(); e.stopPropagation();
			open({ box: box, range: true, a: ia.value, b: ib.value, onpick: function (a, b) {
				ia.value = a; ib.value = b || a; sync(); fire(ia); fire(ib);
				var f = box.closest('form'); if (f && box.hasAttribute('data-submit')) { if (f.requestSubmit) f.requestSubmit(); else f.submit() }
			} });
		});
	}
	// ---------- 2) бір күн ----------
	function init_one(inp) {
		if (inp.closest('.bdr,.bdt,.bdp') || inp.classList.contains('on_sort_time') || inp.getAttribute('data-bdp') === 'off') return;
		// форма ішінде: өріс бастапқы input-тың биіктігі мен енін алады (көршілерімен бірдей)
		var cs = getComputedStyle(inp), hh = inp.offsetHeight, blk = cs.display === 'block' || cs.width === (inp.parentNode.clientWidth - 0) + 'px' || inp.offsetWidth >= inp.parentNode.clientWidth - 2;
		var box = el('span', 'bdp' + (blk ? ' bdp_blk' : '')); inp.parentNode.insertBefore(box, inp); box.appendChild(inp);
		inp.setAttribute('data-bd', '1'); inp.tabIndex = -1; inp.setAttribute('aria-hidden', 'true');
		var btn = el('button', 'bdp_btn', '<i class="fal fa-calendar-alt"></i><span class="bdp_txt"></span>'); btn.type = 'button';
		if (hh > 30) { btn.style.height = hh + 'px'; btn.style.borderRadius = cs.borderRadius }
		box.appendChild(btn);
		function sync() { var v = inp.value; btn.querySelector('.bdp_txt').textContent = v ? nice(v) : (inp.getAttribute('placeholder') || T.pick); box.classList.toggle('bdp_empty', !v); btn.disabled = inp.disabled; box.classList.toggle('bdp_dis', inp.disabled) }
		sync(); inp.addEventListener('change', sync);
		btn.addEventListener('click', function (e) {
			e.preventDefault(); e.stopPropagation(); if (inp.disabled) return;
			open({ box: box, range: false, a: inp.value, min: inp.min, max: inp.max, clear: !inp.required, onpick: function (v) { inp.value = v; sync(); fire(inp) } });
		});
	}
	function scan(root) {
		(root || D).querySelectorAll('.bdr:not([data-bd])').forEach(init_range);
		(root || D).querySelectorAll('input[type=date]:not([data-bd])').forEach(init_one);
	}
	window.bdate_scan = scan;
	if (D.readyState === 'loading') D.addEventListener('DOMContentLoaded', function () { scan() }); else scan();
	// кейін қосылған формалар (қалқымалы терезелер, ajax)
	if (window.MutationObserver) new MutationObserver(function (ms) {
		for (var i = 0; i < ms.length; i++) for (var j = 0; j < ms[i].addedNodes.length; j++) { var n = ms[i].addedNodes[j]; if (n.nodeType === 1 && n !== cal && !(cal && cal.contains(n)) && n.querySelector && (n.matches('input[type=date],.bdr') || n.querySelector('input[type=date],.bdr'))) { scan(n.parentNode || n); return } }
	}).observe(D.documentElement, { childList: true, subtree: true });
})();
