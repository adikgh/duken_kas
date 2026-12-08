// Сату тізімі: жолды басқанда оң жақ панель ашылады. БҰЛ ФАЙЛ adm.duken.c және pos.duken.c assets/js/ ішінде БІРДЕЙ (cmp)
(function () {
	var cur = 0
	function pop() { return document.querySelector('.sl_pop') }
	function close() {
		var p = pop(); if (!p) return
		p.classList.remove('pop_bl_act')
		document.querySelectorAll('.sl_row_o.sl_on').forEach(function (r) { r.classList.remove('sl_on') })
		cur = 0
	}
	function open(id) {
		var p = pop(); if (!p) return
		cur = id
		document.querySelectorAll('.sl_row_o').forEach(function (r) { r.classList.toggle('sl_on', r.getAttribute('data-oid') == id) })
		p.querySelector('.sl_pc').innerHTML = '<p class="sp_empty">…</p>'
		p.querySelector('.sl_pt').textContent = ''
		p.classList.add('pop_bl_act')
		fetch('/orders/sl_panel.php?id=' + encodeURIComponent(id), { credentials: 'same-origin' }).then(function (r) { return r.text() }).then(function (t) {
			if (cur != id) return
			var c = p.querySelector('.sl_pc'); c.innerHTML = t
			var sp = c.querySelector('.sp'); if (sp) { p.querySelector('.sl_pt').textContent = sp.getAttribute('data-title') || '' }
			if (window.jQuery && jQuery.fn.mask) jQuery(c).find('.fr_phone').mask('8 (700) 000-00-00')
		}).catch(function () { p.querySelector('.sl_pc').innerHTML = '<p class="sp_empty">Байланыс қатесі</p>' })
	}
	window.sl_open = open
	document.addEventListener('click', function (e) {
		var t = e.target
		if (!t.closest) return
		if (t.closest('.sl_pop_x')) { close(); return }
		var ic = t.closest('.sl_open_id'); if (ic) { open(ic.getAttribute('data-id')); return }
		var pm = t.closest('.sp_pm')
		if (pm) { pay(pm); return }
		var tr = t.closest('.sl_row_o')
		if (!tr || t.closest('a') || t.closest('.sl_pop')) return
		if (tr.classList.contains('sl_on')) close(); else open(tr.getAttribute('data-oid'))
	})
	document.addEventListener('keydown', function (e) {
		if (e.key == 'Escape') close()
		var tr = document.activeElement
		if (e.key == 'Enter' && tr && tr.classList && tr.classList.contains('sl_row_o')) open(tr.getAttribute('data-oid'))
	})
	// Төленбеген тапсырыс (тек кассада): «Төледі» — төлем түрі таңдалады
	function pay(btn) {
		var w = btn.closest('.sp_pay'), id = w.getAttribute('data-id'), f = new FormData()
		f.append('order_id', id); f.append('method', btn.getAttribute('data-m'))
		w.querySelectorAll('button').forEach(function (b) { b.disabled = true })
		fetch('/orders/get.php?mark_paid', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.text() }).then(function (d) {
			d = d.trim()
			if (d == 'yes' || d == 'yes_open') { if (window.mess) mess('Төлем қабылданды'); location.reload(); return }
			w.querySelectorAll('button').forEach(function (b) { b.disabled = false })
			if (d == 'noshift' && window.sh_noshift) { close(); window.sh_noshift(); return }
			if (window.mess) mess(d == 'already' ? 'Бұл тапсырыс төленген' : d == 'locked' ? 'Жабық тапсырысты өзгертуге болмайды' : 'Қате, қайта көріңіз')
		}).catch(function () { w.querySelectorAll('button').forEach(function (b) { b.disabled = false }); if (window.mess) mess('Байланыс қатесі') })
	}
})()

/* Сүзгі: кассир / төлем / күй таңдалғанда бірден көрсетеді (Berik тізімдеріндегідей) */
$(document).on('change', '.sl_f select', function () { if (this.form) this.form.submit() }); // jQuery: bsel-дің .trigger('change')-ын да ұстайды
