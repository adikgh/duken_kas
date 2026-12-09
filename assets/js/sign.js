var tw = function (k, d) { return (typeof window.w == 'function' && window.w(k, d)) || (window.bw && window.bw[k]) || d };
// Касса кіру беті: қызметкер таңдау → 4 таңбалы код (/get.php?sign)
$(function () {
	var $list = $('.ps_list'), $pin = $('.ps_pin'), $dots = $('.ps_dots'), $err = $('.ps_err');
	var code = '', uid = 0, busy = false;

	// Сағат пен күн
	var days = [tw("k:жексенбі~2", 'жексенбі'), tw("k:дүйсенбі~2", 'дүйсенбі'), tw("k:сейсенбі~2", 'сейсенбі'), tw("k:сәрсенбі~2", 'сәрсенбі'), tw("k:бейсенбі~2", 'бейсенбі'), tw("k:жұма~2", 'жұма'), tw("k:сенбі~2", 'сенбі')];
	var mons = [tw("k:қаңтар~2", 'қаңтар'), tw("k:ақпан~2", 'ақпан'), tw("k:наурыз~2", 'наурыз'), tw("k:сәуір~2", 'сәуір'), tw("k:мамыр~2", 'мамыр'), tw("k:маусым~2", 'маусым'), tw("k:шілде~2", 'шілде'), tw("k:тамыз~2", 'тамыз'), tw("k:қыркүйек~2", 'қыркүйек'), tw("k:қазан~2", 'қазан'), tw("k:қараша~2", 'қараша'), tw("k:желтоқсан~2", 'желтоқсан')];
	function p2(n) { return (n < 10 ? '0' : '') + n }
	function tick() {
		var d = new Date();
		$('.ps_js_time').text(p2(d.getHours()) + ':' + p2(d.getMinutes()));
		$('.ps_js_date').text(w('day:' + d.getDay(), days[d.getDay()]) + ', ' + d.getDate() + ' ' + w('mon:' + d.getMonth(), mons[d.getMonth()]));
	}
	tick(); setInterval(tick, 10000);
	if (!$pin.length) return;

	function show($s) {
		$('.ps_step').removeClass('ps_on').attr('aria-hidden', 'true');
		$s.addClass('ps_on').attr('aria-hidden', 'false');
	}
	function draw() {
		$dots.removeClass('ps_bad').find('i').each(function (i) { $(this).toggleClass('on', i < code.length) });
	}
	function reset() { code = ''; busy = false; $dots.removeClass('ps_wait'); draw() }

	// 1 → 2
	$('.ps_user').on('click', function () {
		var $u = $(this), img = $u.data('img');
		uid = $u.data('id');
		var $av = $('.ps_js_av').attr('class', 'ps_av ps_av_lg ps_js_av ps_av' + (uid % 6));
		$av.html('<em></em>').find('em').text($u.data('ini'));
		if (img) $('<img alt="">').attr('src', img).on('error', function () { $(this).remove() }).appendTo($av);
		$('.ps_js_name').text($u.data('name'));
		$('.ps_js_role').text($u.data('role') || '');
		$err.html('&nbsp;');
		reset(); show($pin);
	});
	// 2 → 1
	$('.ps_back').on('click', function () { uid = 0; reset(); show($list) });

	function send() {
		busy = true; $dots.addClass('ps_wait');
		$.ajax({
			url: '/get.php?sign', type: 'POST', dataType: 'html',
			data: { user_id: uid, code: code },
			success: function (data) {
				if ($.trim(data) == 'yes') { location.href = '/cashbox/'; return }
				var r = $.trim(data);
				$err.text(r == 'nokassa' ? w('no_kassa', 'Сіздің лауазымыңыз кассаға кіре алмайды. Админ арқылы кіріңіз') : r == 'lock' ? w('pin_lock', 'Қате код тым көп терілді. 10 минуттан кейін қайта көріңіз') : $err.data('txt'));
				$dots.removeClass('ps_wait').addClass('ps_bad');
				setTimeout(function () { reset() }, 450);
			},
			error: function () {
				$err.text(w('net_err', 'Байланыс қатесі, қайта көріңіз'));
				reset();
			},
		});
	}
	function key(k) {
		if (busy || !uid) return;
		if (k == 'b') code = code.slice(0, -1);
		else if (k == 'c') code = '';
		else if (code.length < 4) { code += k; $err.html('&nbsp;') }
		draw();
		if (code.length == 4) setTimeout(send, 120);
	}
	$('.ps_pad button').on('click', function () { key(String($(this).data('k'))) });

	// Пернетақта: сандар, Backspace, Esc
	$(document).on('keydown', function (e) {
		if (!$pin.hasClass('ps_on')) return;
		var k = null;
		if (/^[0-9]$/.test(e.key)) k = e.key;
		else if (e.key == 'Backspace') k = 'b';
		else if (e.key == 'Delete') k = 'c';
		else if (e.key == 'Escape') { $('.ps_back').click(); return }
		if (k === null) return;
		e.preventDefault(); key(k);
		var $b = $('.ps_pad button[data-k="' + k + '"]').addClass('ps_hit');
		setTimeout(function () { $b.removeClass('ps_hit') }, 120);
	});
});
