// Сан өрістері (касса мен админде бірдей файл). Әріп жазылмайды: теруде де, қоюда (paste) да.
// Түрі: data-num="int | money | kg | qty | pct | dec | pin", шегі: data-max (бос болса шексіз). Белгілі өрістер класы бойынша да ұсталады (MAP).
(function () {
	var MAP = [
		['.db_amt,.sh_c_amt,.sh_counted,.sh_open_amt,.sh_dn,.oacc_in,.oacc_mx_in,.pm_recv,.cashbox_pay_block input.fr_price', 'money'],
		['.kg_in', 'kg'], ['.rd_val', 'dec'], ['.np_in[type=password]', 'pin'], ['.np_in', 'dec']
	]
	var DP = { int: 0, money: 0, pin: 0, qty: 0, kg: 3, dec: 2, pct: 2 }
	function kind(el) {
		if (!el || el.tagName != 'INPUT') return ''
		var k = el.getAttribute('data-num'); if (k && k in DP) return k
		for (var i = 0; i < MAP.length; i++) if (el.matches(MAP[i][0])) return MAP[i][1]
		return ''
	}
	function clean(v, k) {
		var d = DP[k]; v = String(v).replace(/[\s ₸]/g, '')
		if (!d) v = v.replace(/\D/g, '')
		else {
			v = v.replace(/[^\d.,]/g, '').replace('.', ',')
			var i = v.indexOf(','); if (i >= 0) v = (i ? v.slice(0, i) : '0') + ',' + v.slice(i + 1).replace(/[.,]/g, '').slice(0, d)
		}
		if (k == 'pin') v = v.slice(0, 4)
		return v.replace(/^0+(?=\d)/, '')
	}
	function num(v) { var n = parseFloat(String(v).replace(/[\s ]/g, '').replace(',', '.')); return isFinite(n) ? n : null }
	// терілетін таңбаны алдын ала тоқтату (әріп, минус, т.б.)
	document.addEventListener('beforeinput', function (e) {
		var k = kind(e.target); if (!k || e.data == null || e.data.length != 1 || e.inputType != 'insertText') return // бір таңба тергенде; қойылған мәтінді төмендегі input тазалайды
		if ((DP[k] ? /[^\d.,\s]/ : /[^\d\s]/).test(e.data)) e.preventDefault()
	}, true)
	// қою, автотолтыру, т.б. — мәнді тазалап, шегіне дейін қысқарту (басқа өңдеуіштерден бұрын: capture)
	document.addEventListener('input', function (e) {
		var el = e.target, k = kind(el); if (!k) return
		var v = clean(el.value, k), mx = num(el.getAttribute('data-max') || (k == 'pct' ? '100' : ''))
		if (mx !== null && v !== '' && num(v) > mx) v = String(mx).replace('.', ',')
		if (v !== el.value) el.value = v
	}, true)
	// мобильде сандық пернетақта
	document.addEventListener('focusin', function (e) {
		var el = e.target, k = kind(el); if (!k || el.getAttribute('inputmode')) return
		el.setAttribute('inputmode', DP[k] ? 'decimal' : 'numeric'); el.setAttribute('autocomplete', 'off')
	}, true)
	window.inp_num = num; window.inp_kind = kind; window.inp_clean = clean; window.inp_dp = DP
})();
