// Кассадағы акция (2026-11-11): админ жасаған % жеңілдік, тек тағам сомасынан.
// Жалпы сома = тағам − акция + жеткізу (+RED, −сыйлық, −кэшбэк).
// cashbox.js жеткізу мен себет өзгергенде window.promo_amt() арқылы жеңілдікті қайта шегереді.
$(function () {
   var box = $('.sel_promo')
   window.promo_amt = function () { return 0 }
   window.promo_set = function () {}
   if (!box.length) return
   var tot = $('.cashbox_pay_btotol_c'), cur = 0 // қазір шегерілген жеңілдік
   var tg = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸' }
   function pct() { return Number(box.find('.form_im_slo_act').attr('data-pct')) || 0 }
   // «Жеңілдік» (data-type -1): кассир өзі жазады, % не ₸ (тағам сомасынан аспайды)
   function cust() { return box.find('.form_im_slo_act').attr('data-type') == '-1' }
   function rd_mode() { return box.find('.rd_mode').attr('data-val') == 'amt' ? 'amt' : 'pct' }
   function rd_val() { var v = parseFloat(String(box.find('.rd_val').val() || '').replace(/\s/g, '').replace(',', '.')); return isFinite(v) && v > 0 ? v : 0 }
   window.promo_amt = function (food) {
      if (food == null) food = Number(tot.attr('data-on-val')) || 0
      if (cust()) { var v = rd_val(); return rd_mode() == 'pct' ? Math.max(0, Math.round(food * Math.min(v, 100) / 100)) : Math.max(0, Math.min(food, Math.round(v))) }
      return Math.max(0, Math.round(food * pct() / 100))
   }
   window.promo_set = function (v) { cur = v; info() }

   function info() {
      var p = pct() || cust()
      $('.promo_info').html(p && cur ? w('Discount', 'Жеңілдік') + ': <b>−' + tg(cur) + '</b>' : '').toggleClass('dsp_n', !(p && cur))
   }

   function apply() {
      var want = window.promo_amt()
      if (want == cur) { info(); return }
      $(document).trigger('promo:before') // loyalty.js: сыйлық пен кэшбэкті уақытша алады
      var red = $('.form_im_slo_red'), red_on = red.hasClass('form_im_slo_act')
      if (red_on) red.click()
      var s = (Number(tot.attr('data-val')) || 0) + cur - want
      cur = want
      tot.attr('data-val', s).html(s + ' ₸')
      $('.cashbox_pay_bsemt').html(s + ' ₸')
      $('.btype_cash').html(s + ' ₸').attr('data-val', s)
      if (red_on) red.click()
      $('.btype_qr').trigger('input')
      $(document).trigger('promo:after')
      info()
   }

   box.on('click', '.form_im_slo_i', function () {
      box.find('.form_im_slo_i').removeClass('form_im_slo_act')
      $(this).addClass('form_im_slo_act')
      box.attr('data-val', $(this).attr('data-type'))
      box.find('.rd_box').toggleClass('dsp_n', !cust())
      if (cust()) setTimeout(function () { box.find('.rd_val').trigger('focus') }, 30)
      apply()
   })
   // «%» / «₸» сегменті: жеңілдік түрі (rd_mode) осыдан алынады
   box.on('click', '.rd_chip[data-m]', function () {
      var m = $(this).attr('data-m') == 'amt' ? 'amt' : 'pct'
      box.find('.rd_mode').attr('data-val', m)
      box.find('.rd_unit').text(m == 'amt' ? '₸' : '%')
      box.find('.rd_val').attr('placeholder', m == 'amt' ? 'Жеңілдік, ₸' : 'Жеңілдік, %').attr('data-max', m == 'amt' ? '' : '100')
      apply()
   })
   box.on('input', '.rd_val', function () { this.value = this.value.replace(/[^\d.,]/g, ''); apply() })
   box.on('click', '.rd_mode span', function () {
      box.find('.rd_mode span').removeClass('rd_act'); $(this).addClass('rd_act')
      box.find('.rd_mode').attr('data-val', $(this).attr('data-m')); apply()
   })

   // Сақтағанда акцияны қосып жібереміз (сервер жеңілдікті қайта есептейді)
   $.ajaxPrefilter(function (o) {
      if (!o.url || o.url.indexOf('cashbox_pay') < 0 || typeof o.data != 'string') return
      o.data += '&promo=1&promo_id=' + (Number(box.attr('data-val')) || 0) + '&promo_disc=' + cur
      if (cust()) o.data += '&rd_mode=' + rd_mode() + '&rd_val=' + encodeURIComponent(rd_val()) + '&rd_pin=' + encodeURIComponent(window.pay_rd_pin ? pay_rd_pin() : '')
   })

   apply() // өзгертуде: тапсырыстағы акция бірден шегеріледі
})
