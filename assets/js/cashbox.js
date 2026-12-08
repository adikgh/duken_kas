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
      if (data === 'branch_mix') mess(w('Order has items of several branches', 'Тапсырыста екі точканың тағамы бар: бір тапсырыс — бір точка'))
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


	// стоп-листтегі тағам: қосылмайды
	$('html').on('click', '.cashbox_stop', function () {
		mess($(this).attr('data-stop') == 2 ? w('Set item on stop', 'Сеттің ішіндегі тағам стопта') : (
			$(this).attr('data-stop') == 3 ? w('Out of raw stop', 'Шикізаты бітті, тағам стопта') : w('Dish on stop', 'Бұл тағам стопта, сатылмайды')))
	})

	// cashbox_add
	// Бір тағам үшін бір сұраныс: жауап келгенше сол карточка қайта басылмайды (интернет баяу болса екі-үш рет қосылып кетпесін).
	// Басқа тағамды бірден басуға болады.
	var add_busy = {}

	// Опт: кг тағамның салмағын сұрау (1 кг бағасы × салмақ = сома). ok(kg) — сан, бас тартса шақырылмайды.
	function kg_ask(nm, per_kg, cur, ok) {
		$('.kg_pop').remove()
		var fmt = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' тг' }
		var p = $('<div class="kg_pop" role="dialog" aria-modal="true"><div class="kg_box"><div class="kg_t"></div><div class="kg_s"></div>'
			+ '<label class="kg_l"><input type="text" inputmode="decimal" class="kg_in" autocomplete="off"><span>' + w('kg', 'кг') + '</span></label>'
			+ '<div class="kg_sum"></div><div class="kg_btns"><button type="button" class="btn btn_cl kg_no">' + w('Cancel', 'Болдырмау') + '</button>'
			+ '<button type="button" class="btn kg_ok">' + w('Add', 'Қосу') + '</button></div></div></div>')
		p.find('.kg_t').text(nm || ''); p.find('.kg_s').text(fmt(per_kg) + ' / ' + w('kg', 'кг'))
		var inp = p.find('.kg_in').val(cur ? String(cur).replace('.', ',') : '')
		var val = function () { var v = parseFloat(String(inp.val()).replace(',', '.')); return isFinite(v) && v > 0 ? Math.round(v * 1000) / 1000 : 0 }
		var upd = function () { var v = val(); p.find('.kg_sum').text(v ? fmt(v * per_kg) : ''); p.find('.kg_ok').toggleClass('btn_dis', !v) }
		var done = function () { var v = val(); if (!v) return; p.remove(); ok(v) }
		inp.on('input', function () { this.value = this.value.replace(/[^\d.,]/g, ''); upd() }).on('keydown', function (e) { if (e.key == 'Enter') done(); if (e.key == 'Escape') p.remove() })
		p.on('click', function (e) { if (e.target === this) p.remove() })
		p.find('.kg_no').on('click', function () { p.remove() }); p.find('.kg_ok').on('click', done)
		$('body').append(p); upd(); setTimeout(function () { inp.trigger('focus') }, 30)
	}
	window.kg_ask = kg_ask
	$('html').on('click', '.cashbox_kg', function () {
		var b = $(this)
		kg_ask(b.data('nm'), +b.data('kg'), b.data('w'), function (kg) {
			$.post('/cashbox/get.php?cashbox_kg', { id: b.data('id'), kg: kg }, function (d) { if (d == 'yes') cart_refresh(); else mess(w('Error, try again', 'Қате, қайта көріңіз')) })
		})
	})

	$('html').on('click', '.cashbox_add', function (e, kg) {
      btn = $(this)
      if (btn.data('kg') && !kg) { var kb = btn; kg_ask(btn.data('nm'), +btn.data('kg'), '', function (v) { kb.trigger('click', [v]) }); return }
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
            else if (data == 'stop') mess(w('Dish on stop', 'Бұл тағам стопта, сатылмайды'));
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
         var items = $('.hup_rcb .cashbox_add')
         if (items.length == 1) items.first().trigger('click')
      }
   })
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
	$('html').on('click', '.cashbox_plus', function () {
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
	$('html').on('click', '.cashbox_minus', function () {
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




   // cashbox_pr
	$('html').on('input', '.cashbox_pr', function () {
		btn = $(this)
      sum = btn.attr('data-val') * btn.parents('.uc_ui').attr('data-qn')
      btn.parent().siblings('.cashbox_sum').html(sum + ' тг')

      $.ajax({
         url: "/cashbox/get.php?cashbox_pr",
         type: "POST",
         dataType: "html",
         data: ({
            id: btn.parents('.uc_ui').data('id'),
            pr: btn.attr('data-val'),
         }),
         success: function(data){
            
            total = $('.cashbox_total').attr('data-total') - btn.parents('.uc_ui').attr('data-sum') + sum
            $('.cashbox_total').html(total + ' тг')

            btn.parents('.uc_ui').attr('data-pr', btn.attr('data-val'))
            btn.parents('.uc_ui').attr('data-sum', sum)
            $('.cashbox_total').attr('data-total', total)
            $('.cash_bl1_rb').removeClass('dsp_n')

            console.log(data);
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
	})






   $('.sel_type .form_im_slo_i').click(function(){
      $('.sel_type .form_im_slo_i').removeClass('form_im_slo_act')
		$(this).toggleClass('form_im_slo_act')
      $('.sel_type').attr('data-val', $(this).attr('data-type'))
      $('.tp_seg').css('--i', $('.tp_seg .form_im_slo').index($(this).parent())) // таңдалған фон жылжиды
	})

   // Үстел (Залда, iiko сияқты): точкасына сай үстелдер; бос емесін басса — сол тапсырыс ашылады
   function tb_filter() {
      var br = String($('.sel_branch').attr('data-val') || '0')
      $('.tf_table .tb_btn[data-branch]').each(function(){
         var b = String($(this).attr('data-branch'))
         $(this).toggleClass('tb_off', b != '0' && br != '0' && b != br)
      })
      if ($('.tf_table .tb_act').hasClass('tb_off')) $('.tf_table .tb_none').click()
   }
   $('.tf_table').on('click', '.tb_btn', function(){
      var b = $(this)
      if (b.hasClass('tb_busy') && !b.hasClass('tb_act')) {
         var m = String($('.tb_msg').data('busy') || '').replace('{t}', b.data('name')).replace('{n}', b.data('n')).replace('{s}', b.data('s'))
         if (confirm(m)) { location.href = '/cashbox/?id=' + b.data('oid') + '&type=ubd'; return }
      }
      $('.tf_table .tb_btn').removeClass('tb_act'); b.addClass('tb_act')
      $('.tf_table').attr('data-val', b.data('id') || 0)
   })
   $('.sel_branch .form_im_slo_i').on('click', function(){ setTimeout(tb_filter, 0) })
   // Зал схемасынан (/hall/, 2026-12-08): ?table=ID — «Залда», сол үстел, «Төленбеген» (iiko сияқты төлем соңында); сақтаған соң залға оралады
   var hall_q = location.search.match(/[?&]table=(\d+)/)
   if (hall_q || /[?&]hall=1/.test(location.search)) sessionStorage.setItem('from_hall', '1')
   if (hall_q) setTimeout(function(){
      $('.sel_type .form_im_slo_i[data-type="4"]').click()
      setTimeout(function(){
         $('.tf_table .tb_btn[data-id="' + hall_q[1] + '"]').not('.tb_busy').click()
         var up = $('.sel_pay .form_im_slo_i[data-type="unpaid"]'); if (up.length && !up.parent().hasClass('dsp_n')) up.click()
      }, 50)
   }, 60)

   // Заказ түріне қарай өрістер: 1 Жеткізу — бәрі, 2 Собой — адрес/жеткізу жоқ, 4 Кафе — нөмір/адрес/жеткізу жоқ, 3 Сервис — жеткізу жоқ
   function sel_type_fields() {
      var t = Number($('.sel_type').attr('data-val')) || 1
      $('.tf_phone').toggleClass('dsp_n', t == 4 || t == 3)
      $('.tf_address').toggleClass('dsp_n', t == 2 || t == 4 || t == 3)
      $('.tf_dlv').toggleClass('dsp_n', t != 1)
      $('.sel_srv').toggleClass('dsp_n', t != 3)
      $('.tf_table').toggleClass('dsp_n', t != 4)
      tb_filter()
      $('.tf_preorder').toggleClass('dsp_n', t == 4 || t == 3)
      $('.tf_add').toggleClass('dsp_n', t == 4) // Кафеде «Қосымша ақпарат» керек емес
      if (t == 3 && $('.form_im_slo_red').hasClass('form_im_slo_act')) $('.form_im_slo_red').click()
      // Кафеде RED батырмасы «Төлем түрі» қатарының ішінде тұрады
      var red_slo = $('.form_im_slo_red').parent()
      // Жеткізуде «Төлем түрі» жоқ (қалғанын курьер алады), сондықтан RED өз орнында
      if (t == 1 || t == 2) { $('.tf_red').append(red_slo).addClass('dsp_n') } // Жеткізуде RED предоплата түрлерінің ішінде
      else { $('.sel_pay_mix').parent().before(red_slo); $('.tf_red').addClass('dsp_n') }
      // Сервис: төлем сервис арқылы, предоплата мен қолма-қол керек емес
      if (t == 3 && Number($('.btype_qr').attr('data-val')) > 0) { $('.btype_qr').val('0 тг').attr('data-val', 0).trigger('input'); qr_chip_reset() }
      $('.cashbox_pay_btype, .cashbox_pay_bsem').toggleClass('dsp_n', t == 3 || t == 4)
      $('.tf_paytype').toggleClass('dsp_n', t == 3 || t == 1 || t == 2)
      $('.pay_box').toggleClass('dsp_n', t == 3)
      $('.srv_inp').toggleClass('dsp_n', t != 3 || !$('.sel_srv_other').hasClass('form_im_slo_act'))
      if (t != 1 && Number($('.btype_delivery').attr('data-val')) > 0) $('.sel_dlv .form_im_slo_i[data-type="0"]').click()
   }
   $('.sel_type .form_im_slo_i').click(sel_type_fields)
   // Ресторан сервис % (2026-12-08): «Залда» түрінде тағам сомасына пайыз қосылады (.tf_svc, company.service_pct)
   function svc_upd() {
      var b = $('.tf_svc'); if (!b.length) return
      var on = $('.sel_type').attr('data-val') == 4, use = on && b.find('.tf_svc_on').prop('checked') !== false // кассир өшіре алады (әдепкі қосулы)
      var base = Number(b.attr('data-base')) || 0, amt = Math.round(base * (Number(b.attr('data-pct')) || 0) / 100), v = use ? amt : 0 // өшік: сома сызылып көрінеді, қосылмайды
      b.toggleClass('dsp_n', !on).toggleClass('tf_svc_off', !use).find('.tf_svc_v').text(amt + ' тг')
      if (Number(b.attr('data-val')) === v) return
      b.attr('data-val', v)
      $('.cashbox_pay_btotol_c').attr('data-on-val', base + v)
      $('.btype_delivery').trigger('input') // жалпы сома қайта есептеледі (жеткізу + тағам + сервис − акция)
   }
   window.svc_upd = svc_upd
   $('.sel_type .form_im_slo_i').click(function(){ setTimeout(svc_upd, 0) })
   setTimeout(svc_upd, 0)
   $(document).on('change', '.tf_svc_on', svc_upd)
   setTimeout(sel_type_fields, 0)

   // Сервис түрі: Яндекс / Глово / Волт / Басқа (Басқа — өріс ашылады)
   $('.sel_srv .form_im_slo_i').click(function(){
      $('.sel_srv .form_im_slo_i').removeClass('form_im_slo_act')
      $(this).addClass('form_im_slo_act')
      if ($(this).attr('data-type') == 'other') {
         $('.srv_inp').removeClass('dsp_n')
         $('.sel_srv').attr('data-val', $.trim($('.btype_srv').val()))
         $('.btype_srv').focus()
      } else {
         $('.srv_inp').addClass('dsp_n')
         $('.sel_srv').attr('data-val', $(this).attr('data-type'))
      }
   })
   $('.btype_srv').on('input', function(){ $('.sel_srv').attr('data-val', $.trim($(this).val())) })


   // 
   $('.sel_branch .form_im_slo_i').click(function(){
      $('.sel_branch .form_im_slo_i').removeClass('form_im_slo_act')
		$(this).toggleClass('form_im_slo_act')
      $('.sel_branch').attr('data-val', $(this).attr('data-type'))
      pay_types_sync()
      ot_sync(true)
	})
   // Тапсырыс түрлері точкадан (2026-12-07): чиптегі data-ot = «1,2» (company_branch, NULL = компанияныкі). Жоқ болса — бәрі көрінеді
   function ot_sync(pick) {
      var b = $('.sel_branch .form_im_slo_act'), l = b.attr('data-ot')
      if (!b.length || l === undefined || $('.sel_branch').hasClass('dsp_n')) return
      var keys = l ? l.split(',') : []
      if (!keys.length) return
      $('.sel_type .form_im_slo_i').each(function(){ $(this).parent().toggleClass('dsp_n', keys.indexOf($(this).attr('data-type')) < 0) })
      var act = $('.sel_type .form_im_slo_act')
      if (!act.length || act.parent().hasClass('dsp_n')) {
         var d = $('.sel_type .form_im_slo_i[data-type="' + b.attr('data-otd') + '"]')
         if (!d.length || d.parent().hasClass('dsp_n')) d = $('.sel_type .form_im_slo').not('.dsp_n').first().find('.form_im_slo_i')
         if (pick && d.length) d.click()
      }
   }
   ot_sync(true)
   // Төлем түрлері точкадан: company_branch.pay_types = «transfer,qr,cash,mix,unpaid». Бос болса — барлығы
   function pay_types_sync() {
      var b = $('.sel_branch .form_im_slo_act'), list = $.trim(b.attr('data-pay') || '')
      if (!b.length) b = $('.sel_branch .form_im_slo_i').first(), list = $.trim(b.attr('data-pay') || '')
      var keys = list ? list.split(',').map(function(k){ return $.trim(k) }) : null
      $('.sel_pay .form_im_slo_i').not('.form_im_slo_red').each(function(){
         var hide = keys && keys.indexOf($(this).attr('data-type')) < 0
         $(this).parent().toggleClass('dsp_n', !!hide)
         if (hide && $(this).hasClass('form_im_slo_act')) { $(this).removeClass('form_im_slo_act'); $('.sel_pay').attr('data-val', ''); $('.pay_mix, .pay_cash').addClass('dsp_n') }
      })
      // Негізгі төлем түрі (company_branch.pay_default): ештеңе таңдалмаса, автомат таңдалады
      // «Өзгерту»: тапсырыстың бұрынғы төлем түрі бірінші рет таңдалады
      var edit = $.trim($('.sel_pay').attr('data-edit') || ''); $('.sel_pay').removeAttr('data-edit')
      if (edit && !$('.sel_pay').attr('data-val')) { var ec = $('.sel_pay .form_im_slo_i[data-type="' + edit + '"]').not('.form_im_slo_red'); if (ec.length) { ec.parent().removeClass('dsp_n'); ec.click(); return } }
      var def = $.trim(b.attr('data-pay-def') || '')
      if (def && !$('.sel_pay').attr('data-val') && !$('.form_im_slo_red').hasClass('form_im_slo_act')) {
         var chip = $('.sel_pay .form_im_slo_i[data-type="' + def + '"]').not('.form_im_slo_red')
         if (chip.length && !chip.parent().hasClass('dsp_n')) chip.click()
      }
   }
   setTimeout(pay_types_sync, 0) // төлем батырмаларының click-і байланған соң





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

   //    // $('.cashbox_pay_btype .btype_qr input').val(total + ' тг')
   //    // $('.cashbox_pay_btype .btype_qr input').attr('data-val', total)

   //    $('.cashbox_total').attr('data-total', total)
   //    $('.cashbox_total').html(total + ' тг')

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
   //    $('.cashbox_total').html(total + ' тг')

   //    console.log(total);
	// })
   // $('.cash_bl1_dc_slo_i input').on('input', function(){
   //    total = Number($(this).parent().parent().attr('data-total'))
   //    total = total + Number($(this).attr('data-val'))

   //    if (total > 0) {
   //       $('.cashbox_total').attr('data-total', total)
   //       $('.cashbox_total').html(total + ' тг')
   //    } else {
   //       $('.cashbox_total').attr('data-total', 0)
   //       $('.cashbox_total').html(0 + ' тг')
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

   //    $('.cashbox_pay_bsemt').html(total + ' тг')
   //    $('.cashbox_pay_bsems').html(0 + ' тг')

   //    if ($(this).attr('data-type') == 'qr') {
   //       $('.cashbox_pay_btype .btype_qr').removeClass('dsp_n')
   //       $('.cashbox_pay_btype .btype_qr input').val(total + ' тг')
   //       $('.cashbox_pay_btype .btype_qr input').attr('data-val', total)
   //    } else if ($(this).attr('data-type') == 'cash') {
   //       $('.cashbox_pay_btype .btype_transfer').removeClass('dsp_n')
   //       $('.cashbox_pay_btype .btype_transfer input').val(total + ' тг')
   //       $('.cashbox_pay_btype .btype_transfer input').attr('data-val', total)
   //    // } else if ($(this).attr('data-type') == 'cash') {
   //    //    $('.cashbox_pay_btype .btype_cash').removeClass('dsp_n')
   //    //    $('.cashbox_pay_bsem').removeClass('dsp_n')
   //    } else if ($(this).attr('data-type') == 'card') {
   //       $('.cashbox_pay_btype .btype_card').removeClass('dsp_n')
   //       $('.cashbox_pay_btype .btype_card input').val(total + ' тг')
   //       $('.cashbox_pay_btype .btype_card input').attr('data-val', total)
   //    } else if ($(this).attr('data-type') == 'mixed') {
   //       $('.cashbox_pay_btype .form_im').removeClass('dsp_n')
   //       $('.cashbox_pay_btype .form_im input').removeAttr('disabled')
   //       $('.cashbox_pay_btype .btype_qr input').val(total + ' тг')
   //       $('.cashbox_pay_btype .btype_qr input').attr('data-val', total)
   //       // $('.cashbox_pay_bsem').removeClass('dsp_n')
   //    }

   //    // $('.btype_delivery').removeClass('dsp_n')
   //    // $('.btype_delivery input').removeAttr('disabled')

	// })

   $('html').on('input', '.btype_qr', function () {
      total = Number($('.cashbox_pay_btotol_c').attr('data-val'))
      sum = total - Number($('.btype_qr').attr('data-val'))         
      $('.btype_cash').html(sum + ' тг')
      $('.btype_cash').attr('data-val', sum)
   })


   // Предоплата: дайын сомалар, «Толық» — жалпы сома, «+» басқанда астынан өріс шығады
   function qr_chip_reset() {
      $('.sel_qr .form_im_slo_i').removeClass('form_im_slo_act')
      $('.sel_qr .form_im_slo_i[data-type="0"]').addClass('form_im_slo_act')
      $('.qr_inp').addClass('dsp_n')
   }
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
         var sum = tp == 'full' ? all : tp == 'half' ? Math.round(all / 2) : (tp == 'food' ? all - (Number($('.btype_delivery').attr('data-val')) || 0) : Number(tp) || 0) // food — тағам сомасы, жеткізусіз
         $('.qr_inp').addClass('dsp_n')
         $('.btype_qr').val(sum).attr('data-val', sum).trigger('input')
         $('.btype_qr').attr('data-val', sum)
      }
   })
   $('html').on('input', '.btype_delivery', function () { qr_chip_reset() })
   // Предоплата немен төленді: тек предоплата > 0 болса шығады
   $('.sel_qrm .form_im_slo_i').click(function(){
      $('.sel_qrm .form_im_slo_i').removeClass('form_im_slo_act')
      $(this).addClass('form_im_slo_act')
      $('.sel_qrm').attr('data-val', $(this).attr('data-type'))
      $('.qrm_mix').toggleClass('dsp_n', $(this).attr('data-type') != 'mix')
      // RED предоплата: RED % тек жазылған предоплата сомасына қосылады (жеткізу, қалғаны басқа түрмен) — mix_red_sur().
      // Бүкіл сомаға қосылатын RED батырмасы Жеткізу / Өзімен-де қолданылмайды (қосулы қалса — өшіреміз)
      var red_btn = $('.form_im_slo_red')
      if (($('.sel_type').attr('data-val') == 1 || $('.sel_type').attr('data-val') == 2) && red_btn.hasClass('form_im_slo_act')) red_btn.click()
   })
   function qrm_mix_sum() { var n = 0; $('.btype_qrmix').each(function(){ n += Number($(this).attr('data-val')) || 0 }); return n }
   $('html').on('input', '.btype_qr', function(){ setTimeout(function(){ pay_mix_rest(); pay_change() }, 0) })
   function qrm_show() { var on = Number($('.btype_qr').attr('data-val')) > 0; $('.sel_qrm').toggleClass('dsp_n', !on); $('.qrm_mix').toggleClass('dsp_n', !on || $('.sel_qrm').attr('data-val') != 'mix') }
   $('html').on('input', '.btype_qr', function(){ setTimeout(qrm_show, 0) })
   $(document).on('click', '.sel_qr .form_im_slo_i, .sel_dlv .form_im_slo_i, .sel_type .form_im_slo_i', function(){ setTimeout(qrm_show, 0) })

   // Кафе: төлем түрі. «Аралас» басылса, әр түрге сома жазылады
   $('.sel_pay .form_im_slo_i').click(function(){
      // Кафеде RED те төлем түрі: басқасы таңдалса RED өшеді (пайызы алынады)
      var red_b = $('.form_im_slo_red')
      if (red_b.hasClass('form_im_slo_act') && !$(this).is(red_b)) red_b.click()
      $('.sel_pay .form_im_slo_i').not(red_b).removeClass('form_im_slo_act')
      $(this).addClass('form_im_slo_act')
      $('.sel_pay').attr('data-val', $(this).attr('data-type'))
      $('.pay_mix').toggleClass('dsp_n', $(this).attr('data-type') != 'mix')
      $('.pay_cash').toggleClass('dsp_n', $(this).attr('data-type') != 'cash')
      pay_change()
      pay_mix_rest()
   })
   function pay_mix_sum() {
      var sum = 0
      $('.btype_mix').each(function(){ sum += Number($(this).attr('data-val')) || 0 })
      return sum
   }
   // Төлем түрі арқылы төленетін сома: Кафеде — жалпы сома, Жеткізу/Өзімен-де — предоплатадан қалғаны
   function pay_rest() {
      var t = Number($('.sel_type').attr('data-val')) || 1
      var total = Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0
      if (t == 4) return total
      return total - (Number($('.btype_qr').attr('data-val')) || 0)
   }
   function pay_mix_rest() {
      var rest = pay_rest() - pay_mix_sum()
      $('.pay_mix_rest').html(rest == 0 ? '' : (rest > 0 ? w('Left:', 'Қалды:') + ' ' : w('Over:', 'Артық:') + ' ') + Math.abs(rest) + ' тг').toggleClass('pay_mix_over', rest < 0)
   }
   $('html').on('input', '.btype_mix', function(){ setTimeout(pay_mix_rest, 0) })
   // Аралас төлемдегі RED бөлігі (бір бөлігі RED, қалғаны басқа түрмен):
   // RED-ке жазылған сомаға RED % үстеме қосылады → pay_red = үстеме, RED сомасы + үстеме → pay_qr, жалпы сома үстемеге өседі
   function mix_red_base() {
      var t = Number($('.sel_type').attr('data-val')) || 1, n = 0
      if (t == 4 && $('.sel_pay').attr('data-val') == 'mix') n += Number($('.btype_mix[data-name="red"]').attr('data-val')) || 0
      if ((t == 1 || t == 2) && Number($('.btype_qr').attr('data-val')) > 0 && $('.sel_qrm').attr('data-val') == 'mix') n += Number($('.btype_qrmix[data-name="red"]').attr('data-val')) || 0
      if ((t == 1 || t == 2) && $('.sel_qrm').attr('data-val') == 'red') n += Number($('.btype_qr').attr('data-val')) || 0 // RED предоплата: тек жазылған сомаға
      return n
   }
   function mix_red_sur() {
      var b = mix_red_base(), pct = Number($('.form_im_slo_red').attr('data-type')) || 10
      return b > 0 ? Math.round(b * pct / 100) : 0
   }
   // Аралас блок (Кафе .pay_mix және предоплата .qrm_mix): «Бөлінді / Қалды» жолағы, «← Қалғаны» батырмалары,
   // RED жолында +% үстеме, астында «Клиент төлейді» қорытындысы. «Жалпы ақшасы» үстемемен бірге көрсетіледі (data-val өзгермейді)
   function mix_red_info() {
      var nb = function(x){ return fmt_tg(x).replace(/ /g, '\u00a0') }
      var pct = Number($('.form_im_slo_red').attr('data-type')) || 10
      var names = { cash: w('cash', 'нал'), qr: 'QR', transfer: w('transfer', 'аударым'), red: 'RED' }
      $('.mix_box').each(function(){
         var box = $(this), pre = box.hasClass('qrm_mix')
         var need = pre ? (Number($('.btype_qr').attr('data-val')) || 0) : pay_rest()
         var got = 0, parts = [], rsur = 0
         box.find('.mix_row').each(function(){
            var k = $(this).attr('data-k'), v = Number($(this).find('input').attr('data-val')) || 0
            got += v
            $(this).toggleClass('mix_on', v > 0)
            if (k == 'red') { rsur = v > 0 ? Math.round(v * pct / 100) : 0; $(this).find('.mix_sur').html(rsur > 0 ? '+' + nb(rsur) + ' ' + w('fee', 'үстеме') : '') }
            if (v > 0) parts.push(names[k] + ' ' + nb(k == 'red' ? v + rsur : v))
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
         box.find('.mix_total').toggleClass('dsp_n', !(left == 0 && need > 0 && parts.length)).find('b').html(parts.join(' + ') + (parts.length > 1 || rsur ? ' = ' + nb(got + rsur) : ''))
      })
      // RED предоплата: «RED үстемесі +N · RED-пен төлейді M» (предоплата астында)
      var qt = Number($('.sel_type').attr('data-val')) || 1, qpre = Number($('.btype_qr').attr('data-val')) || 0
      var qon = (qt == 1 || qt == 2) && $('.sel_qrm').attr('data-val') == 'red' && qpre > 0, qsur = qon ? Math.round(qpre * pct / 100) : 0
      $('.qrm_red_info').html(qon ? w('RED fee:', 'RED үстемесі:') + ' +' + nb(qsur) + '<br>' + w('Client pays by RED:', 'RED-пен төлейді:') + ' ' + nb(qpre + qsur) : '').toggleClass('dsp_n', !qon)
      var tot = (Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0) + mix_red_sur()
      $('.cashbox_pay_btotol_c').html(tot + ' тг')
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
      setTimeout(function(){ if (typeof pay_mix_rest == 'function') pay_mix_rest(); mix_red_info() }, 0)
   })
   $('html').on('input', '.btype_mix, .btype_qrmix, .btype_qr, .btype_delivery', function(){ setTimeout(mix_red_info, 0) })
   setTimeout(mix_red_info, 50)
   $(document).on('click', '.sel_pay .form_im_slo_i, .sel_qrm .form_im_slo_i, .sel_type .form_im_slo_i, .sel_qr .form_im_slo_i', function(){ setTimeout(mix_red_info, 0) })
   // Қолма-қол: клиент берген сома және сдача
   function fmt_tg(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' тг' }
   function pay_change() {
      var given = Number($('.btype_given').attr('data-val')) || 0
      var ch = given - pay_rest()
      $('.pay_change_c').html(given ? (ch >= 0 ? fmt_tg(ch) : w('short', 'жетпейді') + ' ' + fmt_tg(-ch)) : '0 тг')
      $('.pay_change').toggleClass('pay_change_bad', given > 0 && ch < 0)
   }
   $('.sel_given .form_im_slo_i').click(function(){
      $('.sel_given .form_im_slo_i').removeClass('form_im_slo_act')
      $(this).addClass('form_im_slo_act')
      var v = Number($(this).attr('data-type')) || 0
      $('.btype_given').val(v).attr('data-val', v).trigger('input')
      $('.btype_given').attr('data-val', v)
      pay_change()
   })
   $('html').on('input', '.btype_given', function(e){
      if (e.originalEvent) $('.sel_given .form_im_slo_i').removeClass('form_im_slo_act')
      setTimeout(pay_change, 0)
   })
   // Сақтауға жіберілетін төлем мәндері: Сервис — 0, Кафе — төлем түріне қарай (payment_method: transfer / qr / cash / mixed), қалғаны бұрынғыдай
   function pay_vals() {
      var t = Number($('.sel_type').attr('data-val')) || 1
      if (t == 3) return { qr: 0, cash: 0, transfer: 0, method: '' }
      var v = { qr: 0, cash: 0, transfer: 0, prepay: 0, prepay_method: '', red: 0 }
      // RED (Kaspi Red) сомасы pay_qr-ға қосылады
      var col = function(k){ return k == 'red' ? 'qr' : k }
      // Предоплата (Жеткізу / Өзімен): Аударым → pay_transfer, Kaspi QR → pay_qr
      if (t != 4) {
         var pre = Number($('.btype_qr').attr('data-val')) || 0
         // RED предоплата: prepay_method-та «red» болып тұрады
         var m = $('.sel_qrm').attr('data-val') || 'qr'
         if (pre > 0) {
            v.prepay = pre; v.prepay_method = m
            if (m == 'mix') $('.btype_qrmix').each(function(){ v[col($(this).attr('data-name'))] += Number($(this).attr('data-val')) || 0 })
            else v[col(m)] += pre
         }
      }
      // Қалған сома — «Төлем түрі» бойынша (таңдалмаса — қолма-қол)
      // Жеткізуде қалғанын курьер алады — қолма-қол деп жазылады
      var rest = pay_rest(), pt = (t == 1 || t == 2 ? '' : $('.sel_pay').attr('data-val')) || 'cash'
      // Кафе: «Төленбеген» — ақша әлі түскен жоқ, кейін тапсырысты өзгертіп төлем қабылданады
      if (t == 4 && pt == 'unpaid') { v.method = 'unpaid'; return v }
      if (pt == 'mix') $('.btype_mix').each(function(){ v[col($(this).attr('data-name'))] += Number($(this).attr('data-val')) || 0 })
      else if (rest > 0) v[pt] += rest
      // Аралас төлемдегі RED бөлігінің үстемесі: Kaspi арқылы түседі (pay_qr), бөлек pay_red-ке; аралас предоплатада — предоплатаға да
      var sur = mix_red_sur()
      if (sur > 0) { v.qr += sur; v.red = sur; if (t != 4 && (v.prepay_method == 'mix' || v.prepay_method == 'red')) v.prepay += sur }
      var kinds = ['transfer', 'qr', 'cash'].filter(function(k){ return v[k] > 0 })
      v.method = kinds.length > 1 ? 'mixed' : (kinds[0] || 'cash')
      return v
   }
   // «Толық» батырмасында жалпы сома тұрады, сома өзгерсе жаңарады
   function qr_full_label() {
      var t = Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0
      $('.sel_qr_full').html(String(Math.round(t)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' тг')
      $('.sel_qr_half span').text(String(Math.round(t / 2)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ')) // кейтеринг 50%
      // «Тағам сомасы» (жеткізусіз): жеткізу бар болса ғана көрінеді
      var d = Number($('.btype_delivery').attr('data-val')) || 0
      $('.sel_qr_food').html(String(Math.round(t - d)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' тг').parent().toggleClass('dsp_n', d <= 0)
      if (d <= 0 && $('.sel_qr_food').hasClass('form_im_slo_act')) qr_chip_reset()
   }
   $(document).on('click input', '.cashbox_pay_block, .cashbox_pay', function(){ setTimeout(qr_full_label, 0) })


   // Жеткізу сомасы: батырмамен таңдау, «+» басқанда астынан өріс шығады
   // Карта батырмасы: таңдау емес, ортадан поп-ап ашады
   $('html').on('click', '.dlv_map', function(){ $('.dlv_map_pop').appendTo('body').addClass('dlv_map_act'); setTimeout(function(){ $('.dz_q').val('').trigger('input').focus() }, 50) }) // body-ге шығарамыз: «Сақтау» панелінің үстінде тұрсын
   // Адрес + подъезд: артық үтір мен «подъезд» сөзі қайталанбайды
   // Сақталған адресті бөледі: «..., подъезд 10» → адрес + подъезд
   function addr_split(full) {
      var m = String(full || '').match(/^(.*?)[\s,]*(?:подъезд\s*)+(.+)$/i)
      return m ? { ad: $.trim(m[1]).replace(/[\s,]+$/, ''), en: $.trim(m[2]) } : { ad: $.trim(String(full || '')).replace(/[\s,]+$/, ''), en: '' }
   }
   function addr_full() {
      var ad = $.trim($('.btype_address').attr('data-val') || '').replace(/[\s,]+$/, '')
      var en = $.trim($('.btype_entr').val() || '').replace(/^((подъезд|под\.?|п\.)\s*)+/i, '')
      return en ? (ad ? ad + ', ' : '') + 'подъезд ' + en : ad
   }
   // Жеткізу картасы: іздеу және көшені таңдау (бағасы бірден қойылады)
   $('html').on('input', '.dz_q', function(){
      var q = $.trim($(this).val()).toLowerCase(), n = 0
      var br = String($('.sel_branch').attr('data-val') || '') // таңдалған точканың көшелері ғана (0 = барлық точкаға ортақ)
      $('.dz_i').each(function(){ var b = $(this).attr('data-branch') || '0', ok = (b == '0' || !br || b == br) && (!q || String($(this).attr('data-name')).toLowerCase().indexOf(q) > -1); $(this).toggleClass('dsp_n', !ok); if (ok) n++ })
      $('.dz_empty').toggleClass('dsp_n', n > 0)
      // Бос болса: іздеу жазылмаса «көше әлі қосылмаған», жазылса ««...» бойынша көше табылмады»
      var eq = $('.dz_empty_q'), raw = $.trim($(this).val())
      $('.dz_empty_0').toggleClass('dsp_n', !!raw)
      eq.toggleClass('dsp_n', !raw).text(String(eq.attr('data-tpl') || '').replace('%s', raw))
   })
   $('html').on('click', '.dz_i', function(){
      var p = Number($(this).attr('data-price')) || 0, chip = $('.sel_dlv .form_im_slo_i[data-type="' + p + '"]')
      if (chip.length) chip.click()
      else { $('.sel_dlv .form_im_slo_i[data-type="add"]').click(); $('.btype_delivery').val(p).attr('data-val', p).trigger('input'); $('.sel_dlv').attr('data-val', p) }
      $('.dz_i').removeClass('dz_act'); $(this).addClass('dz_act')
      $('.dlv_map_pop').removeClass('dlv_map_act')
   })
   $('html').on('click', '.dlv_map_bg, .dlv_map_close', function(){ $('.dlv_map_pop').removeClass('dlv_map_act') })
   $(document).on('keydown', function(e){ if (e.key == 'Escape') $('.dlv_map_pop').removeClass('dlv_map_act') })
   $('.sel_dlv .form_im_slo_i').not('.dlv_map').click(function(){
      $('.sel_dlv .form_im_slo_i').removeClass('form_im_slo_act')
      $(this).addClass('form_im_slo_act')
      if ($(this).attr('data-type') == 'add') {
         $('.dlv_inp').removeClass('dsp_n')
         $('.btype_delivery').val('').attr('data-val', 0).trigger('input').focus()
      } else {
         var sum = Number($(this).attr('data-type')) || 0
         $('.dlv_inp').addClass('dsp_n')
         $('.btype_delivery').val(sum).attr('data-val', sum).trigger('input')
         $('.btype_delivery').attr('data-val', sum)
      }
      $('.sel_dlv').attr('data-val', $('.btype_delivery').attr('data-val'))
   })


   $('html').on('input', '.btype_delivery', function () {
      delivery = Number($('.btype_delivery').attr('data-val'))
      sum = Number($('.cashbox_pay_btotol_c').attr('data-on-val'))
      if (window.promo_amt) sum -= promo_amt() // акция жеңілдігі (promo.js)
      $('.cashbox_pay_btotol_c').attr('data-val', delivery + sum)
      $('.cashbox_pay_btotol_c').html((delivery + sum) + ' тг')
      $('.btype_qr').val(0 + ' тг')
      $('.btype_qr').attr('data-val', 0)
      $('.cashbox_pay_bsemt').html((delivery + sum) + ' тг')
      $('.btype_cash').html(delivery + sum + ' тг')
      $('.btype_cash').attr('data-val', delivery + sum)
   })


   $('.form_im_slo_red').click(function(){
      var r_old = Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0 // RED басылғанға дейінгі жалпы сома
		// $('.form_im_slo_red').removeClass('form_im_slo_act')
      // $('.form_im_slo').attr('data-type-name', $(this).attr('data-type'))
		// $(this).addClass('form_im_slo_act')

      if (!$(this).hasClass('form_im_slo_act')) {
         sum = Number($('.cashbox_pay_btotol_c').attr('data-val'))
         $(this).attr('data-nall', sum)

         red_pct = Number($(this).attr('data-type')) || 10
         sum_red = Math.round(sum + (sum * red_pct / 100))
         $('.cashbox_pay_btotol_c').attr('data-val', sum_red)
         $('.cashbox_pay_btotol_c').html(sum_red + ' тг')
         $('.cashbox_pay_bsemt').html(sum_red + ' тг')
         $('.btype_cash').html(sum_red + ' тг')
         $('.btype_cash').attr('data-val', sum_red)
      } else {
         sum = Number($(this).attr('data-nall'))
         $('.cashbox_pay_btotol_c').attr('data-val', sum)
         $('.cashbox_pay_btotol_c').html(sum + ' тг')
         $('.cashbox_pay_bsemt').html(sum + ' тг')
         $('.btype_cash').html(sum + ' тг')
         $('.btype_cash').attr('data-val', sum)
      }

		$(this).toggleClass('form_im_slo_act')
      // Жеткізу / Өзімен: RED предоплата тек толық сомаға — предоплата RED пайызымен бірге жаңарады,
      // әйтпесе үстеме (10%) «курьерге қолма-қол» болып қалып қояды. Толық предоплата RED алынғанда да жалпы сомаға түседі.
      var rt = Number($('.sel_type').attr('data-val')) || 1
      if (rt == 1 || rt == 2) {
         var r_new = Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0, r_pre = Number($('.btype_qr').attr('data-val')) || 0
         if (r_pre > 0 && ($('.sel_qrm').attr('data-val') == 'red' || r_pre == r_old)) {
            $('.btype_qr').val(r_new).attr('data-val', r_new)
            $('.sel_qr .form_im_slo_i').removeClass('form_im_slo_act'); $('.sel_qr_full').addClass('form_im_slo_act'); $('.qr_inp').addClass('dsp_n')
            $('.btype_cash').html('0 тг').attr('data-val', 0)
         } else $('.btype_cash').html((r_new - r_pre) + ' тг').attr('data-val', r_new - r_pre)
      }
	})
   // «Өзгерту»: тапсырыс RED-пен сақталған болса (pay_red > 0), RED батырмасы қосулы ашылады — әйтпесе сақтағанда RED үстемесі өшіп кетеді
   setTimeout(function(){
      var rb = $('.form_im_slo_red')
      if (rb.attr('data-init') != '1' || rb.hasClass('form_im_slo_act')) return
      try { if (localStorage.getItem(draft_key)) return } catch (e) {} // жоба (draft) бар — оны draft_restore қалпына келтіреді
      rb.click()
   }, 30)
   // Кафе: RED таңдалса, басқа төлем түрлері өшеді (RED ақшасы Kaspi арқылы — qr болып жазылады)
   $('.form_im_slo_red').click(function(){
      if ($('.sel_type').attr('data-val') != 4) return
      var on = $(this).hasClass('form_im_slo_act')
      if (on) {
         $('.sel_pay .form_im_slo_i').not(this).removeClass('form_im_slo_act')
         $('.sel_pay').attr('data-val', 'qr')
         $('.pay_mix, .pay_cash').addClass('dsp_n')
      } else if (!$('.sel_pay .form_im_slo_i.form_im_slo_act').not(this).length) $('.sel_pay').attr('data-val', '')
      if (typeof pay_change == 'function') { pay_change(); pay_mix_rest() }
   })

   $('.btype_ynd').click(function(){
      if (!$(this).hasClass('form_im_slo_act')) {
         $(this).attr('data-val', 'ynd')
      } else {
         $(this).attr('data-val', '')
      }

		$(this).toggleClass('form_im_slo_act')
	})


   // $('html').on('input', '.cashbox_pay_btype input', function () {
   //    total = 0;
   //    $('.cashbox_pay_btype input').each(function () {
   //       total = total + Number($(this).attr('data-val'))         
   //    })
   //    $('.cashbox_pay_bsemt').html(total + ' тг')
   //    sum = Number($('.cashbox_pay_btotol_c').attr('data-val'))
   //    change = total - sum
   //    if (change > 0) $('.cashbox_pay_bsems').html(change + ' тг')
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
   clc = 1;
	$('.cashbox_pay2').on('click', function () {
      if ($('.sel_type').attr('data-val') == 4) {
         if (!$('.sel_pay').attr('data-val')) { mess(w('Choose payment type', 'Төлем түрін таңдаңыз')); return }
      }
      if ($('.sel_type').attr('data-val') != 3 && $('.sel_type').attr('data-val') != 4 && Number($('.btype_qr').attr('data-val')) > 0 && $('.sel_qrm').attr('data-val') == 'mix' && qrm_mix_sum() != Number($('.btype_qr').attr('data-val'))) { mess(w('Prepay mix mismatch', 'Предоплата аралас сомасы предоплатаға тең болуы керек')); return }
      if ($('.sel_type').attr('data-val') == 4 && $('.sel_pay').attr('data-val') == 'mix' && pay_mix_sum() != pay_rest()) { mess(w('Pay mix mismatch', 'Аралас төлем сомасы төленетін сомаға тең болуы керек')); return }
      var pv = pay_vals()
      if (clc == 1) {
         btn = $(this)
         $.ajax({
            url: "/cashbox/get.php?cashbox_pay",
            type: "POST",
            dataType: "html",
            data: ({ 
               id: btn.data('id'),
               phone: $('.btype_phone').attr('data-val'),
               address: $('.sel_type').attr('data-val') == 1 ? addr_full() : '', // адрес тек курьер жеткізуге
               floor: $('.sel_type').attr('data-val') == 1 ? $.trim($('.btype_floor').val() || '') : '',
               apt: $('.sel_type').attr('data-val') == 1 ? $.trim($('.btype_apt').val() || '') : '',
               add: (function(a){ // бизнес түрі «Кейтеринг»: қонақ саны түсініктеменің басында («Қонақ саны: 40, ...»)
                  var g = $.trim($('.btype_guests').val() || ''); a = (a && a !== '0') ? a : ''
                  return g ? ($('.btype_guests').data('lbl') + ': ' + g + (a ? ', ' + a : '')) : (a || '0')
               })($('.btype_add').attr('data-val')),
               preorder: $('.btype_preorder').attr('data-val'),
               total: (Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0) + (pv.red || 0), // аралас төлемдегі RED үстемесі қосылады
               qr: pv.qr,
               transfer: pv.transfer,
               payment_method: pv.method,
               prepay: pv.prepay || 0,
               red: $('.form_im_slo_red').hasClass('form_im_slo_act') ? Math.round((Number($('.cashbox_pay_btotol_c').attr('data-val')) || 0) - (Number($('.form_im_slo_red').attr('data-nall')) || 0)) : (pv.red || 0),
               prepay_method: pv.prepay_method || '',
               cash: pv.cash,
               delivery: $('.btype_delivery').attr('data-val'),
               svc: Number($('.tf_svc').attr('data-val')) || 0, // ресторан сервис %
               order_type: $('.sel_type').attr('data-val'),
               order_branch: $('.sel_branch').attr('data-val'),
               service: $('.sel_srv').attr('data-val') || '',
               table_id: $('.sel_type').attr('data-val') == 4 ? ($('.tf_table').attr('data-val') || 0) : 0,
               type: btn.attr('data-type'),
            }),
            success: function(data){
               if (data == 'yes') {
                  draft_clear()
                  if (btn.attr('data-print') == '1') {
                     // Чек түрлері (админ ▸ Чек): браузерде біріншісі ғана (қалғаны «Тапсырыстар»-дағы батырмадан),
                     // Berik POS программасында қосулының бәрі өз принтеріне өзі шығады
                     var kinds = (btn.attr('data-kinds') || 'client').split(',')
                     var app = !!(window.chrome && window.chrome.webview)
                     ;(app ? kinds : kinds.slice(0, 1)).forEach(function (k) {
                        window.open("/orders/order_print.php?orderID=" + btn.attr('data-id') + "&kind=" + k, k == 'kitchen' ? "mywin_kc" : "mywin", "width=570,height=570,left=250,top=50");
                     })
                  }
                  if (sessionStorage.getItem('from_hall')) { sessionStorage.removeItem('from_hall'); location.href = '/hall/' } // залдан келсе — залға
                  else if (btn.attr('data-type') == 'ubd') location.href = '/orders/';
                  else location.reload();
               } else if (data == 'locked') mess(w('Closed order cannot be edited', 'Жабық тапсырысты өзгертуге болмайды'))
               else if (data == 'kaspi_only') mess(w('Catering prepayment: Kaspi only', 'Кейтеринг предоплатасы тек Kaspi арқылы'))
               else if (data == 0) mess(w('Fill all fields', 'Барлық өрісті толтырыңыз'))
               console.log(data);
            },
            beforeSend: function(){ },
            // Жауап келмесе (интернет баяу): сервер сақтап үлгеруі мүмкін, сондықтан ескі бетте қалмаймыз —
            // жаңартқанда сақталса жаңа себет, сақталмаса сол себет өз тағамдарымен ашылады
            error: function(data){ mess(w('Connection lost, reloading', 'Байланыс үзілді, бет жаңартылады')); setTimeout(function(){ if (btn.attr('data-type') == 'ubd') location.href = '/orders/'; else location.reload() }, 1500) }
         })
         clc++;
      } else mess(w('Please wait', 'Күтіңіз, тапсырма орындалуда'))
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
      window.open("/orders/order_print.php?orderID=" + $(this).attr('data-id') + "&kind=" + ($(this).attr('data-kind') || 'client'), "mywin","width=570,height=570,left=250,top=50");
      // orderPrint($(this).attr('data-id'), 'order_print.php?')
      // location.reload();
	})





   // 
   // Нөмір толық жазылса, базадағы адресті автомат қою (адрес бос болса ғана, тек курьер жеткізуде)
   var addr_auto = ''
   // Кейін «Жеткізу» таңдалса, адрес сонда қойылады
   $('.sel_type .form_im_slo_i').click(function(){ if ($(this).attr('data-type') == 1) $('.btype_phone').trigger('input') })
   $('html').on('input', '.btype_phone', function () {
      var ph = $(this).attr('data-val') || ''
      if ($(this).attr('data-sel') != 1 || ph.length < 11) return
      if ((Number($('.sel_type').attr('data-val')) || 1) != 1) return
      var a = $('.btype_address')
      if (!a.length) return
      if (a.val() != '' && a.val() != addr_auto) return
      $.ajax({
         url: "/cashbox/get.php?phone_addr",
         type: "POST",
         dataType: "json",
         data: ({ phone: ph }),
         success: function(r){
            if (!r || !r.address) return
            if (a.val() != '' && a.val() != addr_auto) return
            var sp = addr_split(r.address)
            addr_auto = sp.ad
            a.val(sp.ad).attr('data-val', sp.ad).trigger('input')
            if (sp.en && $('.btype_entr').length && $('.btype_entr').val() == '') $('.btype_entr').val(sp.en)
            if (r.floor && $('.btype_floor').length && $('.btype_floor').val() == '') $('.btype_floor').val(r.floor)
            if (r.apt && $('.btype_apt').length && $('.btype_apt').val() == '') $('.btype_apt').val(r.apt)
            mess(w('Address filled', 'Бұрынғы адрес қойылды'), 'ok')
         }
      })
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
   var draft_inputs = ['.btype_phone', '.btype_address', '.btype_add', '.btype_preorder', '.btype_delivery', '.btype_qr', '.btype_given']
   function draft_clear() { try { localStorage.removeItem(draft_key) } catch (e) {} }
   function draft_save() {
      if (draft_busy || !$('.cashbox_pay_block').length) return
      var d = {
         type: $('.sel_type').attr('data-val'), branch: $('.sel_branch').attr('data-val'),
         dlv: $('.sel_dlv .form_im_slo_act').attr('data-type'), qr: $('.sel_qr .form_im_slo_act').attr('data-type'),
         qrm: $('.sel_qrm').attr('data-val'), pay: $('.sel_pay').attr('data-val'), srv: $('.sel_srv').attr('data-val'),
         given: $('.sel_given .form_im_slo_act').attr('data-type'),
         red: $('.form_im_slo_red').hasClass('form_im_slo_act'), f: {}, mix: {},
         promo: $('.sel_promo').attr('data-val')
      }
      $.each(draft_inputs, function(i, sel){ d.f[sel] = [$(sel).val(), $(sel).attr('data-val')] })
      $('.btype_mix').each(function(){ d.mix[$(this).attr('data-name')] = [$(this).val(), $(this).attr('data-val')] })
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
      draft_click('.sel_type', d.type)
      $.each(['.btype_phone', '.btype_address', '.btype_add', '.btype_preorder'], function(i, sel){ draft_set(sel, d.f[sel]) })
      draft_click('.sel_promo', d.promo) // акция (жеткізуден бұрын)
      // Жеткізу (өзгерсе предоплата 0-ге түседі, сондықтан алдымен)
      draft_click('.sel_dlv', d.dlv)
      if (d.dlv == 'add') { draft_set('.btype_delivery', d.f['.btype_delivery']); $('.btype_delivery').trigger('input'); $('.btype_delivery').attr('data-val', (d.f['.btype_delivery'] || [])[1]) ; $('.btype_delivery').trigger('input') }
      if (d.red && !$('.form_im_slo_red').hasClass('form_im_slo_act')) $('.form_im_slo_red').click()
      // Предоплата
      draft_click('.sel_qr', d.qr)
      if (d.qr == 'add') { draft_set('.btype_qr', d.f['.btype_qr']); $('.btype_qr').trigger('input'); $('.btype_qr').attr('data-val', (d.f['.btype_qr'] || [])[1]); $('.btype_qr').trigger('input') }
      draft_click('.sel_qrm', d.qrm)
      $.each(d.qrmix || {}, function(k, v){ draft_set('.btype_qrmix[data-name="' + k + '"]', v) })
      qrm_show()
      draft_click('.sel_pay', d.pay)
      draft_click('.sel_srv', d.srv)
      $.each(d.mix || {}, function(k, v){ draft_set('.btype_mix[data-name="' + k + '"]', v) })
      draft_click('.sel_given', d.given)
      if (!d.given) draft_set('.btype_given', d.f['.btype_given'])
      draft_busy = false
      if (typeof pay_mix_rest == 'function') pay_mix_rest()
      if (typeof pay_change == 'function') pay_change()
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
      $.ajax({ url: location.href, cache: false, dataType: 'html', complete: function(){ if (--cart_busy <= 0) { cart_busy = 0; cart_done() } }, success: function(html){
         if (my != cart_seq) return // кейін тағы сұраныс жіберілген — тек соңғысын қолданамыз
         var $h = $('<div>').append($.parseHTML(html))
         // Беттегі себет ауысып кетсе (бұл тапсырыс басқа жерде сақталды), батырмалардағы ескі id қалмасын — бетті толық жаңартамыз
         var nid = $h.find('.cashbox_pay2').first().attr('data-id'), cid = $('.cashbox_pay2').first().attr('data-id')
         if (nid && cid && nid != cid) { location.reload(); return }
         var sc = $('.cash_bl1_rc').scrollTop()
         $('.cash_bl1').html($h.find('.cash_bl1').html())
         $('.cash_bl1_rc').scrollTop(sc)
         if ($.fn.mask) { $('.cash_bl1 .fr_price').mask('# ##0 тг', {reverse: true}); $('.cash_bl1 .fr_number3').mask('# ##0 шт', {reverse: true}) }
         // Төлем терезесіндегі сомалар (жеткізу, предоплата, RED сақталады)
         var T = Number($h.find('.cashbox_pay_btotol_c').attr('data-on-val')) || 0
         var red = $('.form_im_slo_red'), red_on = red.hasClass('form_im_slo_act')
         if (red_on) red.click()
         var dl = Number($('.btype_delivery').attr('data-val')) || 0, pre = Number($('.btype_qr').attr('data-val')) || 0
         $('.cashbox_pay_btotol_c').attr('data-on-val', T)
         var pa = window.promo_amt ? promo_amt(T) : 0 // акция жеңілдігі жаңа тағам сомасынан
         $('.cashbox_pay_btotol_c').attr('data-val', T + dl - pa).html((T + dl - pa) + ' тг')
         $('.btype_cash').attr('data-val', T + dl - pa - pre).html((T + dl - pa - pre) + ' тг')
         if (window.promo_set) promo_set(pa)
         if (red_on) red.click()
         if ($('.tf_svc').length) { $('.tf_svc').attr({'data-base': T, 'data-val': -1}); window.svc_upd && svc_upd() } // себет өзгерді — сервис % қайта
         if (typeof qr_full_label == 'function') qr_full_label()
         if (typeof pay_mix_rest == 'function') pay_mix_rest()
         if (typeof pay_change == 'function') pay_change()
      }, error: function(){ cart_busy = 0; location.reload() } })
   }


   // Қосымша өрістер (Қосымша ақпарат, Предзаказ): батырма басылғанда ғана ашылады
   function opt_sync() {
      $('.opt_btn').each(function(){
         var box = $($(this).attr('data-target')), inp = box.find('input')
         var on = !box.hasClass('opt_off')
         // Предзаказ / Қосымша ақпарат ашық болса, батырмасы блоктың ішіндегі тақырыпқа ауысады (сыртта жасырылады)
         $(this).toggleClass('opt_btn_act', on).toggleClass('dsp_n', box.hasClass('dsp_n') || (on && box.is('.tf_preorder, .tf_add')))
      })
   }
   $('html').on('click', '.opt_btn', function(){
      var box = $($(this).attr('data-target'))
      box.toggleClass('opt_off')
      if (!box.hasClass('opt_off')) box.find('input').first().focus()
      // Предзаказ ашылғанда: бос слоты бар бірінші бөлік (мысалы Таңғы) автомат ашылып тұрады
      if (box.is('.tf_preorder') && !box.hasClass('opt_off') && typeof pre_sync == 'function') { if (!$('.pre_time').val()) $('.pre_parts').attr('data-p', ''); pre_sync() }
      opt_sync()
   })
   $(document).on('click', '.sel_type .form_im_slo_i', function(){ setTimeout(opt_sync, 0) })
   $('html').on('click', '.pre_close', function(){ $('.opt_btn[data-target=".tf_preorder"]').click() })
   $('html').on('click', '.add_close', function(){ $('.opt_btn[data-target=".tf_add"]').click() })
   setTimeout(function(){
      // мәні бар болса (сақталған жазбадан) — ашық тұрады
      // Предзаказда күн өрісінде әрдайым бүгінгі күн тұрады, сондықтан тек дайын мәнге (btype_preorder) қараймыз
      $('.tf_add, .tf_preorder').each(function(){ var v = $(this).is('.tf_preorder') ? $('.btype_preorder').val() : $(this).find('input').val(); if (v && v !== '0') $(this).removeClass('opt_off') })
      opt_sync()
   }, 120)


   // Предзаказ: күн (Бүгін / Ертең / Басқа күн) + уақыт → btype_preorder = «YYYY-MM-DD HH:MM»
   // Күн 06:00-де ауысады (заказ нөмірі сияқты): Бүгін = 06:00-ден ертеңгі 06:00-ге дейін
   function pre_t2m(t){ return +t.substr(0, 2) * 60 + +t.substr(3, 2) }
   function pre_bm(m){ return (m - 360 + 1440) % 1440 } // жұмыс күні басынан (06:00) бергі минут
   function pre_add_day(d, n){ var x = new Date(d + 'T12:00:00Z'); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().substr(0, 10) }
   function pre_sync() {
      var day = $('.sel_pre_day').attr('data-day') || $('.sel_pre_day .form_im_slo_act').attr('data-type')
      if (day == 'other') {
         // Предзаказ: ең көбі 1 апта алдыға
         var pd = $('.pre_date'), mn = pd.attr('min'), mx = pd.attr('max')
         if (pd.val() && mx && pd.val() > mx) pd.val(mx)
         if (pd.val() && mn && pd.val() < mn) pd.val(mn)
         day = pd.val()
         $('.pre_day_i').removeClass('pre_day_act').filter('[data-date="' + day + '"]').addClass('pre_day_act')
      }
      var tm = $('.pre_time').val()
      // Уақыт слоттары: бүгін болса өткен уақыт өшірулі, таңдалғаны белгіленеді
      $('.pre_tm_val').text(tm || '--:--')
      // Жұмыс күні 06:00-ден келесі 06:00-ге дейін: 00:00–05:30 слоттары сол күннің соңы (Түнгі)
      var now = new Date(), now_m = pre_bm(now.getHours() * 60 + now.getMinutes())
      var is_today = day == $('.sel_pre_day .form_im_slo_i').first().attr('data-type')
      $('.pre_s').each(function(){ $(this).toggleClass('pre_off', is_today && pre_bm(pre_t2m($(this).attr('data-t'))) <= now_m).toggleClass('pre_act', $(this).attr('data-t') == tm) })
      // Қай бөлік ашық тұрады: таңдалған уақыттікі, әйтпесе бос слоты бар алғашқы бөлік
      var pp = $('.pre_parts'), p = pp.attr('data-p')
      if (p === '' || p === undefined) {
         var s_act = $('.pre_s.pre_act').first(), s_free = $('.pre_s:not(.pre_off)').first()
         p = s_act.length ? s_act.attr('data-p') : (s_free.length ? s_free.attr('data-p') : '2')
      }
      $('.pre_pt').each(function(){
         var free = $('.pre_s[data-p="' + $(this).attr('data-p') + '"]:not(.pre_off)').length
         $(this).toggleClass('pre_act', $(this).attr('data-p') == p).toggleClass('pre_off', !free)
      })
      $('.pre_s').each(function(){ $(this).toggleClass('dsp_n', $(this).attr('data-p') != p) })
      // 06:00-ге дейінгі уақыт келесі күнтізбе күніне жазылады (мыс. Бүгін 24.11, 01:00 → 2026-11-25 01:00)
      var v = (day && tm) ? (pre_t2m(tm) < 360 ? pre_add_day(day, 1) : day) + ' ' + tm : ''
      $('.btype_preorder').val(v).attr('data-val', v || 0)
      var today = $('.sel_pre_day .form_im_slo_i').first().attr('data-type')
      $('.pre_note').toggleClass('dsp_n', !(v && day > today))
   }
   $('.sel_pre_day .form_im_slo_i').click(function(){
      $('.sel_pre_day .form_im_slo_i').removeClass('form_im_slo_act')
      $(this).addClass('form_im_slo_act')
      $('.sel_pre_day').attr('data-day', $(this).attr('data-type'))
      $('.pre_date_im').toggleClass('dsp_n', $(this).attr('data-type') != 'other')
      if (!$('.pre_time').val()) $('.pre_parts').attr('data-p', '')
      pre_sync(); setTimeout(draft_save, 0)
   })
   $('html').on('input change', '.pre_date, .pre_time', function(){ pre_sync(); setTimeout(draft_save, 0) })
   $('html').on('click', '.pre_pt', function(){
      $('.pre_parts').attr('data-p', $(this).attr('data-p')); pre_sync()
   })
   $('html').on('click', '.pre_s', function(){
      if ($(this).hasClass('pre_off')) return
      $('.pre_parts').attr('data-p', $(this).attr('data-p'))
      $('.pre_time').val($(this).attr('data-t')).trigger('change')
   })
   // Басқа күн: 6 күн батырмасы
   $('html').on('click', '.pre_day_i', function(){
      $('.pre_day_i').removeClass('pre_day_act'); $(this).addClass('pre_day_act')
      $('.pre_date').val($(this).attr('data-date')).trigger('change')
   })
   // Сақталған жазбадан қалпына келтіру
   function pre_restore() {
      var v = $('.btype_preorder').val()
      if (!v || v.length < 16) return
      var day = v.substr(0, 10), tm = v.substr(11, 5)
      if (pre_t2m(tm) < 360) day = pre_add_day(day, -1) // түнгі уақыт алдыңғы жұмыс күніне жатады
      var chip = $('.sel_pre_day .form_im_slo_i[data-type="' + day + '"]')
      if (chip.length) chip.click(); else { $('.pre_date').val(day); $('.sel_pre_day .sel_pre_other').click() }
      $('.pre_time').val(tm); pre_sync()
      $('.tf_preorder').removeClass('opt_off'); if (typeof opt_sync == 'function') opt_sync()
   }
   if (!$('.btype_preorder').val()) pre_sync() // бет ашылғанда бірден бөлік пен слоттар дұрыс тұрсын (сақталған мән болса, pre_restore өзі жасайды)
   setTimeout(pre_restore, 100)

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
