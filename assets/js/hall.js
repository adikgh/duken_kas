// Зал схемасы (hall/index.php), iiko үлгісімен: бос үстел → жаңа тапсырыс, бос емес → тапсырыс парағы.
// Үстел түсі: бос / тапсырыс ашық (көк) / тағам дайын (сары) / столда (көгілдір) / пречек берілді (қызыл).
(function () {
	var root = document.querySelector('.hall')
	if (!root) return
	var W = JSON.parse(root.getAttribute('data-w') || '{}')
	var grid = root.querySelector('.hall_grid'), zbox = root.querySelector('.hall_zones'), sum = root.querySelector('.hall_sum')
	var sheet = document.querySelector('.hl_sheet'), body = sheet.querySelector('.hl_sh_body')
	var data = { tables: [], orders: [] }, zone = localStorage.getItem('hall_zone') || '', cur = 0, busy = false
	var ST_CLR = { 1: '#2f6fde', 8: '#8b5cf6', 2: '#e0a800', 9: '#06a3c4' }

	function say(t) { if (typeof window.mess == 'function') window.mess(t); else alert(t) }
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] }) }
	function money(n) { return String(Math.round(n || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' тг' }
	function post(url, d) {
		var f = new URLSearchParams(); for (var k in d) f.append(k, d[k])
		return fetch(url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.text() })
	}
	function byTable() { var m = {}; data.orders.forEach(function (o) { m[o.table] = o }); return m }
	function state(o) {
		if (!o) return 'free'
		if (o.bill) return 'bill'
		if (o.st == 2) return 'ready'
		if (o.st == 9) return 'served'
		return 'open'
	}
	function stName(o) { return W['st' + o.st] || '' }

	function load() {
		if (busy) return
		fetch('/hall/get.php?list', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json() }).then(function (d) {
			if (!d.ok) return
			data = d; render()
			if (cur && !sheet.hidden) { var o = data.orders.filter(function (x) { return x.id == cur })[0]; if (o) openSheet(o); else closeSheet() }
		}).catch(function () {})
	}

	function render() {
		var m = byTable(), zones = [], cnt = {}
		data.tables.forEach(function (t) { if (zones.indexOf(t.zone) < 0) zones.push(t.zone); if (m[t.id]) cnt[t.zone] = (cnt[t.zone] || 0) + 1 })
		if (zone && zones.indexOf(zone) < 0) zone = ''
		// аймақ табтары (біреу ғана болса — жасырын)
		var named = zones.filter(function (z) { return z !== '' })
		zbox.innerHTML = named.length ? ['<button type="button" class="hl_zone" role="tab" data-z="" aria-selected="' + (zone === '') + '">' + esc(W.all) + ' <b>' + data.orders.length + '</b></button>']
			.concat(named.map(function (z) { return '<button type="button" class="hl_zone" role="tab" data-z="' + esc(z) + '" aria-selected="' + (zone === z) + '">' + esc(z) + (cnt[z] ? ' <b>' + cnt[z] + '</b>' : '') + '</button>' })).join('') : ''
		var list = data.tables.filter(function (t) { return zone === '' || t.zone === zone })
		var occ = 0, money_open = 0
		data.orders.forEach(function (o) { occ++; money_open += o.total })
		sum.innerHTML = W.busy + ': <b>' + occ + ' / ' + data.tables.length + '</b> · ' + W.total + ': <b>' + money(money_open) + '</b>'
		if (!list.length) { grid.innerHTML = '<div class="hl_empty">' + esc(W.empty) + '</div>'; return }
		var html = '', lastZ = null
		list.forEach(function (t) {
			if (zone === '' && named.length && t.zone !== lastZ) { html += '<div class="hl_zn">' + esc(t.zone || '—') + '</div>'; lastZ = t.zone }
			var o = m[t.id], s = state(o)
			html += '<button type="button" class="hl_t hl_s_' + s + '" data-t="' + t.id + '"' + (o ? ' data-o="' + o.id + '"' : '') + '>'
				+ '<span class="hl_nm">' + esc(t.name) + '</span>'
				+ (o ? '<span class="hl_tm">' + o.min + ' ' + esc(W.min) + '</span><span class="hl_bdg">' + esc(o.bill ? W.bill : stName(o)) + '</span>'
					+ '<span class="hl_meta">#' + esc(o.num) + (o.unpaid ? ' · ' + esc(W.unpaid) : '') + '</span><span class="hl_sum">' + money(o.total) + '</span>'
					: '<span class="hl_meta">' + (t.seats ? t.seats + ' ' + esc(W.seats) : esc(W.free)) + '</span><span class="hl_plus"><i class="far fa-plus"></i> ' + esc(W.free) + '</span>')
				+ '</button>'
		})
		grid.innerHTML = html
	}

	function tableName(id) { var t = data.tables.filter(function (x) { return x.id == id })[0]; return t ? t.name : '' }

	function openSheet(o) {
		cur = o.id
		var items = o.items.map(function (i) { return '<div class="hl_it"><span>' + esc(i[0]) + '</span><span>×' + i[1] + '</span><span>' + money(i[1] * i[2]) + '</span></div>' }).join('')
		body.innerHTML = '<div class="hl_sh_h">' + esc(tableName(o.table)) + '</div>'
			+ '<div class="hl_sh_sub"><span class="hl_sh_st" style="background:' + (o.bill ? '#dc2626' : (ST_CLR[o.st] || '#6b716d')) + '">' + esc(o.bill ? W.bill : stName(o)) + '</span>#' + esc(o.num) + ' · ' + o.min + ' ' + esc(W.min) + (o.waiter ? ' · ' + esc(o.waiter) : '') + '</div>'
			+ '<div class="hl_items">' + items + (o.svc ? '<div class="hl_it"><span>' + esc(W.svc) + '</span><span></span><span>' + money(o.svc) + '</span></div>' : '') + '</div>'
			+ '<div class="hl_tot"><span>' + esc(W.total) + '</span><span>' + money(o.total) + '</span></div>'
			+ '<div class="hl_acts">'
			+ '<a class="hl_btn" href="/cashbox/?id=' + o.id + '&hall=1"><i class="far fa-plus-circle"></i>' + esc(W.add) + '</a>'
			+ '<button type="button" class="hl_btn" data-a="pre"><i class="far fa-receipt"></i>' + esc(W.pre) + '</button>'
			+ '<button type="button" class="hl_btn" data-a="move"><i class="far fa-exchange-alt"></i>' + esc(W.move) + '</button>'
			+ (o.unpaid ? '<button type="button" class="hl_btn hl_btn_g" data-a="pay"><i class="far fa-wallet"></i>' + esc(W.pay) + '</button>'
				: '<button type="button" class="hl_btn hl_btn_g" data-a="close"><i class="far fa-check"></i>' + esc(W.close) + '</button>')
			+ '</div>'
		sheet.hidden = false
	}
	function closeSheet() { sheet.hidden = true; cur = 0 }

	function payView(o) {
		var red = data.red > 0 ? Math.round(o.total * (1 + data.red / 100)) : 0
		body.innerHTML = '<div class="hl_sh_h">' + esc(W.how) + '</div><div class="hl_sh_sub">' + esc(tableName(o.table)) + ' · #' + esc(o.num) + ' · <b>' + money(o.total) + '</b></div>'
			+ '<div class="hl_pay">'
			+ '<button type="button" class="hl_btn" data-m="cash"><i class="far fa-money-bill-wave"></i>' + esc(W.cash) + '</button>'
			+ '<button type="button" class="hl_btn" data-m="qr"><i class="far fa-qrcode"></i>Kaspi QR</button>'
			+ '<button type="button" class="hl_btn" data-m="transfer"><i class="far fa-exchange-alt"></i>' + esc(W.transfer) + '</button>'
			+ (red ? '<button type="button" class="hl_btn" data-m="red"><i class="far fa-percent"></i>RED ' + data.red + '%<small>' + money(red) + '</small></button>' : '')
			+ '</div><p class="hl_hint">' + esc(W.mixed) + '</p>'
			+ '<div class="hl_acts" style="margin-top:16px"><button type="button" class="hl_btn" data-a="back"><i class="far fa-arrow-left"></i>' + esc(W.back) + '</button></div>'
	}
	function moveView(o) {
		var m = byTable(), free = data.tables.filter(function (t) { return !m[t.id] })
		body.innerHTML = '<div class="hl_sh_h">' + esc(W.move) + '</div><div class="hl_sh_sub">' + esc(tableName(o.table)) + ' → ' + esc(W.pick) + '</div>'
			+ '<div class="hl_mv">' + free.map(function (t) { return '<button type="button" class="hl_btn" data-mv="' + t.id + '">' + esc(t.name) + '</button>' }).join('') + '</div>'
			+ '<div class="hl_acts" style="margin-top:16px"><button type="button" class="hl_btn" data-a="back"><i class="far fa-arrow-left"></i>' + esc(W.back) + '</button></div>'
	}
	function done(ok) { busy = false; if (ok) { say(W.done); closeSheet() } else say(W.err); load() }

	// оқиғалар
	zbox.addEventListener('click', function (e) { var b = e.target.closest('.hl_zone'); if (!b) return; zone = b.getAttribute('data-z'); localStorage.setItem('hall_zone', zone); render() })
	grid.addEventListener('click', function (e) {
		var b = e.target.closest('.hl_t'); if (!b) return
		var oid = b.getAttribute('data-o')
		if (!oid) { location.href = '/cashbox/?table=' + b.getAttribute('data-t'); return } // бос үстел → жаңа тапсырыс осы үстелге
		var o = data.orders.filter(function (x) { return x.id == oid })[0]; if (o) openSheet(o)
	})
	sheet.addEventListener('click', function (e) {
		if (e.target.closest('.hl_x') || e.target.classList.contains('hl_sheet_bg')) return closeSheet()
		var o = data.orders.filter(function (x) { return x.id == cur })[0]; if (!o) return
		var a = e.target.closest('[data-a]'), m = e.target.closest('[data-m]'), mv = e.target.closest('[data-mv]')
		if (a) {
			var k = a.getAttribute('data-a')
			if (k == 'back') return openSheet(o)
			if (k == 'pay') return payView(o)
			if (k == 'move') return moveView(o)
			if (k == 'pre') {
				window.open('/orders/order_print.php?orderID=' + o.id + '&kind=client&pre=1', 'mywin', 'width=570,height=570,left=250,top=50')
				post('/hall/get.php?bill', { id: o.id }).then(load)
				return
			}
			if (k == 'close') { busy = true; a.disabled = true; post('/orders/get.php?change_status', { id: 4, order_id: o.id }).then(function (r) { done(r.trim() == 'yes' || r.trim() == '') }); return }
		}
		if (m) { busy = true; m.disabled = true; post('/orders/get.php?mark_paid', { order_id: o.id, method: m.getAttribute('data-m') }).then(function (r) { done(/^yes/.test(r.trim())) }); return }
		if (mv) { busy = true; post('/hall/get.php?move', { id: o.id, table: mv.getAttribute('data-mv') }).then(function (r) { busy = false; var j = {}; try { j = JSON.parse(r) } catch (x) {} if (j.ok) closeSheet(); else say(W.err); load() }) }
	})
	document.addEventListener('keydown', function (e) { if (e.key == 'Escape' && !sheet.hidden) closeSheet() })

	load()
	setInterval(load, 10000)
	document.addEventListener('visibilitychange', function () { if (!document.hidden) load() })
})()
