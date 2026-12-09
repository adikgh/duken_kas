// start jquery
$(document).ready(function() {

   // Себет қорғанысы (2026-11-21): «Өзгерту» бетінде (?id=) сервер төленген тапсырысты өзгертуге рұқсат етеді (cb_edit=1).
   // Сервер «paid» не «locked» қайтарса — бұл бет ескі (тапсырыс сақталып қойған), бетті жаңартып, жаңа себетке өтеміз.
   var cb_edit = /[?&]id=/.test(location.search) ? 1 : 0
   $.ajaxPrefilter(function (o) {
      if (cb_edit && o.url && o.url.indexOf('/cashbox/get.php') === 0) o.data = (o.data ? o.data + '&' : '') + 'cb_edit=1'
   })
   var cb_stale = false
   $(document).ajaxSuccess(function (e, xhr, o, data) {
      if (cb_stale || !o.url || o.url.indexOf('/cashbox/get.php') !== 0) return
      // Бір тапсырыс = бір точка (сервер басқа точканың тағамын қоспайды, аралас тапсырысты сақтамайды)
      if (data === 'branch') mess(w('Item of another branch', 'Бұл тағам басқа точканікі: оны бөлек кассада ашыңыз'))
      if (data === 'branch_mix') mess(w('Cart has items of several branches', 'Себетте екі точканың тауары бар: бір чек — бір точка'))
      if (data === 'paid' || data === 'locked') {
         cb_stale = true
         mess(data === 'paid' ? w('Order already saved', 'Бұл тапсырыс сақталып қойған, бет жаңартылады') : w('Closed order cannot be edited', 'Жабық тапсырысты өзгертуге болмайды'))
         setTimeout(function () { if (cb_edit) location.href = '/orders/'; else location.reload() }, 1200)
      }
   })


   // 
   var cash_bl1_lq = new Swiper(".cash_bl1_lq", {
      slidesPerView: 'auto',
      spaceBetween: 20,
   });



	// cashbox_add
	// Бір тағам үшін бір сұраныс: жауап келгенше сол карточка қайта басылмайды (интернет баяу болса екі-үш рет қосылып кетпесін).
	// Басқа тағамды бірден басуға болады.
	var add_busy = {}

	// Опт: кг тағамның салмағын сұрау (1 кг бағасы × салмақ = сома). ok(kg) — сан, бас тартса шақырылмайды.
	function kg_ask(nm, per_kg, cur, ok, u) {
		u = u || w('kg', 'кг')
		var fmt = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸' }
		window.np_ask({ t: nm || '', s: fmt(per_kg) + ' / ' + u, u: u, num: 'kg', pos: true, ok_l: w('Add', 'Қосу'), val: cur || '',
			quick: [['0,5', 0.5], ['1', 1], ['1,5', 1.5], ['2', 2]], sum: function (v) { return v > 0 ? fmt(v * per_kg) : '' },
			ok: function (v) { v = Math.round(v * 1000) / 1000; if (v > 0) ok(v) } })
	}
	window.kg_ask = kg_ask
	$('html').on('click', '.cashbox_kg', function () {
		var b = $(this)
		kg_ask(b.data('nm'), +b.data('kg'), b.data('w'), function (kg) {
			$.post('/cashbox/get.php?cashbox_kg', { id: b.data('id'), kg: kg }, function (d) { if (d == 'yes') cart_refresh(); else mess(w('Error, try again', 'Қате, қайта көріңіз')) })
		}, b.data('u'))
	})

	$('html').on('click', '.cashbox_add', function (e, kg) {
      btn = $(this)
      if (btn.data('kg') && !kg) { var kb = btn; kg_ask(btn.data('nm'), +btn.data('kg'), '', function (v) { kb.trigger('click', [v]) }, btn.data('u')); return }
      var ak = String(btn.data('id'))
      if (add_busy[ak]) return
      add_busy[ak] = 1; btn.addClass('cb_busy')
      var b = btn, free = function(){ delete add_busy[ak]; b.removeClass('cb_busy') }; setTimeout(free, 8000)
      $.ajax({
         url: "/cashbox/get.php?cashbox_add",
         type: "POST",
         dataType: "html",
         data: ({
            id: btn.data('id'),
            oid: btn.data('oid'),
            kg: kg || '',
         }),
         complete: function(){ cart_after(free) },
         success: function(data){ 
            if (data == 'yes') cart_refresh();
            else if (data == 'kg') mess(w('Enter the weight', 'Салмағын жазыңыз'));
            // else if (data == 0) mess(w('Out of stock', 'Тауар қалмады'));
            else console.log(data);
            // console.log(data);
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
	})


   // cashbox_search
   $('.catalog_ubd').on('click', function() {
      btn = $(this)

      $.ajax({
         url: "/cashbox/product_ct.php?catalog",
         type: "POST",
         dataType: "html",
         data: ({
            catalog_id: $(this).data('id'),
            cashbox_id: $(this).data('cashbox-id'),
         }),
         success: function(data){ 
            $('.hup_rcb').html(data)
            // $('.lazy_img').lazy({effect:"fadeIn", effectTime:300, threshold:0})
            console.log(data)

            $('.catalog_ubd').removeClass('hup_rcti_act')
            btn.addClass('hup_rcti_act')
            var hr = document.querySelector('.hup_rcb'); if (hr) hr.style.setProperty('--cc', btn.css('background-color'))   // тауар плиткалары санат түсімен
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
   })


   /* Санаттар карусель скролы: уақытша өшірулі, кейін қосамыз
   // Санаттар карусель: дөңгелек, сүйреу, белсенді санатқа жылжу
   ;(function () {
      var rct = $('.hup_rct'), el = rct[0]
      if (!el) return
      var act = rct.find('.hup_rcti_act')[0]
      if (act) el.scrollLeft = act.offsetLeft - 40
      el.addEventListener('wheel', function (e) {
         if (el.scrollWidth <= el.clientWidth) return
         if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) { e.preventDefault(); el.scrollLeft += e.deltaY }
      }, { passive: false })
      var down = false, moved = false, startX = 0, startLeft = 0
      rct.on('mousedown', function (e) { down = true; moved = false; startX = e.pageX; startLeft = el.scrollLeft })
      $(document).on('mousemove', function (e) {
         if (!down) return
         var dx = e.pageX - startX
         if (!moved && Math.abs(dx) > 5) { moved = true; rct.addClass('hup_rct_drag') }
         if (moved) el.scrollLeft = startLeft - dx
      })
      $(document).on('mouseup', function () {
         if (!down) return
         down = false
         setTimeout(function () { rct.removeClass('hup_rct_drag') }, 0)
      })
   })()
   */


   // Санаттар қатары: сырғытылады, сыймаса ‹ › батырмалары шығады
   if (window.hscroll) hscroll('.hup_rct')


   // hup_search: кассада тауарды атауы бойынша іздеу
   var hupSearchTimer = null, hupSearchXhr = null
   function hupSearchReset() {
      $('.hup_search_clear').addClass('dsp_n')
      $('.hup_rct').removeClass('hup_rct_off')
      var act = $('.catalog_ubd.hup_rcti_act')
      if (act.length) act.trigger('click'); else $('.catalog_ubd').first().trigger('click')
   }
   $('.hup_search_inp').on('input', function () {
      var inp = $(this), q = $.trim(inp.val())
      clearTimeout(hupSearchTimer)
      if (q == '') { if (hupSearchXhr) hupSearchXhr.abort(); hupSearchReset(); return }
      $('.hup_search_clear').removeClass('dsp_n')
      $('.hup_rct').addClass('hup_rct_off')
      hupSearchTimer = setTimeout(function () {
         if (hupSearchXhr) hupSearchXhr.abort()
         hupSearchXhr = $.ajax({
            url: "/cashbox/product_ct.php?search",
            type: "POST",
            dataType: "html",
            data: ({ q: q, cashbox_id: inp.data('cashbox-id') }),
            success: function(data){ $('.hup_rcb').html(data) },
         })
      }, 250)
   })
   $('.hup_search_inp').on('keydown', function (e) {
      if (e.key === 'Escape') { $(this).val('').trigger('input') }
      if (e.key === 'Enter') {
         e.preventDefault()
         var items = $('.hup_rcb .cashbox_add'), inp = $(this), code = $.trim(inp.val()), fast = sc_search_fast
         var fallback = function () { if (items.length == 1) items.first().trigger('click') }
         // Іздеу жолағына штрихкод жазылып Enter басылса — дәл штрихкод бойынша себетке қосады (сканер не қолмен)
         if (sc_is_code(code)) {
            scan_send(code, {
               ok: function () { inp.val('').trigger('input') },
               nf: function () {
                  // табылмады: ұзын сан не сканер болса — хабарлама, әйтпесе (мысалы, бағасы бойынша іздеу) бұрынғыдай
                  if (fast || /^\d{8,}$/.test(code)) { scan_nf(code); inp.val('').trigger('input') } else fallback()
               }
            })
         } else fallback()
      }
   })

   // ---------- Штрихкод сканері ----------
   // USB сканер кодты өте тез (әдетте 5–20 мс аралықпен) теріп, Enter жібереді. Пернелер арасы ≤ 50 мс болса, терілген жол «сканер» саналады.
   // Мәтін өрісінде (іздеу жолағынан басқа) тұрсақ араласпаймыз. Іздеу жолағында Enter-ді жоғарыдағы өңдеуші алады.
   var SC_GAP = 50, sc_buf = '', sc_last = 0, sc_search_fast = false
   function sc_is_code(s) { return /^[\p{L}\p{N}._-]{4,64}$/u.test(s) && /\d/.test(s) }
   // Дыбыс: сәтті — қысқа жоғары, табылмады — төмен (WebAudio, файлсыз)
   var sc_ac = null
   function sc_beep(ok) { try { sc_ac = sc_ac || new (window.AudioContext || window.webkitAudioContext)(); var o = sc_ac.createOscillator(), g = sc_ac.createGain(); o.frequency.value = ok ? 1250 : 320; o.type = ok ? 'sine' : 'square'; g.gain.value = .08; o.connect(g); g.connect(sc_ac.destination); o.start(); o.stop(sc_ac.currentTime + (ok ? .08 : .25)) } catch (er) { } }
   function scan_nf(code) {
      sc_beep(false)
      mess(w('Barcode not found', 'Штрихкод табылмады') + ': <b>' + $('<div>').text(code).html() + '</b>' + ' · <a href="#" class="cb_padd" data-bc="' + $('<div>').text(code).html() + '">' + w('Add product', 'Тауар қосу') + '</a>' + ' · <a href="#" class="cb_uni">' + w('Sell at a free price', 'Еркін бағамен сату') + '</a>', 'err')
   }
   // Сканерленген тауардың жолы жарық болып, көрінетін жерге айналады
   var sc_flash = 0
   function sc_hl() { if (!sc_flash) return; var r = $('.cash_bl1 .uc_ui[data-item-id="' + sc_flash + '"]').last(); sc_flash = 0; if (!r.length) return; r.addClass('uc_scan'); if (r[0].scrollIntoView) r[0].scrollIntoView({ block: 'nearest' }); setTimeout(function () { r.removeClass('uc_scan') }, 1200) }
   window.sc_hl = sc_hl
   // cb.ok() — себетке қосылды / салмақ сұралды, cb.nf() — табылмады (әдепкі: хабарлама)
   // Чек коды (9 ЖЖААКК КК СССС Б, Luhn): сканерлесе не терсе — сатылымдар тізімінде сол чек ашылады (қайта басу, қайтару)
   function rc_ok(c) { if (!/^9\d{13}$/.test(c)) return false; var s = 0; for (var i = 0; i < 13; i++) { var x = +c[12 - i]; if (i % 2 == 0) { x *= 2; if (x > 9) x -= 9 } s += x } return (10 - s % 10) % 10 == +c[13] }
   window.rc_ok = rc_ok
   function scan_send(code, cb) {
      var oid = $('.hup_search_inp').data('cashbox-id'); cb = cb || {}
      if (rc_ok(code)) { if (cb.ok) cb.ok(); sc_beep(true); location.href = '/orders/?q=' + code; return }
      if (!oid) return
      $.ajax({
         url: '/cashbox/get.php?scan', type: 'POST', dataType: 'html', data: { code: code, oid: oid },
         success: function (d) {
            d = $.trim(d)
            if (d == 'nf') { if (cb.nf) cb.nf(); else scan_nf(code); return }
            if (cb.ok) cb.ok()
            if (d == 'yes' || d.indexOf('yes:') == 0) { sc_beep(true); sc_flash = +d.split(':')[1] || 0; cart_refresh() }
            else if (d.indexOf('kg:') == 0) {
               // кг (бөлшек) тауар: бұрынғы салмақ терезесі, сосын сол cashbox_add жолы
               var o = {}; try { o = JSON.parse(d.slice(3)) } catch (er) { return }
               sc_beep(true)
               kg_ask(o.nm, +o.price, '', function (kg) {
                  $.post('/cashbox/get.php?cashbox_add', { id: o.id, oid: oid, kg: kg }, function (r) { if ($.trim(r) == 'yes') { sc_flash = o.id; cart_refresh() } })
               }, o.u)
            }
         }
      })
   }
   document.addEventListener('keydown', function (e) {
      if (e.ctrlKey || e.altKey || e.metaKey) return
      var t = e.target, tag = t && t.tagName, search = !!(t && t.classList && t.classList.contains('hup_search_inp'))
      if (!search && t && (tag == 'INPUT' || tag == 'TEXTAREA' || tag == 'SELECT' || t.isContentEditable)) { sc_buf = ''; return }
      if (e.key == 'Enter') {
         var run = sc_buf; sc_buf = ''
         if (search) { sc_search_fast = run.length >= 4 && run === $.trim(t.value); return }
         if (run.length >= 4 && Date.now() - sc_last <= SC_GAP * 4 && $('.hup_search_inp').length) {
            e.preventDefault(); e.stopPropagation()
            // төлем не басқа терезе ашық тұрса — төленіп жатқан себетке тауар қосылмайды
            if ($('.pop_bl_act, .kg_pop, .ask_bg').length) { sc_beep(false); mess(w('Close the window first, then scan', 'Алдымен ашық терезені жабыңыз, сосын сканерлеңіз'), 'warn'); return }
            scan_send(run)
         }
         return
      }
      if (!e.key || e.key.length != 1) return
      var now = Date.now()
      if (now - sc_last > SC_GAP) sc_buf = ''
      sc_last = now; sc_buf += e.key
   }, true)
   $('.hup_search_clear').on('click', function () { $('.hup_search_inp').val('').trigger('input').focus() })
   $('.catalog_ubd').on('mousedown', function () {
      if ($('.hup_search_inp').val() != '') { $('.hup_search_inp').val(''); $('.hup_search_clear').addClass('dsp_n'); $('.hup_rct').removeClass('hup_rct_off') }
   })


   // cashbox_search
   $('.cashbox_search').on('input', function() {
      if ($('.cashbox_search').val() == '') {
         $('.cash_bl1_l').removeClass('cash_bl1_act')
         $('.cash_bl1_lm').removeClass('dsp_n')
      } else {
         $('.cash_bl1_lm').addClass('dsp_n')
         $('.cash_bl1_l').addClass('cash_bl1_act') 
         $.ajax({
            url: "/cashbox/get.php?cashbox_search",
            type: "POST",
            dataType: "html",
            data: ({
               inp: $('.cashbox_search').val(),
               oid: $('.cashbox_search').data('oid'),
            }),
            success: function(data){ 
               if (data == 'yes') cart_refresh();
               else if (data == 0) mess(w('Out of stock', 'Тауар қалмады'));
               else console.log(data);
            },
            beforeSend: function(){ },
            error: function(data){ }
         })
         $.ajax({
            url: "/cashbox/search.php?product_search",
            type: "POST",
            dataType: "html",
            data: ({ 
               result: $('.cashbox_search').val(),
               oid: $('.cashbox_search').data('oid'),
            }),
            success: function(data){
               $('.cash_bl1_lsr .uc_uc').html(data)
               $('.lazy_img').lazy({effect:"fadeIn", effectTime:300, threshold:0})
               console.log(data)
            },
            beforeSend: function(){ },
            error: function(data){ }
         })
      }
   })

	// Себеттегі +/−/өшіру: бір басу — бір сұраныс
	var cart_lock = false
	// cashbox_remove
	$('html').on('click', '.cashbox_remove', function () {
		if (cart_lock) return // сұраныс біткенше қайта басылмайды
		var b = $(this); btn = b; cart_lock = true; b.addClass('cb_busy')
		var free = function(){ cart_lock = false; b.removeClass('cb_busy') }; setTimeout(free, 5000)
      $.ajax({
         url: "/cashbox/get.php?cashbox_remove",
         type: "POST",
         dataType: "html",
         data: ({ id: btn.data('id'), }),
         complete: function(){ cart_after(free) },
         success: function(data){ 
            if (data == 'yes') cart_refresh();
            else console.log(data);
         },
         beforeSend: function(){ }
      })
	})

   // cashbox_remove
	$('html').on('click', '.cashbox_plus:not(.cb_fr)', function () {
		if (cart_lock) return // сұраныс біткенше қайта басылмайды (бұрын «+» құлыпсыз еді: баяу интернетте саны көбейіп кететін)
		var b = $(this); btn = b; cart_lock = true; b.addClass('cb_busy')
		var free = function(){ cart_lock = false; b.removeClass('cb_busy') }; setTimeout(free, 5000)
      $.ajax({
         url: "/cashbox/get.php?cashbox_plus",
         type: "POST",
         dataType: "html",
         data: ({ id: btn.data('id'), }),
         complete: function(){ cart_after(free) },
         success: function(data){ 
            if (data == 'yes') cart_refresh();
            else console.log(data);
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
	})

   // cashbox_remove
	$('html').on('click', '.cashbox_minus:not(.cb_fr)', function () {
		if (cart_lock) return // сұраныс біткенше қайта басылмайды
		var b = $(this); btn = b; cart_lock = true; b.addClass('cb_busy')
		var free = function(){ cart_lock = false; b.removeClass('cb_busy') }; setTimeout(free, 5000)
      $.ajax({
         url: "/cashbox/get.php?cashbox_minus",
         type: "POST",
         dataType: "html",
         data: ({ id: btn.data('id'), }),
         complete: function(){ cart_after(free) },
         success: function(data){ 
            if (data == 'yes') cart_refresh();
            else console.log(data);
         },
         beforeSend: function(){ }
      })
	})




   // Бөлшек өлшемді жол (кг, л, м, таразы штрихкоды): − / + қадаммен (1 бірлік), қадамнан төмен түспейді — одан әрі өшіруді сұрайды
   $('html').on('click', '.cb_fr', function () {
      if (cart_lock) return
      var b = $(this), wv = +b.data('w') || 0, st = +b.data('st') || 1, nv
      if (b.hasClass('cashbox_plus')) nv = wv + st
      else if (wv - st >= st) nv = wv - st
      else if (wv > st) nv = st
      else { var rb = b.siblings('.cashbox_remove'); ask(w('Remove this line?', 'Бұл жолды өшіресіз бе?'), function () { rb.trigger('click') }); return }
      nv = Math.round(nv * 1000) / 1000
      cart_lock = true; b.addClass('cb_busy')
      var free = function(){ cart_lock = false; b.removeClass('cb_busy') }; setTimeout(free, 5000)
      $.ajax({ url: '/cashbox/get.php?cashbox_kg', type: 'POST', dataType: 'html', data: { id: b.data('id'), kg: nv },
         complete: function(){ cart_after(free) }, success: function (d) { if ($.trim(d) == 'yes') cart_refresh(); else mess(w('Error, try again', 'Қате, қайта көріңіз')) } })
   })

   // ---------- Нампад терезесі (сан, баға, жеңілдік, PIN) ----------
   // o: { t, s, val, tabs: [{k, l, u}], tab, pin, sum(v, tab) → мәтін, ok(v, tab), del: {l, fn} }
   var np_fmt = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸' }
   function np_ask(o) {
      $('.kg_pop').remove()
      var tab = o.tab || (o.tabs ? o.tabs[0].k : ''), u = ''
      var p = $('<div class="kg_pop np_pop" role="dialog" aria-modal="true"><div class="kg_box"><div class="kg_t"></div><div class="kg_s"></div><div class="np_tabs"></div>'
         + '<label class="kg_l"><input type="' + (o.pin ? 'password' : 'text') + '" inputmode="none" data-num="' + (o.pin ? 'pin' : (o.num || 'dec')) + '"' + (o.pin ? ' maxlength="4" pattern="[0-9]*"' : '') + ' class="kg_in np_in" autocomplete="off"><span class="np_u"></span></label>'
         + '<div class="kg_sum np_sum"></div><div class="np_qks"></div><div class="np_keys"></div><div class="kg_btns"><button type="button" class="btn btn_cl kg_no">' + w('Cancel', 'Болдырмау') + '</button>'
         + '<button type="button" class="btn kg_ok">OK</button></div></div></div>')
      p.find('.kg_t').text(o.t || ''); p.find('.kg_s').text(o.s || '').toggleClass('dsp_n', !o.s)
      $.each(o.tabs || [], function (i, tb) { $('<span class="np_tab"></span>').attr('data-k', tb.k).text(tb.l).appendTo(p.find('.np_tabs')) })
      $.each(['1','2','3','4','5','6','7','8','9', o.pin ? '' : ',', '0', '⌫'], function (i, k) { $('<button type="button" class="np_k"></button>').text(k).attr('data-k', k).prop('disabled', k === '').appendTo(p.find('.np_keys')) })
      $.each(o.quick || [], function (i, q) { $('<button type="button" class="np_qk"></button>').text(q[0] + (o.u ? ' ' + o.u : '')).attr('data-v', q[1]).appendTo(p.find('.np_qks')) })
      if (o.ok_l) p.find('.kg_ok').text(o.ok_l)
      if (o.del) $('<button type="button" class="np_del"></button>').html('<i class="far fa-trash-alt"></i> ' + o.del.l).appendTo(p.find('.kg_box'))
      if (o.txt) $('<input type="text" class="np_txt" maxlength="80" autocomplete="off" data-npd="off">').attr('placeholder', o.txt.ph || '').val(o.txt.val || '').insertBefore(p.find('.kg_l')).on('keydown', function (e) { if (e.key == 'Enter') { e.preventDefault(); p.find('.np_in').trigger('focus') } })
      var inp = p.find('.np_in').val(o.val != null ? String(o.val).replace('.', ',') : '')
      var val = function () { var v = parseFloat(String(inp.val()).replace(/\s/g, '').replace(',', '.')); return isFinite(v) && (o.pos ? v > 0 : v >= 0) ? v : null }
      var upd = function () {
         p.find('.np_tab').each(function () { $(this).toggleClass('np_tab_act', $(this).attr('data-k') == tab) })
         $.each(o.tabs || [], function (i, tb) { if (tb.k == tab) u = tb.u || '' }); p.find('.np_u').text(u || o.u || '')
         var v = val(); p.find('.np_sum').text(o.sum && v !== null ? o.sum(v, tab) : '')
         p.find('.kg_ok').toggleClass('btn_dis', v === null || inp.val() === '')
      }
      var sent = false, done = function () { var v = val(); if (sent || v === null || inp.val() === '') return; sent = true; var tx = o.txt ? $.trim(p.find('.np_txt').val()) : ''; p.remove(); o.ok(v, tab, tx) }
      // PIN: тек 4 сан, 5-ші сан қабылданбайды, 4 сан болса өзі жіберіледі
      inp.on('input', function () { this.value = this.value.replace(o.pin ? /\D/g : /[^\d.,]/g, ''); if (o.pin) { this.value = this.value.slice(0, 4); upd(); if (this.value.length == 4 && !p.data('pq')) { p.data('pq', 1); setTimeout(done, 120) } return } upd() }).on('keydown', function (e) { if (e.key == 'Enter') { e.preventDefault(); done() } if (e.key == 'Escape') p.remove() })
      p.on('click', '.np_k', function () { var k = $(this).attr('data-k'), s = inp.val(); if (o.pin && k != '⌫' && s.length >= 4) return; var nv = k == '⌫' ? s.slice(0, -1) : (window.inp_clean ? inp_clean(s + k, inp.attr('data-num')) + (k == ',' && s.indexOf(',') < 0 ? ',' : '') : s + k); inp.val(nv.replace(/,,$/, ',')).trigger('input'); inp.trigger('focus') })
      p.on('click', '.np_qk', function () { inp.val($(this).text().split(' ')[0]).trigger('input'); inp.trigger('focus') })
      p.on('click', '.np_tab', function () { tab = $(this).attr('data-k'); inp.val('').trigger('focus'); upd() })
      p.on('click', '.np_del', function () { p.remove(); o.del.fn() })
      p.on('click', function (e) { if (e.target === this) p.remove() })
      p.find('.kg_no').on('click', function () { p.remove() }); p.find('.kg_ok').on('click', done)
      $('body').append(p); upd(); setTimeout(function () { inp.trigger('focus'); if (!o.pin) inp.trigger('select') }, 30)
      if (o.shake) { var bx = p.find('.kg_box'); bx.addClass('np_shake'); setTimeout(function () { bx.removeClass('np_shake') }, 450) }
   }
   window.np_ask = np_ask
   // Рұқсат керек: басқа қызметкердің PIN-і сұралады. r — сервер жауабы (perm | pin_bad | pin_lock)
   function pin_ask(r, ok) {
      if (r == 'pin_lock') { mess(w('Too many wrong PINs, wait 10 minutes', 'PIN көп рет қате енгізілді, 10 минут күтіңіз')); return }
      np_ask({ shake: r == 'pin_bad', t: w('Permission required', 'Рұқсат керек'), s: r == 'pin_bad' ? w('Wrong PIN, try again', 'PIN қате, қайта енгізіңіз') : w('Enter PIN of a staff member who has this right (e.g. director)', 'Рұқсаты бар қызметкердің (мыс. директор) PIN кодын енгізіңіз'),
         pin: true, ok: function (v) { ok(String(Math.round(v))) } }) // code бағаны int: алдыңғы 0 маңызды емес
   }
   window.pin_ask = pin_ask
   // Қате жауаптарының түсінікті мәтіні
   function cb_err(d) {
      var m = { kg: w('Weighed item: change the weight', 'Салмақты тауар: салмағын өзгертіңіз'), val: w('Invalid value', 'Мән дұрыс емес'), none: w('Line not found, reload the page', 'Жол табылмады, бетті жаңартыңыз'),
         perm: w('No permission', 'Рұқсат жоқ'), pin_lock: w('Too many wrong PINs, wait 10 minutes', 'PIN көп рет қате енгізілді, 10 минут күтіңіз') }
      if (d !== 'paid' && d !== 'locked') mess(m[d] || w('Error, try again', 'Қате, қайта көріңіз'))
   }
   // Рұқсат сұрайтын сұраныс: perm / pin_bad болса PIN сұрап, қайта жібереді
   function perm_post(url, data, done) {
      $.post(url, data, function (d) {
         d = $.trim(d)
         if (d == 'perm' || d == 'pin_bad' || d == 'pin_lock') pin_ask(d, function (pin) { perm_post(url, $.extend({}, data, { pin: pin }), done) })
         else if (d == 'yes') done()
         else cb_err(d)
      }).fail(function () { mess(w('Connection lost', 'Байланыс үзілді')) })
   }

   // Әмбебап тауар: базада жоқ тауарды атауы (міндетті емес) мен бағасын жазып сату. Рұқсат «price», жоқ болса PIN сұралады
   function uni_ask() {
      var oid = $('.hup_search_inp').data('cashbox-id')
      np_ask({ t: w('Free price', 'Еркін баға'), s: w('Item not in the list: enter its price', 'Тізімде жоқ тауар: бағасын жазыңыз'), u: '₸', pos: true, ok_l: w('Add', 'Қосу'),
         txt: { ph: w('Name (optional)', 'Атауы (міндетті емес)') },
         ok: function (v, tab, nm) { perm_post('/cashbox/get.php?cashbox_uni', { oid: oid, price: Math.round(v), name: nm }, cart_refresh) } })
   }
   $('html').on('click', '.cb_uni', function (e) { e.preventDefault(); uni_ask() })
   // «+ Тауар қосу» (2026-12-09): кассадан жаңа тауар — атауы, бағасы, өлшемі, санаты, штрихкод (сканер не «Жасау»), бастапқы қалдық.
   // Сақтағанда тауар жасалып (padd::create) себетке қосылады. Өшіру жоқ, PIN жоқ. Тапылмаған штрихкод хабарындағы «Тауар қосу» да осы терезені ашады
   function padd_ask(bc0) {
      var oid = $('.hup_search_inp').data('cashbox-id'); if (!oid) return
      var bar = $('.hup_act'), cats = [], units = []
      try { cats = JSON.parse(bar.attr('data-cats') || '[]'); units = JSON.parse(bar.attr('data-units') || '[]') } catch (er) { }
      var cat = $('.hup_rcti_act').attr('data-id') || bar.attr('data-cat') || ''
      $('.kg_pop').remove()
      var e = function (s) { return $('<div>').text(s).html() }
      var p = $('<div class="kg_pop pa_pop" role="dialog" aria-modal="true"><div class="kg_box pa_box"><div class="kg_t">' + e(w('New product', 'Жаңа тауар')) + '</div>'
         + '<div class="kg_s">' + e(w('Saved to the catalog and added to the cart', 'Тауарлар тізіміне сақталып, себетке қосылады')) + '</div><div class="pa_g">'
         + '<label class="pa_f pa_w" data-k="name"><span class="pa_l">' + e(w('Name', 'Атауы')) + '</span><input type="text" name="name" maxlength="120" autocomplete="off"></label>'
         + '<label class="pa_f" data-k="price"><span class="pa_l">' + e(w('Price', 'Бағасы')) + ',&nbsp;₸</span><input type="text" name="price" inputmode="decimal" autocomplete="off"></label>'
         + '<label class="pa_f" data-k="unit"><span class="pa_l">' + e(w('Unit', 'Өлшемі')) + '</span><select name="unit"></select></label>'
         + '<label class="pa_f" data-k="catalog"><span class="pa_l">' + e(w('Category', 'Санаты')) + '</span><select name="catalog_id"></select></label>'
         + '<label class="pa_f" data-k="qty"><span class="pa_l">' + e(w('Stock (optional)', 'Қалдығы (міндетті емес)')) + '</span><input type="text" name="qty" inputmode="decimal" autocomplete="off" placeholder="0"></label>'
         + '<div class="pa_f pa_w" data-k="barcode"><span class="pa_l">' + e(w('Barcode', 'Штрихкод')) + '</span><div class="pa_bc"><input type="text" name="barcode" inputmode="numeric" maxlength="32" autocomplete="off" placeholder="' + e(w('Scan or create', 'Сканерлеңіз не жасаңыз')) + '"><button type="button" class="pa_gen">' + e(w('Create', 'Жасау')) + '</button></div></div>'
         + '</div><div class="pa_err"></div><div class="kg_btns"><button type="button" class="btn btn_cl kg_no">' + e(w('Cancel', 'Болдырмау')) + '</button><button type="button" class="btn kg_ok">' + e(w('Save and add', 'Сақтап, қосу')) + '</button></div></div></div>')
      $.each(units, function (i, u) { $('<option>').val(u[0]).text(u[1]).appendTo(p.find('[name=unit]')) })
      $.each(cats, function (i, c) { $('<option>').val(c.id).text(c.n).appendTo(p.find('[name=catalog_id]')) })
      p.find('[name=catalog_id]').val(String(cat))
      if (bc0) p.find('[name=barcode]').val(bc0)
      var err = function (k, t) { p.find('.pa_f').removeClass('pa_bad'); if (k) p.find('.pa_f[data-k=' + k + ']').addClass('pa_bad').find('input,select').trigger('focus'); p.find('.pa_err').text(t || '') }
      p.on('input', '[name=price],[name=qty]', function () { this.value = this.value.replace(/[^\d.,]/g, '') })
      p.on('keydown', 'input', function (ev) { if (ev.key == 'Enter') { ev.preventDefault(); ev.stopPropagation(); var f = p.find('input,select'), i = f.index(this); if (i < f.length - 1) f.eq(i + 1).trigger('focus'); else save() } if (ev.key == 'Escape') p.remove() })
      p.on('click', '.pa_gen', function () { $.post('/cashbox/get.php?cashbox_bcgen', function (d) { d = $.trim(d); if (/^\d{8,14}$/.test(d)) p.find('[name=barcode]').val(d) }) })
      p.on('click', function (ev) { if (ev.target === this) p.remove() })
      p.find('.kg_no').on('click', function () { p.remove() })
      var busy = false, save = function () {
         if (busy) return
         var d = { oid: oid }; p.find('input,select').each(function () { d[this.name] = $.trim($(this).val()) })
         if (d.name.length < 2) return err('name', w('Enter the name', 'Атауын жазыңыз'))
         if (!(parseFloat(d.price.replace(',', '.')) > 0)) return err('price', w('Enter the price', 'Бағасын жазыңыз'))
         if (!d.catalog_id) return err('catalog', w('Choose a category', 'Санатын таңдаңыз'))
         busy = true; p.find('.kg_ok').addClass('btn_dis')
         $.ajax({ url: '/cashbox/get.php?cashbox_padd', type: 'POST', dataType: 'json', data: d }).done(function (r) {
            busy = false; p.find('.kg_ok').removeClass('btn_dis')
            if (!r || !r.ok) {
               var m = { name: ['name', w('Enter the name', 'Атауын жазыңыз')], price: ['price', w('Wrong price', 'Баға қате')], unit: ['unit', w('Wrong unit', 'Өлшем қате')], catalog: ['catalog', w('Choose a category', 'Санатын таңдаңыз')],
                  barcode: ['barcode', w('Wrong barcode', 'Штрихкод қате')], dup_barcode: ['barcode', w('This barcode belongs to', 'Бұл штрихкод тауарда бар') + ': ' + ((r && r.product_name) || '')] }
               var x = m[r && r.error] || ['', w('Error, try again', 'Қате, қайта көріңіз')]; return err(x[0], x[1])
            }
            p.remove(); sc_beep(true); mess(w('Product added', 'Тауар қосылды') + ': <b>' + e(d.name) + '</b>')
            var add = function (kg) { $.post('/cashbox/get.php?cashbox_add', $.extend({ id: r.id, oid: oid }, kg ? { kg: kg } : {}), function (x) { if ($.trim(x) == 'yes') { sc_flash = r.id; cart_refresh() } }) }
            if (r.frac) kg_ask(d.name, Math.round(parseFloat(d.price.replace(',', '.'))), '', add, r.u); else add()
            $('.hup_rcti_act').trigger('click') // жаңа тауар тізімде де көрінсін
         }).fail(function () { busy = false; p.find('.kg_ok').removeClass('btn_dis'); err('', w('Connection lost', 'Байланыс үзілді')) })
      }
      p.find('.kg_ok').on('click', save)
      $('body').append(p); setTimeout(function () { p.find(bc0 ? '[name=name]' : '[name=name]').trigger('focus') }, 30)
   }
   window.padd_ask = padd_ask
   $('html').on('click', '.cb_padd', function (e) { e.preventDefault(); padd_ask($(this).attr('data-bc') || '') })

   // Жол бағасы / жеңілдігі: бағаны басқанда нампад (баға — рұқсат «price», жеңілдік — «discount»)
   $('html').on('click', '.cb_pr_ed', function () {
      var row = $(this).closest('.uc_ui'), id = row.attr('data-id'), base = Number(row.attr('data-pr0')) || 0, cur = Number(row.attr('data-pr')) || 0, qn = Number(row.attr('data-qn')) || 1
      var np = function (v, tab) { var p = tab == 'price' ? Math.round(v) : (tab == 'pct' ? base - Math.round(base * Math.min(v, 100) / 100) : base - Math.round(v)); return Math.max(0, p) }
      np_ask({ t: row.attr('data-nm'), s: w('Base price', 'Бастапқы баға') + ': ' + np_fmt(base) + (cur != base ? ' · ' + w('now', 'қазір') + ' ' + np_fmt(cur) : ''),
         tabs: [{ k: 'price', l: w('Price', 'Баға'), u: '₸' }, { k: 'pct', l: w('Discount %', 'Жеңілдік %'), u: '%' }, { k: 'amt', l: w('Discount ₸', 'Жеңілдік ₸'), u: '₸' }],
         tab: 'pct', val: '',
         sum: function (v, tab) { if ((tab == 'pct' && v > 100) || (tab == 'amt' && v > base)) return w('Too big', 'Тым көп'); var p = np(v, tab); return w('New price', 'Жаңа баға') + ': ' + np_fmt(p) + (qn > 1 ? ' × ' + qn + ' = ' + np_fmt(p * qn) : '') },
         ok: function (v, tab) { perm_post('/cashbox/get.php?cashbox_pr', { id: id, mode: tab, val: v }, cart_refresh) } })
   })

   // Жол саны: «х N шт» басқанда нампад, сол жерден жолды өшіруге болады
   $('html').on('click', '.cb_qn_ed', function () {
      var row = $(this).closest('.uc_ui'), id = row.attr('data-id'), pr = Number(row.attr('data-pr')) || 0
      np_ask({ t: row.attr('data-nm'), s: np_fmt(pr) + ' / ' + w('pcs', 'дана'), u: w('pcs', 'шт'), val: row.attr('data-qn'),
         sum: function (v) { return v >= 1 && v == Math.floor(v) ? np_fmt(pr * v) : w('Whole number ≥ 1', '1-ден бастап бүтін сан') },
         del: { l: w('Remove line', 'Жолды өшіру'), fn: function () { $.post('/cashbox/get.php?cashbox_remove', { id: id }, function (d) { if ($.trim(d) == 'yes') cart_refresh(); else cb_err($.trim(d)) }) } },
         ok: function (v) {
            if (v < 1 || v != Math.floor(v)) { mess(w('Whole number ≥ 1', '1-ден бастап бүтін сан')); return }
            $.post('/cashbox/get.php?cashbox_qn', { id: id, qn: v }, function (d) { d = $.trim(d); if (d == 'yes') cart_refresh(); else cb_err(d) })
         } })
   })

   // Себетті тазалау (сұрап барып)
   $('html').on('click', '.cb_clear', function () {
      var b = $(this)
      if (!confirm(w('Clear the cart?', 'Себетті толық тазалау керек пе?'))) return
      b.addClass('cb_busy')
      $.post('/cashbox/get.php?cashbox_clear', { oid: b.attr('data-oid') }, function (d) { d = $.trim(d); if (d == 'yes') cart_refresh(); else { b.removeClass('cb_busy'); cb_err(d) } })
   })








   // Точка таңдау
   $('.sel_branch .form_im_slo_i').click(function(){
      $('.sel_branch .form_im_slo_i').removeClass('form_im_slo_act')
		$(this).toggleClass('form_im_slo_act')
      $('.sel_branch').attr('data-val', $(this).attr('data-type'))
	})





   // $('.cash_bl1_dc_slo_i').click(function(){
	// 	$('.cash_bl1_dc_slo_i').removeClass('form_im_slo_act')
	// 	$(this).addClass('form_im_slo_act')
   //    $('.form_im_slo').attr('data-type-name', $(this).attr('data-type'))
	// 	$(this).addClass('form_im_slo_act')
	// })
   // $('.cash_bl1_dc_slo_ic').click(function(){
   //    total = Number($(this).parent().attr('data-total'))
   //    total_min = Number($(this).parent().attr('data-val'))
   //    total = total - total_min + Number($(this).attr('data-val'))

   //    $(this).parent().attr('data-val', $(this).attr('data-val'))

   //    // $('.cashbox_pay_btype .btype_qr input').val(total + ' ₸')
   //    // $('.cashbox_pay_btype .btype_qr input').attr('data-val', total)

   //    $('.cashbox_total').attr('data-total', total)
   //    $('.cashbox_total').html(total + ' ₸')

   //    console.log(total);
	// })
   // $('.cash_bl1_dc_slo_ici').on('click', function(){
   //    total = Number($(this).parent().attr('data-total'))
   //    total_min = Number($(this).parent().attr('data-val'))
   //    $(this).parent().attr('data-val', 0)

   //    total_plus = Number($(this).children('input').attr('data-val'))
   //    total = total - total_min + total_plus

   //    // $(this).parent().attr('data-val', $(this).attr('data-val'))
   //    $('.cashbox_total').attr('data-total', total)
   //    $('.cashbox_total').html(total + ' ₸')

   //    console.log(total);
	// })
   // $('.cash_bl1_dc_slo_i input').on('input', function(){
   //    total = Number($(this).parent().parent().attr('data-total'))
   //    total = total + Number($(this).attr('data-val'))

   //    if (total > 0) {
   //       $('.cashbox_total').attr('data-total', total)
   //       $('.cashbox_total').html(total + ' ₸')
   //    } else {
   //       $('.cashbox_total').attr('data-total', 0)
   //       $('.cashbox_total').html(0 + ' ₸')
   //    }

   //    console.log(total);
	// })







   
	// $('.form_im_slo_i').click(function(){
	// 	$('.form_im_slo_i').removeClass('form_im_slo_act')
	// 	$(this).addClass('form_im_slo_act')
   //    $('.form_im_slo').attr('data-type-name', $(this).attr('data-type'))
	// 	$(this).addClass('form_im_slo_act')

   //    total = $('.cashbox_pay_btotol_c').attr('data-val')

   //    $('.cashbox_pay_btype .form_im').addClass('dsp_n')
   //    // $('.cashbox_pay_bsem').addClass('dsp_n')
   //    $('.cashbox_pay_btype .form_im input').attr('disabled', '')
   //    $('.cashbox_pay_btype .btype_cash input').removeAttr('disabled')
   //    $('.cashbox_pay_btype .form_im input').val('')
   //    $('.cashbox_pay_btype .form_im input').attr('data-val', '')

   //    $('.cashbox_pay_bsemt').html(total + ' ₸')
   //    $('.cashbox_pay_bsems').html(0 + ' ₸')

   //    if ($(this).attr('data-type') == 'qr') {
   //       $('.cashbox_pay_btype .btype_qr').removeClass('dsp_n')
   //       $('.cashbox_pay_btype .btype_qr input').val(total + ' ₸')
   //       $('.cashbox_pay_btype .btype_qr input').attr('data-val', total)
   //    } else if ($(this).attr('data-type') == 'cash') {
   //       $('.cashbox_pay_btype .btype_transfer').removeClass('dsp_n')
   //       $('.cashbox_pay_btype .btype_transfer input').val(total + ' ₸')
   //       $('.cashbox_pay_btype .btype_transfer input').attr('data-val', total)
   //    // } else if ($(this).attr('data-type') == 'cash') {
   //    //    $('.cashbox_pay_btype .btype_cash').removeClass('dsp_n')
   //    //    $('.cashbox_pay_bsem').removeClass('dsp_n')
   //    } else if ($(this).attr('data-type') == 'card') {
   //       $('.cashbox_pay_btype .btype_card').removeClass('dsp_n')
   //       $('.cashbox_pay_btype .btype_card input').val(total + ' ₸')
   //       $('.cashbox_pay_btype .btype_card input').attr('data-val', total)
   //    } else if ($(this).attr('data-type') == 'mixed') {
   //       $('.cashbox_pay_btype .form_im').removeClass('dsp_n')
   //       $('.cashbox_pay_btype .form_im input').removeAttr('disabled')
   //       $('.cashbox_pay_btype .btype_qr input').val(total + ' ₸')
   //       $('.cashbox_pay_btype .btype_qr input').attr('data-val', total)
   //       // $('.cashbox_pay_bsem').removeClass('dsp_n')
   //    }

	// })

   $('html').on('input', '.btype_qr', function () {
      total = Number($('.cashbox_pay_btotol_c').attr('data-val'))
      sum = total - Number($('.btype_qr').attr('data-val'))         
      $('.btype_cash').html(sum + ' ₸')
      $('.btype_cash').attr('data-val', sum)
   })


   // Предоплата: дайын сомалар, «Толық» — жалпы сома, «+» басқанда астынан өріс шығады
   $('.sel_qr .form_im_slo_i').click(function(){
      $('.sel_qr .form_im_slo_i').removeClass('form_im_slo_act')
      $(this).addClass('form_im_slo_act')
      var tp = $(this).attr('data-type')
      if (tp == 'add') {
         $('.qr_inp').removeClass('dsp_n')
         $('.btype_qr').val('').attr('data-val', 0).trigger('input').focus()
         $('.btype_qr').attr('data-val', 0)
      } else {
         var all = Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0
         var sum = tp == 'full' ? all : Number(tp) || 0
         $('.qr_inp').addClass('dsp_n')
         $('.btype_qr').val(sum).attr('data-val', sum).trigger('input')
         $('.btype_qr').attr('data-val', sum)
      }
   })
   // Предоплата немен төленді: тек предоплата > 0 болса шығады
   $('.sel_qrm .form_im_slo_i').click(function(){
      $('.sel_qrm .form_im_slo_i').removeClass('form_im_slo_act')
      $(this).addClass('form_im_slo_act')
      $('.sel_qrm').attr('data-val', $(this).attr('data-type'))
      $('.qrm_mix').toggleClass('dsp_n', $(this).attr('data-type') != 'mix')
   })
   function qrm_mix_sum() { var n = 0; $('.btype_qrmix').each(function(){ n += Number($(this).attr('data-val')) || 0 }); return n }
   function qrm_show() { var on = Number($('.btype_qr').attr('data-val')) > 0; $('.sel_qrm').toggleClass('dsp_n', !on); $('.qrm_mix').toggleClass('dsp_n', !on || $('.sel_qrm').attr('data-val') != 'mix') }
   $('html').on('input', '.btype_qr', function(){ setTimeout(qrm_show, 0) })
   $(document).on('click', '.sel_qr .form_im_slo_i', function(){ setTimeout(qrm_show, 0) })

   // Төленетін қалған сома: жалпы сомадан предоплата шегеріледі
   function pay_rest() {
      return (Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0) - (Number($('.btype_qr').attr('data-val')) || 0)
   }
   // Аралас блок (предоплата .qrm_mix): «Бөлінді / Қалды» жолағы, «← Қалғаны» батырмалары,
   // астында «Клиент төлейді» қорытындысы. «Жалпы ақшасы» үстемемен бірге көрсетіледі (data-val өзгермейді)
   function mix_red_info() {
      var nb = function(x){ return fmt_tg(x).replace(/ /g, '\u00a0') }
      var names = { cash: w('cash', 'нал'), qr: 'QR', transfer: w('card', 'карта'), bank: w('bank transfer', 'аударым') }
      $('.mix_box').each(function(){
         var box = $(this), pre = box.hasClass('qrm_mix')
         var need = pre ? (Number($('.btype_qr').attr('data-val')) || 0) : pay_rest()
         var got = 0, parts = []
         box.find('.mix_row').each(function(){
            var k = $(this).attr('data-k'), v = Number($(this).find('input').attr('data-val')) || 0
            got += v
            $(this).toggleClass('mix_on', v > 0)
            if (v > 0) parts.push(names[k] + ' ' + nb(v))
         })
         var left = need - got
         box.find('.mixp_s').html(nb(got).replace(/\u00a0тг$/, ''))
         box.find('.mixp_n').html(nb(need).replace(/\u00a0тг$/, ''))
         box.find('.mixp_r').html(left == 0 && need > 0 ? '<i class="far fa-check"></i> ' + w('Full', 'Толық') : (left > 0 ? w('Left:', 'Қалды:') + ' <b>' + nb(left) + '</b>' : w('Over:', 'Артық:') + ' <b>' + nb(-left) + '</b>'))
         box.find('.mixp').toggleClass('mixp_ok', left == 0 && need > 0).toggleClass('mixp_over', left < 0)
         box.find('.mixp_bar i').css('width', (need > 0 ? Math.min(100, Math.round(got * 100 / need)) : 0) + '%')
         // «← Қалғаны N»: бос жолдарда ғана, қалған сома > 0 болса
         box.find('.mix_row').each(function(){
            var v = Number($(this).find('input').attr('data-val')) || 0
            $(this).find('.mix_fill').toggleClass('mix_fill_off', left <= 0 || v > 0).find('b').html(left > 0 ? nb(left).replace(/\u00a0тг$/, '') : '')
         })
         box.find('.mix_total').toggleClass('dsp_n', !(left == 0 && need > 0 && parts.length)).find('b').html(parts.join(' + ') + (parts.length > 1 ? ' = ' + nb(got) : ''))
      })
      var tot = Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0
      $('.cashbox_pay_btotol_c').html(tot + ' ₸')
   }
   // «← Қалғаны»: қалған соманы осы жолға жазады
   $('html').on('click', '.mix_fill', function(){
      var row = $(this).closest('.mix_row'), box = row.closest('.mix_box'), pre = box.hasClass('qrm_mix')
      var need = pre ? (Number($('.btype_qr').attr('data-val')) || 0) : pay_rest(), got = 0
      box.find('.mix_row input').each(function(){ got += Number($(this).attr('data-val')) || 0 })
      var inp = row.find('input'), v = (Number(inp.attr('data-val')) || 0) + need - got
      if (v <= 0) return
      inp.val(v).attr('data-val', v).trigger('input')
      inp.attr('data-val', v)
      setTimeout(mix_red_info, 0)
   })
   $('html').on('input', '.btype_qrmix, .btype_qr', function(){ setTimeout(mix_red_info, 0) })
   setTimeout(mix_red_info, 50)
   $(document).on('click', '.sel_qrm .form_im_slo_i, .sel_qr .form_im_slo_i', function(){ setTimeout(mix_red_info, 0) })
   // Сомаларды форматтау
   function fmt_tg(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸' }
   // Сақтауға жіберілетін төлем мәндері: предоплата (Аударым → pay_transfer, Kaspi QR → pay_qr), қалғаны қолма-қол
   // Қарызға сатуда: «предоплата» блогы (қазір төленгені), қалғаны қарыз
   function pay_vals_pre() {
      var v = { qr: 0, cash: 0, transfer: 0, bank: 0, prepay: 0, prepay_method: '', red: 0, debt: 0 }
      var pre = Number($('.btype_qr').attr('data-val')) || 0
      var m = $('.sel_qrm').attr('data-val') || 'qr'
      if (pre > 0) {
         v.prepay = pre; v.prepay_method = m
         if (m == 'mix') $('.btype_qrmix').each(function(){ v[$(this).attr('data-name')] += Number($(this).attr('data-val')) || 0 })
         else v[m] += pre
      }
      // Қалған сома қолма-қол
      var rest = pay_rest()
      if (rest > 0) { if (debt_on()) v.debt = rest; else v.cash += rest } // қарызға: қалғаны қолма-қол емес, қарыз
      var kinds = ['bank', 'transfer', 'qr', 'cash'].filter(function(k){ return v[k] > 0 })
      v.method = kinds.length > 1 ? 'mixed' : (kinds[0] || 'cash')
      v.received = v.cash
      return v
   }

   // ---------- Төлем түрі (2026-12-09): қолма-қол (алынды / сдача), Kaspi QR, карта/аударым, аралас ----------
   var pm = { m: (window.pm_init || {}).m || 'cash', touched: {}, auto: false }
   function grand() { return Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0 }
   function num(s) { return Number(String(s == null ? '' : s).replace(/\D+/g, '')) || 0 }
   function recv() { return num($('.pm_recv').val()) }
   function mix_parts() { var v = { cash: 0, qr: 0, transfer: 0, bank: 0 }; $('.btype_pmmix').each(function(){ v[$(this).attr('data-name')] += Number($(this).attr('data-val')) || 0 }); return v }
   function mix_sum() { var v = mix_parts(); return v.cash + v.qr + v.transfer + v.bank }
   function mix_put(k, n) { pm.auto = true; $('.btype_pmmix[data-name="' + k + '"]').val(n ? n : '').trigger('input').attr('data-val', n); pm.auto = false }
   // Аралас: қалғаны бірінші қозғалмаған жолға (қолма-қол → QR → карта) өзі жазылады
   function mix_auto() {
      var T = grand(), p = mix_parts(), got = 0, free = []
      $.each($('.btype_pmmix').map(function(){ return $(this).attr('data-name') }).get(), function(i, k){ if (pm.touched[k]) got += p[k]; else free.push(k) })
      $.each(free, function(i, k){ mix_put(k, i == 0 ? Math.max(0, T - got) : 0) })
      setTimeout(mix_red_info, 0)
   }
   function pm_ok() {
      if (debt_on()) return ''
      var T = grand()
      if (pm.m == 'mixed' && mix_sum() != T) return w('Parts must add up to the total', 'Бөліктер жалпы сомаға тең болуы керек')
      if (pm.m == 'cash' && recv() > 0 && recv() < T) return w('Received is less than the total', 'Клиент берген ақша сомадан аз')
      return ''
   }
   function pm_upd() {
      var T = grand(), r = recv(), c = r - T
      $('.pm_chg').toggleClass('pm_chg_bad', r > 0 && c < 0).toggleClass('pm_chg_on', r > 0 && c > 0)
         .find('b').text(r > 0 && c < 0 ? w('Not enough', 'Жетпейді') + ' ' + fmt_tg(-c) : fmt_tg(r > 0 ? c : 0))
      $('.pm_q[data-v="exact"]').attr('title', fmt_tg(T))
      $('.cashbox_pay2').toggleClass('pm_dis', !!pm_ok())
   }
   function pm_set(m) {
      pm.m = m
      $('.sel_pm .pm_i').not('.sel_debt').each(function(){ $(this).toggleClass('form_im_slo_act', $(this).attr('data-type') == m) })
      $('.pm_box').attr('data-m', m)
      $('.pm_cash').toggleClass('dsp_n', m != 'cash')
      $('.pm_mix').toggleClass('dsp_n', m != 'mixed')
      if (m == 'mixed') { pm.touched = {}; mix_auto() }
      if (m == 'cash' && $('.cashbox_pay_block').hasClass('pop_bl_act')) setTimeout(function(){ $('.pm_recv').trigger('focus') }, 30)
      pm_upd()
   }
   $('html').on('click', '.sel_pm .pm_i:not(.sel_debt)', function(){ if (debt_on()) $('.sel_debt').trigger('click'); pm_set($(this).attr('data-type')) }) // қарыз қосулы болса өшеді
   $('html').on('input', '.pm_recv', function(){ var n = num(this.value); this.value = n ? String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') : ''; pm_upd() })
   $('html').on('keydown', '.pm_recv', function(e){ if (e.key == 'Enter') { e.preventDefault(); $('.cashbox_pay2:visible').first().trigger('click') } })
   $('html').on('click', '.pm_q', function(){ var v = $(this).attr('data-v'); $('.pm_recv').val(v == 'exact' ? '' : v).trigger('input') })
   $('html').on('input', '.btype_pmmix', function(){ if (pm.auto) return; pm.touched[$(this).attr('data-name')] = 1; var me = this; setTimeout(function(){ mix_auto(); pm_upd() }, 0) })
   $('html').on('click', '.pm_mix .mix_fill', function(){ pm.touched[$(this).closest('.mix_row').attr('data-k')] = 1; setTimeout(pm_upd, 10) })
   // Сома өзгерсе (себет, акция, кэшбэк): аралас бөліктер мен сдача қайта есептеледі
   $(document).on('cart:total promo:after click', function(){ setTimeout(function(){ if (pm.m == 'mixed' && !debt_on()) mix_auto(); pm_upd() }, 20) })
   setTimeout(function(){
      var pi = window.pm_init || {}
      pm_set(pm.m)
      if (pi.p) { pm.touched = { cash: 1, qr: 1, transfer: 1, bank: 1 }; $.each(pi.p, function(k, n){ mix_put(k, n) }); setTimeout(mix_red_info, 0); pm_upd() } // өзгертуде бұрынғы бөліктер
   }, 80)
   function pay_vals() {
      if (debt_on()) return pay_vals_pre()
      var T = grand(), v = { qr: 0, cash: 0, transfer: 0, bank: 0, prepay: 0, prepay_method: '', red: 0, debt: 0, received: 0 }
      if (pm.m == 'mixed') { var p = mix_parts(); v.cash = p.cash; v.qr = p.qr; v.transfer = p.transfer; v.bank = p.bank }
      else v[pm.m] = T
      v.received = pm.m == 'cash' ? (recv() || v.cash) : v.cash
      var kinds = ['bank', 'transfer', 'qr', 'cash'].filter(function(k){ return v[k] > 0 })
      v.method = kinds.length > 1 ? 'mixed' : (kinds[0] || 'cash')
      return v
   }
   // Қарызға сату: батырма қосылса клиент аты өрісі шығады, қалған сома қолма-қол емес қарызға жазылады
   function debt_on() { return $('.sel_debt').hasClass('form_im_slo_act') }
   $('html').on('click', '.sel_debt', function(){
      var on = !$(this).hasClass('form_im_slo_act')
      $(this).toggleClass('form_im_slo_act', on)
      $('.sel_pm .pm_i').not('.sel_debt').toggleClass('pm_off', on) // қарызда төлем түрі белгісі сөнеді
      $('.debt_box').toggleClass('dsp_n', !on)
      // қарыз: төлем түрі орнына «қазір төленгені» (предоплата) блогы; қарызсыз — предоплата нөлге
      $('.pm_box').toggleClass('dsp_n', on)
      $('.cashbox_pay_btype, .cashbox_pay_bsem').toggleClass('dsp_n', !on)
      if (!on && Number($('.btype_qr').attr('data-val')) > 0) $('.sel_qr .form_im_slo_i[data-type="0"]').first().click()
      setTimeout(pm_upd, 0)
      $('.cashbox_pay_bsem .form_span').text(on ? w('Goes to debt:', 'Қарызға қалады:') : w('Remaining:', 'Қалған сома:'))
      if (on && Number($('.btype_qr').attr('data-val')) === 0) $('.sel_qr .form_im_slo_i[data-type="0"]').first().click()
   })
   // «Толық» батырмасында жалпы сома тұрады, сома өзгерсе жаңарады
   function qr_full_label() {
      var t = Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0
      $('.sel_qr_full').html(String(Math.round(t)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸')
   }
   $(document).on('click input', '.cashbox_pay_block, .cashbox_pay', function(){ setTimeout(qr_full_label, 0) })






   // $('html').on('input', '.cashbox_pay_btype input', function () {
   //    total = 0;
   //    $('.cashbox_pay_btype input').each(function () {
   //       total = total + Number($(this).attr('data-val'))         
   //    })
   //    $('.cashbox_pay_bsemt').html(total + ' ₸')
   //    sum = Number($('.cashbox_pay_btotol_c').attr('data-val'))
   //    change = total - sum
   //    if (change > 0) $('.cashbox_pay_bsems').html(change + ' ₸')
   // })


	// cashbox_pay
	$('html').on('click', '.cashbox_pay', function(){
		$('.cashbox_pay_block').addClass('pop_bl_act');
		$('#html').addClass('ovr_h');
	})
	$('.cashbox_pay_back').click(function(){
		$('.cashbox_pay_block').removeClass('pop_bl_act');
      $('.pop_usr_info').removeClass('pop_usr_info_act')
		$('#html').removeClass('ovr_h');
	})


   
   // cashbox_pay
   // Сақтау: жауап келгенше батырма бұғатталады (екі рет басылмайды), қате болса қайта ашылады
   var pay_busy = false, rd_pin = ''
   window.pay_rd_pin = function () { return rd_pin }
	$('.cashbox_pay2').on('click', function () {
      if (pay_busy) { mess(w('Please wait', 'Күтіңіз, тапсырма орындалуда')); return }
      if (debt_on() && Number($('.btype_qr').attr('data-val')) > 0 && $('.sel_qrm').attr('data-val') == 'mix' && qrm_mix_sum() != Number($('.btype_qr').attr('data-val'))) { mess(w('Prepay mix mismatch', 'Предоплата аралас сомасы предоплатаға тең болуы керек')); return }
      var bad = pm_ok(); if (bad) { mess(bad); return }
      var pv = pay_vals(), dbt = debt_on()
      if (dbt) { // Қарыз: нөмір (10 сан) және қарыз сомасы міндетті
         if (String($('.btype_phone').attr('data-val') || '').replace(/\D+/g, '').length < 10) { mess(w('Phone is required for debt', 'Қарызға сату үшін клиент нөмірін жазыңыз')); return }
         if (pv.debt < 1) { mess(w('Nothing left for debt: sell without debt', 'Қарызға қалатын сома жоқ — қарызсыз сатыңыз')); return }
      }
      {
         btn = $(this)
         var free = function () { pay_busy = false; $('.cashbox_pay2').removeClass('cb_busy') }
         pay_busy = true; $('.cashbox_pay2').addClass('cb_busy')
         $.ajax({
            url: "/cashbox/get.php?cashbox_pay",
            type: "POST",
            dataType: "html",
            data: ({ 
               id: btn.data('id'),
               phone: $('.btype_phone').attr('data-val'),
               add: $('.btype_add').attr('data-val') || '0',
               total: Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0,
               qr: pv.qr,
               transfer: pv.transfer,
               bank: pv.bank || 0,
               payment_method: pv.method,
               prepay: pv.prepay || 0,
               red: 0,
               prepay_method: pv.prepay_method || '',
               cash: pv.cash,
               received: pv.received || 0,
               order_branch: $('.sel_branch').attr('data-val'),
               type: btn.attr('data-type'),
               debt: dbt ? 1 : 0,
               dname: dbt ? $('.btype_dname').val() : '',
               csrf: $('.cashbox_pay_block').attr('data-csrf'),
            }),
            success: function(data){
               data = $.trim(data)
               if (data == 'yes') {
                  draft_clear()
                  rd_pin = ''
                  if (btn.attr('data-print') == '1') {
                     window.open("/orders/order_print.php?orderID=" + btn.attr('data-id'), "mywin", "width=570,height=570,left=250,top=50");
                  }
                  if (btn.attr('data-type') == 'ubd') location.href = '/orders/';
                  else location.reload();
                  return
               }
               free()
               if (data == 'perm' || data == 'pin_bad' || data == 'pin_lock') { pin_ask(data, function (pin) { rd_pin = pin; btn.trigger('click') }); return } // чек жеңілдігіне рұқсат
               if (data == 'locked') mess(w('Closed order cannot be edited', 'Жабық тапсырысты өзгертуге болмайды'))
               else if (data == 'paid') { /* бет жаңартылады (ajaxSuccess) */ }
               else if (data == 'noshift') { $('.cashbox_pay_block').removeClass('pop_bl_act'); $('#html').removeClass('ovr_h'); $('#sh_ov').removeClass('dsp_n'); mess(w('Open shift to sell', 'Сату үшін алдымен сменаны ашыңыз')) }
               else if (data == 'need_name') { mess(w('Enter the new client name', 'Жаңа клиенттің атын жазыңыз')); $('.btype_dname').focus() }
               else if (data == 'no_client') { mess(w('Phone is required for debt', 'Қарызға сату үшін клиент нөмірін жазыңыз')) }
               else if (data == 'sum' && !debt_on()) mess(w('Payment parts do not match the total, check the amounts', 'Төлем бөліктері жалпы сомаға тең емес, сомаларды тексеріңіз'))
               else if (data == 'recv') mess(w('Received is less than the cash part', 'Клиент берген ақша қолма-қол бөлігінен аз'))
               else if (data == 'rd_val') mess(w('Enter a valid discount', 'Жеңілдікті дұрыс жазыңыз (% 100-ден аспайды)'))
               else if (data == 'branch_mix') { /* ajaxSuccess хабарлайды */ }
               else if (data == 'debt_bad' || data == 'sum' || data == 'csrf') { mess(w('Debt amount is invalid, reload the page', 'Қарыз сомасы дұрыс емес, бетті жаңартыңыз')) }
               else if (data == 0) mess(w('Fill all fields', 'Барлық өрісті толтырыңыз'))
               else mess(w('Not saved, try again', 'Сақталмады, қайта көріңіз'))
               console.log(data);
            },
            beforeSend: function(){ },
            // Жауап келмесе (интернет баяу): сервер сақтап үлгеруі мүмкін, сондықтан ескі бетте қалмаймыз —
            // жаңартқанда сақталса жаңа себет, сақталмаса сол себет өз тағамдарымен ашылады
            error: function(data){ mess(w('Connection lost, reloading', 'Байланыс үзілді, бет жаңартылады')); setTimeout(function(){ if (btn.attr('data-type') == 'ubd') location.href = '/orders/'; else location.reload() }, 1500) }
         })
      }
	})




   // function orderPrint(id,param) {
   //    tooltip("order_print_baloon_" + id);
   //    if(gs_print_frame) {
   //       $("#print_frame").attr("src","/orders/"+param+"&orderID="+id+"&noprint");
   //       $("#print_frame").load(function(){
   //          window.frames["print_frame"].focus();
   //          window.frames["print_frame"].print();
   //       });
   //    } else {
   //       window.open("/orders/"+param+"&orderID="+id,"mywin","width=570,height=570,left=250,top=50");
   //    }
   // }
   
	$('.pay_print').on('click', function () {
      window.open("/orders/order_print.php?orderID=" + $(this).attr('data-id'), "mywin","width=570,height=570,left=250,top=50");
      // orderPrint($(this).attr('data-id'), 'order_print.php?')
      // location.reload();
	})






   // Тұтынушы жайлы: кэшбэк, бүгінгі заказ, соңғы 3 заказ, сыйлық. Ештеңе болмаса блок ашылмайды
   function usr_info_load(manual) {
      var ph = $('.btype_phone').attr('data-val')
      if (String(ph || '').replace(/\D+/g, '').length < 10) { if (manual) mess(w('Enter phone number', 'Нөмірді енгізіңіз')); return }
      $.ajax({
         url: "/cashbox/search_now.php?search_now",
         type: "POST",
         dataType: "html",
         data: ({ inp: ph, oid: $('.cashbox_pay2').first().data('id') }),
         success: function(dt){
            if (ph != $('.btype_phone').attr('data-val')) return
            dt = $.trim(dt)
            $('.pop_usr_info_c').html(dt)
            $('.pop_usr_info').toggleClass('pop_usr_info_act', dt != '')
            $('.ui_open').toggleClass('ui_open_has', dt != '')
            if (manual && dt == '') mess(w('No info for this number', 'Бұл нөмір бойынша ақпарат жоқ'))
         }
      })
   }
   $('html').on('input', '.btype_phone', function () {
      if ($('.btype_phone').attr('data-sel') == 0) {
         $('.pop_usr_info').removeClass('pop_usr_info_act')
         $('.ui_open').removeClass('ui_open_has')
      } else usr_info_load(false)
   })
   // Нөмір жанындағы белгі: ақпаратты ашады/жабады («Өзгерту» кезінде нөмір бұрыннан толып тұрады)
   $('html').on('click', '.ui_open', function () {
      if ($('.pop_usr_info').hasClass('pop_usr_info_act')) $('.pop_usr_info').removeClass('pop_usr_info_act')
      else usr_info_load(true)
   })
   $('html').on('click', '.ui_close', function () { $('.pop_usr_info').removeClass('pop_usr_info_act') })
   



   // add product
	$('.product_add_pop').click(function(){
		$('.product_add_block').addClass('pop_bl_act');
		$('#html').addClass('ovr_h');
	})
	$('.product_add_back').click(function(){
		$('.product_add_block').removeClass('pop_bl_act');
		$('#html').removeClass('ovr_h');
	})
	$('html').on('click', '.price1_clc', function() { $('.price1_bl').toggleClass('price1_bl_act') });
   // $('.pr_img_add').click(function(){ $(this).siblings('.pr_img').click() })

	$('.product_add').on('click', function() {
		if ($('.pr_article').attr('data-sel') != 1) {
			// if ($('.pr_name').attr('data-sel') != 1) mess('Введите свой данный')
			if ($('.pr_article').attr('data-sel') != 1) mess('Введите свой данный')
		} else {
			$.ajax({
				url: "/cashbox/get.php?product_add",
				type: "POST",
				dataType: "html",
				data: ({
               article: $('.pr_article').attr('data-val'),
               barcode: $('.pr_barcode').attr('data-val'),
					quantity: $('.pr_quantity').attr('data-val'),
               price: $('.pr_price').attr('data-val'), 
					oid: $('.product_add').data('oid'),
               name: $('.pr_name').attr('data-val'),
				}),
				success: function(data){
					if (data == 'yes') {
						mess('Успешно')
						setTimeout(function() { location.reload(); }, 500);
					} else mess(typeof w == 'function' ? w('Something went wrong', 'Қате шықты') : 'Қате шықты'); console.log(data);
				},
				beforeSend: function(){ mess('Отправка..') },
				error: function(data){ }
			})
		}
	})




               
					// warehouses: $('.pr_warehouses').attr('data-val'),
               // catalog: $('.pr_catalog').attr('data-val'),
					// purchase_price: $('.pr_purchase_price').attr('data-val'),
               // discount_price: $('.pr_discount_price').attr('data-val'),
					// img: $('.pr_img').attr('data-val'),
               // brand: $('.pr_brand').attr('data-val'),
					// color: $('.pr_color').attr('data-val'),
               // size: $('.pr_size').attr('data-val'),




   // ---------- Төлем терезесінің деректері өшпеуі үшін: әр өзгерісте браузерге сақталады ----------
   var draft_key = 'cashbox_draft_' + ($('.cashbox_pay2').first().attr('data-id') || '0')
   var draft_busy = false
   var draft_inputs = ['.btype_phone', '.btype_add', '.btype_qr']
   function draft_clear() { try { localStorage.removeItem(draft_key) } catch (e) {} }
   function draft_save() {
      if (draft_busy || !$('.cashbox_pay_block').length) return
      var d = {
         branch: $('.sel_branch').attr('data-val'), qr: $('.sel_qr .form_im_slo_act').attr('data-type'),
         qrm: $('.sel_qrm').attr('data-val'),
         f: {},
         promo: $('.sel_promo').attr('data-val')
      }
      $.each(draft_inputs, function(i, sel){ d.f[sel] = [$(sel).val(), $(sel).attr('data-val')] })
      d.qrmix = {}; $('.btype_qrmix').each(function(){ d.qrmix[$(this).attr('data-name')] = [$(this).val(), $(this).attr('data-val')] })
      try { localStorage.setItem(draft_key, JSON.stringify(d)) } catch (e) {}
   }
   function draft_click(box, val) { if (val !== undefined && val !== null && val !== '') $(box + ' .form_im_slo_i[data-type="' + val + '"]').first().click() }
   function draft_set(sel, v) { if (v && v[0] !== undefined && v[0] !== '') $(sel).val(v[0]).attr('data-val', v[1]) }
   function draft_restore() {
      var d = null
      try { d = JSON.parse(localStorage.getItem(draft_key) || 'null') } catch (e) {}
      if (!d) return
      draft_busy = true
      draft_click('.sel_branch', d.branch)
      $.each(['.btype_phone', '.btype_add'], function(i, sel){ draft_set(sel, d.f[sel]) })
      draft_click('.sel_promo', d.promo) // акция
      // Предоплата
      draft_click('.sel_qr', d.qr)
      if (d.qr == 'add') { draft_set('.btype_qr', d.f['.btype_qr']); $('.btype_qr').trigger('input'); $('.btype_qr').attr('data-val', (d.f['.btype_qr'] || [])[1]); $('.btype_qr').trigger('input') }
      draft_click('.sel_qrm', d.qrm)
      $.each(d.qrmix || {}, function(k, v){ draft_set('.btype_qrmix[data-name="' + k + '"]', v) })
      qrm_show()
      draft_busy = false
      if (typeof qr_full_label == 'function') qr_full_label()
   }
   $(document).on('input change', '.cashbox_pay_block input', function(){ setTimeout(draft_save, 0) })
   $(document).on('click', '.cashbox_pay_block .form_im_slo_i', function(){ setTimeout(draft_save, 0) })
   setTimeout(draft_restore, 60)


   // ---------- Себетті бетті жаңартпай фонда жаңарту ----------
   // Әр жаңарту нөмірленеді: тек ЕҢ СОҢҒЫ сұраныстың жауабы қолданылады. Бұрын соңғы КЕЛГЕН жауап қолданылатын —
   // баяу интернетте ескі жауап кейін келсе себетте ескі сан көрініп, кассир қайта басып саны көбейіп кететін.
   var cart_busy = 0, cart_seq = 0, cart_wait = []
   // Себет жаңарып болғанша +/−/қосу батырмаларын босатпаймыз: экрандағы сан әрқашан базадағымен бірдей болсын
   function cart_after(fn) { if (cart_busy > 0) cart_wait.push(fn); else fn() }
   function cart_done() { var w = cart_wait; cart_wait = []; $.each(w, function(i, f){ f() }) }
   function cart_refresh() {
      cart_busy++
      var my = ++cart_seq
      // ?part=cart: сервер тек себетті қайтарады (каталог, мәзір, төлем терезесі жоқ) — жауап кіші, жылдам
      var cu = location.pathname + location.search + (location.search ? '&' : '?') + 'part=cart'
      $.ajax({ url: cu, cache: false, dataType: 'html', complete: function(){ if (--cart_busy <= 0) { cart_busy = 0; cart_done() } }, success: function(html){
         if (my != cart_seq) return // кейін тағы сұраныс жіберілген — тек соңғысын қолданамыз
         var $h = $('<div>').append($.parseHTML(html))
         // Беттегі себет ауысып кетсе (бұл тапсырыс басқа жерде сақталды), батырмалардағы ескі id қалмасын — бетті толық жаңартамыз
         var nid = $h.find('.cashbox_pay2').first().attr('data-id'), cid = $('.cashbox_pay2').first().attr('data-id')
         if (nid && cid && nid != cid) { location.reload(); return }
         var sc = $('.cash_bl1_rc').scrollTop()
         $('.cash_bl1').html($h.find('.cash_bl1').html())
         $('.cash_bl1_rc').scrollTop(sc); sc_hl()
         if ($.fn.mask) { $('.cash_bl1 .fr_price').mask('# ##0 ₸', {reverse: true}); $('.cash_bl1 .fr_number3').mask('# ##0 шт', {reverse: true}) }
         // Төлем терезесіндегі сомалар (предоплата сақталады)
         var T = Number($h.find('.cashbox_pay_btotol_c').attr('data-on-val')) || 0
         var pre = Number($('.btype_qr').attr('data-val')) || 0
         $('.cashbox_pay_btotol_c').attr('data-on-val', T)
         var pa = window.promo_amt ? promo_amt(T) : 0 // акция жеңілдігі жаңа тағам сомасынан
         $('.cashbox_pay_btotol_c').attr('data-val', T - pa).html((T - pa) + ' ₸')
         $('.btype_cash').attr('data-val', T - pa - pre).html((T - pa - pre) + ' ₸')
         if (window.promo_set) promo_set(pa)
         if (typeof qr_full_label == 'function') qr_full_label()
         $(document).trigger('cart:total') // төлем терезесі: сдача, аралас бөліктер қайта есептеледі
      }, error: function(){ cart_busy = 0; location.reload() } })
   }


   // Қосымша өрістер (Қосымша ақпарат): батырма басылғанда ғана ашылады
   function opt_sync() {
      $('.opt_btn').each(function(){
         var box = $($(this).attr('data-target')), inp = box.find('input')
         var on = !box.hasClass('opt_off')
         // Қосымша ақпарат ашық болса, батырмасы блоктың ішіндегі тақырыпқа ауысады (сыртта жасырылады)
         $(this).toggleClass('opt_btn_act', on).toggleClass('dsp_n', box.hasClass('dsp_n') || (on && box.is('.tf_add')))
      })
   }
   $('html').on('click', '.opt_btn', function(){
      var box = $($(this).attr('data-target'))
      box.toggleClass('opt_off')
      if (!box.hasClass('opt_off')) box.find('input').first().focus()
      opt_sync()
   })
   $('html').on('click', '.add_close', function(){ $('.opt_btn[data-target=".tf_add"]').click() })
   setTimeout(function(){
      // мәні бар болса (сақталған жазбадан) — ашық тұрады
      $('.tf_add').each(function(){ var v = $(this).find('input').val(); if (v && v !== '0') $(this).removeClass('opt_off') })
      opt_sync()
   }, 120)

}); // end jquery

// Іздеу өрісі бос тұрғанда тауар атаулары анимациямен «жазылып-өшіріліп» тұрады
(function(){
   var inp = $('.hup_search_inp'); if (!inp.length) return
   var hints = []; try { hints = JSON.parse(inp.attr('data-hints') || '[]') } catch (e) {}
   if (!hints.length) return
   var base = inp.attr('placeholder'), pre = (inp.attr('data-hint-pre') || '') + ' '
   var i = 0, pos = 0, del = false, timer = null
   function idle() { return !inp.is(':focus') && !inp.val() }
   function tick() {
      if (!idle()) { inp.attr('placeholder', base); timer = setTimeout(tick, 600); return }
      var word = hints[i % hints.length], wait = 70
      if (!del) { pos++; if (pos >= word.length) { del = true; wait = 1600 } }
      else { pos -= 2; wait = 35; if (pos <= 0) { pos = 0; del = false; i++; wait = 400 } }
      inp.attr('placeholder', pre + word.slice(0, pos) + (del ? '' : '|'))
      timer = setTimeout(tick, wait)
   }
   inp.on('focus', function(){ inp.attr('placeholder', base) })
   timer = setTimeout(tick, 1200)
})();


// Тағам сипаттамасы: ұзақ басқанда (телефон/планшет) не тышқанды ұстағанда (компьютер) қара tooltip.
// Мәтін textContent арқылы шығады, сондықтан атаудағы HTML тегтері көрінбейді.
(function(){
   var tip = null, card = null, timer = null, sx = 0, sy = 0, skip = false
   function show(c) {
      var d = c.getAttribute('data-desc'); if (!d) return
      if (!tip) { tip = document.createElement('div'); tip.className = 'pdesc_tip'; document.body.appendChild(tip) }
      tip.textContent = d
      tip.className = 'pdesc_tip pdesc_on'
      // карточканың төменгі оң жағынан шығады; экранға сыймаса, солға не жоғары ауысады
      var r = c.getBoundingClientRect(), w = tip.offsetWidth, th = tip.offsetHeight
      var vw = document.documentElement.clientWidth, vh = document.documentElement.clientHeight
      // бастау нүктесі: карточканың енінің 75%, биіктігінің 75%
      var ax = r.left + r.width * .75, x = ax - 20, y = r.top + r.height * .75 + 6
      if (x + w > vw - 10) x = ax + 20 - w
      x = Math.max(10, Math.min(x, vw - w - 10))
      if (y + th > vh - 10 && r.top + r.height * .25 - th - 6 >= 10) y = r.top + r.height * .25 - th - 6
      else tip.className += ' pdesc_dn'
      tip.style.left = x + 'px'; tip.style.top = y + 'px'
      tip.style.setProperty('--ax', Math.max(12, Math.min(ax - x, w - 12)) + 'px')
      card = c
   }
   function hide() { clearTimeout(timer); timer = null; card = null; if (tip) tip.classList.remove('pdesc_on') }
   function cardOf(e) { var c = e.target.closest && e.target.closest('.hup_rcbi[data-desc]'); return c }

   document.addEventListener('pointerdown', function (e) {
      hide()
      if (e.pointerType == 'mouse') return
      var c = cardOf(e); if (!c) return
      sx = e.clientX; sy = e.clientY
      timer = setTimeout(function(){ show(c); skip = true }, 450)
   }, true)
   document.addEventListener('pointermove', function (e) {
      if (e.pointerType != 'mouse' && timer && !card && (Math.abs(e.clientX - sx) > 10 || Math.abs(e.clientY - sy) > 10)) hide()
   }, true)
   document.addEventListener('pointerup', function (e) {
      if (e.pointerType == 'mouse') return
      clearTimeout(timer); timer = null
      if (card) setTimeout(hide, 1500)
   }, true)
   document.addEventListener('pointercancel', function (e) { if (e.pointerType != 'mouse' && !card) hide() }, true)
   // ұзақ басқаннан кейінгі click тағамды себетке қоспасын
   document.addEventListener('click', function (e) {
      if (skip && cardOf(e)) { e.preventDefault(); e.stopImmediatePropagation() }
      skip = false
   }, true)
   document.addEventListener('contextmenu', function (e) { if (cardOf(e)) e.preventDefault() }, true)

   // компьютер: тышқанды 0.5 сек ұстаса көрінеді
   document.addEventListener('pointerover', function (e) {
      if (e.pointerType != 'mouse') return
      var c = cardOf(e); if (!c || c === card) return
      hide(); timer = setTimeout(function(){ show(c) }, 500)
   })
   document.addEventListener('pointerout', function (e) {
      if (e.pointerType != 'mouse') return
      var c = cardOf(e); if (c && !c.contains(e.relatedTarget)) hide()
   })
   window.addEventListener('scroll', hide, true)
})();

// Компьютер: себеттегі тауардың санын карточкада көрсету (телефондағыдай). Телефонда posm.js өзі істейді.
jQuery(function ($) {
   if ($('body').hasClass('posm') || !$('.hup_rcb').length || !$('.cash_bl1').length) return
   function sync() {
      var qn = {}
      $('.cash_bl1 .uc_ui').each(function () {
         var id = $(this).attr('data-item-id'); qn[id] = (qn[id] || 0) + (Number($(this).attr('data-qn')) || 0)
      })
      $('.hup_rcb .cashbox_add').each(function () {
         var q = qn[$(this).attr('data-id')] || 0
         $(this).toggleClass('cb_in', q > 0)
         if (q > 0) $(this).attr('data-cbq', q); else $(this).removeAttr('data-cbq')
      })
   }
   sync()
   var mo = new MutationObserver(function () { clearTimeout(mo.t); mo.t = setTimeout(sync, 30) })
   mo.observe($('.cash_bl1')[0], { childList: true, subtree: true, attributes: true, attributeFilter: ['data-total', 'data-qn'] })
   mo.observe($('.hup_rcb')[0], { childList: true })
})
