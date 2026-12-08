// Экрандағы нампад пен пернетақта (сенсорлы касса, пернетақтасыз).
//  - Нампад: сан өрісін (inp.js түрі бар: data-num не белгілі класс) басқанда өрістің жанында ашылады.
//    0–9, «,», ⌫, C, OK; жылдам мәндер: data-npq="0,5|1|2". Шектеулерді inp.js сақтайды (бөлшек саны, data-max, PIN 4 сан).
//    Өрістің жүйелік пернетақтасы ашылмайды (inputmode=none), физикалық пернетақта мен сканер бұрынғыдай істейді.
//  - Мәтін пернетақтасы: data-kb="text" өрісі үшін, жанындағы [data-kb-for] батырмасымен ашылады (қазақ/орыс әріптері + сандар).
// Өз пернелері бар терезелерде (np_ask, кіру PIN-і) нампад ашылмайды: .np_in, data-npd="off".
(function () {
	if (!window.inp_kind) return
	try { if (localStorage.getItem('npd_off') == '1') return } catch (e) { } // физикалық пернетақтасы бар компьютерде өшіруге болады
	var pad = null, kb = null, el = null, fresh = false
	var NUMS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', ',', '0', '⌫']
	function on(x) { return x && x.tagName == 'INPUT' && !x.disabled && !x.readOnly && inp_kind(x) && !x.closest('[data-npd="off"]') && !x.classList.contains('np_in') && x.getAttribute('data-npd') != 'off' }
	function fire(x) { x.dispatchEvent(new Event('input', { bubbles: true })) }
	function btn(cls, txt, k) { var b = document.createElement('button'); b.type = 'button'; b.className = cls; b.textContent = txt; if (k != null) b.setAttribute('data-k', k); b.tabIndex = -1; return b }
	// панель өрісті фокустан шығармасын (басқанда)
	function keep(p) { p.addEventListener('pointerdown', function (e) { if (e.target.closest('button')) e.preventDefault() }); p.addEventListener('mousedown', function (e) { e.preventDefault() }) }

	// орны: өрістің оң жағы → сол жағы → асты → үсті; тар экранда — төменгі панель
	function place(p, x) {
		p.classList.remove('npd_sheet'); p.style.left = p.style.top = ''
		if (p.classList.contains('npd_kb') || innerWidth < 600) { p.classList.add('npd_sheet'); return }
		var r = x.getBoundingClientRect(), W = innerWidth, H = innerHeight, w = p.offsetWidth, h = p.offsetHeight, g = 10, L, T
		var vt = Math.max(g, Math.min(r.top + r.height / 2 - h / 2, H - h - g))
		if (r.right + w + g <= W) { L = r.right + g; T = vt }
		else if (r.left - w - g >= 0) { L = r.left - w - g; T = vt }
		else if (r.top - h - g >= 0) { L = Math.min(Math.max(g, r.right - w), W - w - g); T = r.top - h - g } // үсті: астындағы батырмалар жабылмайды
		else if (r.bottom + h + g <= H) { L = Math.min(Math.max(g, r.right - w), W - w - g); T = r.bottom + g }
		else { p.classList.add('npd_sheet'); return }
		p.style.left = L + 'px'; p.style.top = T + 'px'
	}

	// ---------- нампад ----------
	function make() {
		pad = document.createElement('div'); pad.className = 'npd'; pad.setAttribute('role', 'group'); pad.setAttribute('aria-label', w('Numpad', 'Сандар'))
		var q = document.createElement('div'); q.className = 'npd_q'; pad.appendChild(q)
		var g = document.createElement('div'); g.className = 'npd_g'
		NUMS.forEach(function (k) { g.appendChild(btn('npd_k' + (k == '⌫' ? ' npd_bs' : ''), k, k)) })
		pad.appendChild(g)
		var b = document.createElement('div'); b.className = 'npd_b'
		b.appendChild(btn('npd_k npd_c', 'C', 'C')); b.appendChild(btn('npd_k npd_ok', 'OK', 'OK'))
		pad.appendChild(b); keep(pad); document.body.appendChild(pad)
		pad.addEventListener('click', function (e) {
			var t = e.target.closest('button'); if (!t || !el) return
			var k = t.getAttribute('data-k'), qv = t.getAttribute('data-q'), kd = inp_kind(el), v = el.value
			if (qv != null) { el.value = qv; fresh = false; fire(el); return }
			if (k == 'OK') { el.dispatchEvent(new Event('change', { bubbles: true })); close(); return }
			if (k == 'C') v = ''
			else if (k == '⌫') v = fresh ? '' : v.replace(/[\d.,](?=[^\d.,]*$)/, '')
			else {
				if (fresh) v = ''
				if (k == ',' && (!inp_dp[kd] || /[.,]/.test(v))) return
				v = inp_clean(v + k, kd); if (k == ',' && !/,/.test(v)) v += ','
			}
			fresh = false; el.value = v; fire(el)
		})
	}
	function open(x) {
		if (!pad) make()
		if (kb) kbClose()
		el = x; x.setAttribute('inputmode', 'none')
		var kd = inp_kind(x), q = pad.querySelector('.npd_q'); q.innerHTML = ''
		;(x.getAttribute('data-npq') || '').split('|').filter(Boolean).forEach(function (v) { var b = btn('npd_qk', v + (kd == 'kg' ? ' ' + w('kg', 'кг') : ''), null); b.setAttribute('data-q', v); q.appendChild(b) })
		q.classList.toggle('dsp_n', !q.children.length)
		pad.querySelector('[data-k=","]').disabled = !inp_dp[kd]
		fresh = x.value !== '' && x.selectionStart === 0 && x.selectionEnd === x.value.length // бәрі белгіленген болса, бірінші перне мәнді ауыстырады
		pad.classList.add('npd_on'); place(pad, x)
	}
	function close() { if (pad) pad.classList.remove('npd_on'); el = null }

	// ---------- мәтін пернетақтасы (іздеу) ----------
	var ROWS = ['1234567890', 'әіңғүұқөһ', 'йцукенгшщзхъ', 'фывапролджэ', 'ячсмитьбюё']
	var kbIn = null
	function kbMake() {
		kb = document.createElement('div'); kb.className = 'npd npd_kb'; kb.setAttribute('role', 'group'); kb.setAttribute('aria-label', w('Keyboard', 'Пернетақта'))
		ROWS.forEach(function (r) { var d = document.createElement('div'); d.className = 'npd_kr'; r.split('').forEach(function (c) { d.appendChild(btn('npd_k', c, c)) }); kb.appendChild(d) })
		var d = document.createElement('div'); d.className = 'npd_kr'
		d.appendChild(btn('npd_k npd_c', 'C', 'C')); d.appendChild(btn('npd_k npd_sp', w('Space', 'Бос орын'), ' ')); d.appendChild(btn('npd_k npd_bs', '⌫', '⌫')); d.appendChild(btn('npd_k npd_ok', w('Close', 'Жабу'), 'OK'))
		kb.appendChild(d); keep(kb); document.body.appendChild(kb)
		kb.addEventListener('click', function (e) {
			var t = e.target.closest('button'); if (!t || !kbIn) return
			var k = t.getAttribute('data-k'), v = kbIn.value
			if (k == 'OK') { kbClose(); return }
			v = k == 'C' ? '' : (k == '⌫' ? v.slice(0, -1) : v + k)
			kbIn.value = v; fire(kbIn); kbIn.focus()
		})
	}
	function kbOpen(x) { if (!kb) kbMake(); close(); kbIn = x; x.setAttribute('inputmode', 'none'); kb.classList.add('npd_on', 'npd_sheet'); x.focus() }
	function kbClose() { if (kb) kb.classList.remove('npd_on'); if (kbIn) kbIn.removeAttribute('inputmode'); kbIn = null }

	document.addEventListener('focusin', function (e) { var x = e.target; if (on(x)) open(x); else if (pad && el && !pad.contains(x)) close() })
	document.addEventListener('click', function (e) {
		var t = e.target
		var tg = t.closest && t.closest('[data-kb-for]'); if (tg) { var x = document.querySelector(tg.getAttribute('data-kb-for')); if (x) { if (kb && kbIn === x && kb.classList.contains('npd_on')) kbClose(); else kbOpen(x) } return }
		if (on(t) && (!pad || !pad.classList.contains('npd_on') || el !== t)) { open(t); return }
		if (pad && el && !pad.contains(t) && t !== el) close()
		if (kb && kbIn && !kb.contains(t) && t !== kbIn) kbClose()
	})
	document.addEventListener('keydown', function (e) { if (e.key == 'Escape') { close(); kbClose() } else if (el && e.key == 'Enter') close() })
	addEventListener('resize', function () { if (el && pad) place(pad, el) })
	document.addEventListener('scroll', function () { if (el && pad && pad.classList.contains('npd_on') && !pad.classList.contains('npd_sheet')) place(pad, el) }, true)
	// өріс жойылса (терезе жабылды) — нампад та жабылады
	setInterval(function () { if (el && !document.body.contains(el)) close(); if (kbIn && !document.body.contains(kbIn)) kbClose() }, 400)
	window.npd_close = close
})();
