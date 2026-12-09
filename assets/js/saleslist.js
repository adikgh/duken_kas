// Сату тізімі: жолды басқанда оң жақ панель ашылады. БҰЛ ФАЙЛ adm.duken.c және pos.duken.c assets/js/ ішінде БІРДЕЙ (cmp)
(function () {
	var cur = 0
	var tw = function (k, d) { return (typeof window.w == 'function' && window.w(k, d)) || (window.bw && window.bw[k]) || d } // сөздер: pos — w(), adm — window.bw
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
		}).catch(function () { p.querySelector('.sl_pc').innerHTML = '<p class="sp_empty">' + tw('Connection error', 'Байланыс қатесі') + '</p>' })
	}
	window.sl_open = open
	// Чек коды (14 сан, 9…) бойынша іздеу (сканер не қолмен): бір сатылым табылса панелі бірден ашылады
	;(function (f) { document.readyState == 'loading' ? document.addEventListener('DOMContentLoaded', f) : f() })(function () { var q = (new URLSearchParams(location.search).get('q') || '').replace(/\D/g, ''), r = document.querySelectorAll('.sl_row_o'); if (/^9\d{13}$/.test(q) && r.length == 1) open(r[0].getAttribute('data-oid')) })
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
			if (d == 'yes' || d == 'yes_open') { if (window.mess) mess(tw('Payment accepted', 'Төлем қабылданды')); location.reload(); return }
			w.querySelectorAll('button').forEach(function (b) { b.disabled = false })
			if (d == 'noshift' && window.sh_noshift) { close(); window.sh_noshift(); return }
			if (window.mess) mess(d == 'already' ? tw('This order is already paid', 'Бұл тапсырыс төленген') : d == 'locked' ? tw('Closed order cannot be changed', 'Жабық тапсырысты өзгертуге болмайды') : tw('Error, try again', 'Қате, қайта көріңіз'))
		}).catch(function () { w.querySelectorAll('button').forEach(function (b) { b.disabled = false }); if (window.mess) mess(tw('Connection error', 'Байланыс қатесі')) })
	}
})()

/* Сүзгі: кассир / төлем / күй таңдалғанда бірден көрсетеді (Berik тізімдеріндегідей) */
$(document).on('change', '.sl_f select', function () { if (this.form) this.form.submit() }); // jQuery: bsel-дің .trigger('change')-ын да ұстайды

// Сүзгідегі тізім (кассир): Berik bsel түрі. Админде berik_admin.js өзі жасайды — бұл тек әлі оралмаған select-ке (кассада)
$(function () { setTimeout(function () {
	$('.sl_f select').each(function () {
		var s = $(this); if (s.parent().hasClass('bsel') || s.data('bsel')) return
		s.data('bsel', 1)
		var wrap = $('<div class="bsel"></div>'), btn = $('<div class="bsel_btn" role="button" tabindex="0"><span class="bsel_txt"></span><i class="far fa-angle-down"></i></div>'), list = $('<div class="bsel_list"></div>')
		s.after(wrap); wrap.append(s, btn); $('body').append(list)
		btn.find('.bsel_txt').text(s.find('option:selected').text()); wrap.toggleClass('bsel_on', s.prop('selectedIndex') > 0)
		s.find('option').each(function (i) { list.append($('<div class="bsel_i"></div>').text($(this).text()).attr('data-i', i).toggleClass('bsel_act', this.selected)) })
		function shut() { wrap.removeClass('bsel_open'); list.removeClass('pop_on') }
		btn.on('click keydown', function (e) {
			if (e.type == 'keydown' && e.key != 'Enter' && e.key != ' ') return
			e.preventDefault(); e.stopPropagation()
			if (wrap.hasClass('bsel_open')) return shut()
			var r = btn[0].getBoundingClientRect()
			list.css({ left: r.left, top: r.bottom + 6, minWidth: r.width }); wrap.addClass('bsel_open'); list.addClass('pop_on')
		})
		list.on('click', '.bsel_i', function (e) { e.stopPropagation(); var i = +$(this).attr('data-i'); shut(); if (i != s.prop('selectedIndex')) { s.prop('selectedIndex', i).trigger('change') } })
		$(document).on('click', shut); $(window).on('scroll resize', shut)
	})
}, 0) })
