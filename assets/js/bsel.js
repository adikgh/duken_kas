// Berik ашылмалы тізімі БАРЛЫҚ <select>-ке (2026-12-09). БҰЛ ФАЙЛ adm.duken.c және pos.duken.c assets/js/ ішінде БІРДЕЙ.
// Нағыз <select> орнында жасырын қалады: таңдағанда соған 'change' жіберіледі, форма мен бұрынғы логика өзгермейді.
// Тізім body-ге fixed болып ашылады (терезе ішінде кесілмейді). Опциялар ашқан сайын қайта оқылады; .val() арқылы өзгерсе де жазу жаңарады.
// Өткізіп жіберу: multiple, .no_bsel, басынан жасырын select (display:none, .bsel_f-тен басқа). Сүзгі жолағындағыларды berik_admin.js / saleslist.js өзі жасайды.
(function () {
	if (!window.jQuery) return
	var $ = jQuery, cur = null, list = null

	function txt(s) { var o = s.options[s.selectedIndex]; return o ? o.text : '' }
	function shut() { if (!cur) return; $(cur).closest('.bsel').removeClass('bsel_open'); cur = null; if (list) list.removeClass('pop_on') }
	function open(s) {
		shut()
		var w = $(s).closest('.bsel'), btn = w.find('.bsel_btn')[0], r = btn.getBoundingClientRect()
		if (!list) { list = $('<div class="bsel_list bsel_fl" role="listbox"></div>').appendTo('body'); list.on('mousedown click', function (e) { e.stopPropagation() }) }
		list.empty()
		$.each(s.options, function (i, o) {
			if (o.hidden) return
			var it = $('<div class="bsel_i" role="option"></div>').attr('data-i', i).toggleClass('bsel_act', i == s.selectedIndex).toggleClass('bsel_dis', o.disabled)
			var sub = o.getAttribute('data-sub')
			if (sub) it.addClass('bsel_i2').append($('<span></span>').text(o.text)).append($('<small></small>').text(sub)); else it.text(o.text)
			list.append(it)
		})
		var below = innerHeight - r.bottom, h = Math.min(360, list[0].scrollHeight + 2), up = below < h + 12 && r.top > below
		list.css({ left: Math.max(8, Math.min(r.left, innerWidth - Math.max(r.width, 200) - 8)), minWidth: r.width, top: up ? Math.max(8, r.top - h - 6) : r.bottom + 6, maxHeight: up ? Math.min(360, r.top - 14) : Math.min(360, below - 14) })
		list.off('click.b').on('click.b', '.bsel_i', function () {
			if ($(this).hasClass('bsel_dis')) return
			var i = +$(this).attr('data-i'); shut()
			if (i != s.selectedIndex) { s.selectedIndex = i; sync(s); $(s).trigger('change') }
			$(s).closest('.bsel').find('.bsel_btn').trigger('focus')
		})
		w.addClass('bsel_open'); list.addClass('pop_on'); cur = s
		var a = list.find('.bsel_act')[0]; if (a) a.scrollIntoView({ block: 'nearest' })
	}
	function sync(s) {
		var w = $(s).closest('.bsel'); if (!w.length) return
		w.find('.bsel_txt').text(txt(s)); w.toggleClass('bsel_on', s.selectedIndex > 0 && !w.hasClass('bsel_form')).toggleClass('bsel_dis', s.disabled)
	}
	function enhance(s) {
		var q = $(s)
		if (q.data('bsel') || s.multiple || q.hasClass('no_bsel') || q.parent().hasClass('bsel')) return
		if (!q.hasClass('bsel_f') && getComputedStyle(s).display == 'none') return // өзі жасырын select (ата-анасы жасырын болса да безендіріледі)
		q.data('bsel', 1)
		var w = $('<div class="bsel bsel_form"></div>'), btn = $('<div class="bsel_btn" role="combobox" tabindex="0" aria-haspopup="listbox"><span class="bsel_txt"></span><i class="far fa-angle-down"></i></div>')
		if (s.getAttribute('aria-label')) btn.attr('aria-label', s.getAttribute('aria-label'))
		q.after(w); w.append(q, btn); sync(s)
		btn.on('click', function (e) { e.preventDefault(); e.stopPropagation(); if (s.disabled) return; if (cur === s) shut(); else open(s) })
		btn.on('keydown', function (e) {
			if (e.key == 'Enter' || e.key == ' ' || e.key == 'ArrowDown' && e.altKey) { e.preventDefault(); if (cur === s) shut(); else if (!s.disabled) open(s) }
			else if ((e.key == 'ArrowDown' || e.key == 'ArrowUp') && !s.disabled) { e.preventDefault(); var i = s.selectedIndex + (e.key == 'ArrowDown' ? 1 : -1); if (i >= 0 && i < s.options.length) { s.selectedIndex = i; sync(s); q.trigger('change'); if (cur === s) open(s) } }
			else if (e.key == 'Escape') shut()
		})
		q.on('change.bsel', function () { sync(s) })
		// опциялар JS-пен ауысса (мысалы, санаттар қайта жүктелсе) жазу жаңарады
		if (window.MutationObserver) new MutationObserver(function () { sync(s) }).observe(s, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] })
	}
	// .val('x') / .prop('selectedIndex') — change жібермейді, сондықтан jQuery арқылы қойылғанын ұстаймыз
	var vh = $.valHooks.select, set0 = vh && vh.set
	if (vh) vh.set = function (el, v) { var r = set0 ? set0.apply(this, arguments) : undefined; sync(el); return r }

	function scan(root) { $(root || document).find('select').each(function () { enhance(this) }) }
	window.bsel_scan = scan
	$(function () {
		setTimeout(function () { scan() }, 0) // сүзгі тізімдері алдымен өз түрімен жасалсын
		if (window.MutationObserver) {
			var t = 0
			new MutationObserver(function (m) {
				for (var i = 0; i < m.length; i++) for (var j = 0; j < m[i].addedNodes.length; j++) {
					var n = m[i].addedNodes[j]
					if (n.nodeType == 1 && (n.tagName == 'SELECT' || n.querySelector && n.querySelector('select'))) { clearTimeout(t); t = setTimeout(function () { scan() }, 30); return }
				}
			}).observe(document.body, { childList: true, subtree: true })
		}
	})
	$(document).on('mousedown click', function (e) { if (cur && !$(e.target).closest('.bsel_fl, .bsel_open').length) shut() })
	$(window).on('resize', shut)
	document.addEventListener('scroll', function (e) { if (cur && !(list && list[0].contains(e.target))) shut() }, true)
	$(document).on('keydown', function (e) { if (e.key == 'Escape') shut() })
})()
