<? include "../config/core.php";
	// Ішінара қайтару: тапсырыс жолдары мен саны (сатылған − қайтарылған), қайтару түрі, себебі. Сақтау: orders/return_get.php?create
	if (!$user_id) { header('location: /'); exit(); }
	require_once "../config/retail_return.php"; require_once "../config/debt.php"; require_once "../shift/lib.php";
	$menu_name = 'orders';
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
	$m = function ($v) { return number_format((float)$v, 0, '', ' ').' ₸'; };
	$kgf = function ($v) { return rtrim(rtrim(number_format((float)$v, 3, ',', ''), '0'), ','); };
	$oid = (int)@$_GET['id'];
	$o = stk::row("select * from retail_orders where id = ? and company_id = ?", [$oid, (int)$company]);
	$own_br = (int)@$user_right['branch_id'];
	if (!$o || ($own_br && (int)$o['branch_id'] !== $own_br)) { header('location: /orders/'); exit(); }
	$lines = rtn::ok() ? rtn::lines($oid) : [];
	$can = rtn::can($o);
	$def = rtn::def_method($o);
	$rest = dbt::order_rest($oid);
	$paid_now = (int)$o['pay_cash'] + (int)$o['pay_qr'] + (int)$o['pay_transfer'];
	$ms = ['cash' => t::w('Cash', 'Қолма-қол'), 'qr' => 'Kaspi QR', 'transfer' => t::w('Card / transfer', 'Карта / аударым')];
	$mi = ['cash' => 'fa-money-bill-wave', 'qr' => 'fa-qrcode', 'transfer' => 'fa-credit-card'];
	$prev = rtn::ok() ? stk::all("select r.id, r.number, r.total, r.refund_sum, r.method, r.ins_dt from retail_return r where r.order_id = ? order by r.id", [$oid]) : [];
?>
<? include "../block/header.php"; ?>
	<style>
		.rt_hd h1 { font-size: clamp(24px, 4vw, 40px); white-space: normal; overflow: visible; text-overflow: clip; word-break: break-word; padding-right: 8px }
		.rt_w { max-width: 900px } .rt_c { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; padding: 12px 16px; margin-bottom: 12px }
		.rt_l { display: grid; grid-template-columns: minmax(0, 1fr) auto 96px; gap: 8px 14px; align-items: center; padding: 10px 0; border-top: 1px solid #eef0ed }
		.rt_l:first-child { border-top: 0 } .rt_n { font-weight: 600 } .rt_s { font-size: 13px; color: #6b716d } .rt_p { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap }
		.rt_q { display: flex; align-items: center; gap: 6px }
		.rt_q .rt_bt { width: 40px; height: 40px; border: 1px solid #d6dbd8; background: #fff; border-radius: 10px; font-size: 18px; line-height: 1; cursor: pointer; padding: 0; color: #1d2320 }
		.rt_q input.rt_qi { width: 72px; height: 40px; min-height: 40px; padding: 0 4px; margin: 0; text-align: center; border: 1px solid #d6dbd8; border-radius: 10px; font: inherit; font-size: 16px; color: #1d2320; background: #fff; box-sizing: border-box; -moz-appearance: textfield }
		.rt_q input.rt_qi::-webkit-outer-spin-button, .rt_q input.rt_qi::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0 }
		.rt_q .rt_u { font-size: 13px; color: #6b716d; min-width: 18px }
		.rt_m { display: flex; gap: 8px; flex-wrap: wrap; margin: 6px 0 12px }
		.rt_m label { position: relative; border: 1px solid #d6dbd8; border-radius: 10px; padding: 10px 14px; min-height: 44px; cursor: pointer; display: flex; align-items: center; gap: 8px; background: #fff; box-sizing: border-box }
		.rt_m label input { position: absolute; opacity: 0; width: 1px; height: 1px; margin: 0; padding: 0; pointer-events: none }
		.rt_m label i { font-size: 18px; color: #6b716d } .rt_m label:has(input:checked) { border-color: #0c8f59; color: #0c8f59; font-weight: 600; background: #f1faf5 }
		.rt_m label:has(input:checked) i { color: #0c8f59 } .rt_m label:has(input:focus-visible) { outline: 2px solid #0c8f59; outline-offset: 2px }
		.rt_r { width: 100%; max-width: 100%; box-sizing: border-box; border: 1px solid #d6dbd8; border-radius: 10px; padding: 10px 12px; font: inherit; min-height: 44px }
		.rt_t { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; font-size: 18px; padding: 2px 0 } .rt_t b { font-variant-numeric: tabular-nums }
		.rt_note { color: #6b716d; font-size: 13px; margin-top: 4px } .rt_ok { margin-top: 12px }
		.rt_ok.rt_dis { opacity: .5; pointer-events: none }
		@media (max-width: 600px) { .rt_l { grid-template-columns: minmax(0, 1fr) auto } .rt_l .rt_p { grid-column: 1 / -1; text-align: left } }
	</style>
	<div class="bl_c"><div class="head_c or_head rt_hd"><h1><?=t::w('Return', 'Қайтару')?> · № <?=$h(ltrim((string)fun::onum($o), '#'))?></h1></div></div>
	<div class="bl_c rt_w" id="rt" data-csrf="<?=$h(shl::csrf())?>" data-oid="<?=$oid?>" data-debt="<?=$rest?>" data-paid="<?=$paid_now?>">
		<? if (!$can): ?>
			<div class="rt_c"><?=t::w('Nothing to return for this order', 'Бұл тапсырыс бойынша қайтаратын тауар жоқ.')?> <a href="/orders/"><?=t::w('Back', 'Артқа')?></a></div>
		<? else: ?>
		<div class="rt_c">
			<? foreach ($lines as $l): if ($l['left'] <= 0) continue; $wt = $l['kg']; $w = (float)$l['weight']; $ul = un::lbl(un::frac(@$l['punit']) ? $l['punit'] : 'kg');
				// салмақты жол: сан кг-мен, 1 кг бағасы = жол сомасы / сатылған кг; дана: бір дананың бағасы
				$max = $wt ? round($l['left'] * $w, 3) : (int)$l['left']; $per = $wt ? $l['unit'] / $w : $l['unit']; ?>
			<div class="rt_l" data-id="<?=(int)$l['id']?>" data-per="<?=$h(round($per, 4))?>" data-max="<?=$h($max)?>" data-kg="<?=($wt ? 1 : 0)?>">
				<div><div class="rt_n"><?=$h($l['name'])?></div><div class="rt_s"><? if ($wt): ?><?=t::w('i:Sold', 'Сатылды')?> <?=$kgf($l['sold'] * $w)?> <?=$ul?> · <?=t::w('returned', 'қайтарылған')?> <?=$kgf($l['ret'] * $w)?> <?=$ul?> · <?=$m($per)?>/<?=$ul?><? else: ?><?=t::w('i:Sold', 'Сатылды')?> <?=(int)$l['sold']?> · <?=t::w('returned', 'қайтарылған')?> <?=(int)$l['ret']?> · <?=$m($l['unit'])?><? endif ?></div></div>
				<div class="rt_q"><button type="button" class="rt_bt rt_minus" aria-label="−">−</button><input type="text" inputmode="<?=($wt ? 'decimal' : 'numeric')?>" value="0" class="rt_qi" data-num="<?=($wt ? 'kg' : 'qty')?>" data-max="<?=$h($max)?>" aria-label="<?=t::w('Quantity', 'Саны')?>"><button type="button" class="rt_bt rt_plus" aria-label="+">+</button><span class="rt_u"><?=($wt ? $ul : '')?></span></div>
				<div class="rt_p"><span class="rt_ls">0</span> ₸</div>
			</div>
			<? endforeach ?>
		</div>
		<div class="rt_c">
			<div class="rt_s"><?=t::w('Refund method', 'Қайтару түрі')?></div>
			<div class="rt_m"><? foreach ($ms as $k => $nm): ?><label><input type="radio" name="rt_m" value="<?=$k?>" <?=($k == $def ? 'checked' : '')?>><i class="far <?=$mi[$k]?>"></i><span><?=$h($nm)?></span></label><? endforeach ?></div>
			<div class="rt_s"><?=t::w('Reason', 'Себебі')?></div>
			<input class="rt_r" id="rt_reason" maxlength="255" placeholder="<?=t::w('e.g. defective, wrong size', 'Мысалы: ақаулы, өлшемі сай емес')?>">
		</div>
		<div class="rt_c">
			<div class="rt_t"><span><?=t::w('Return total', 'Қайтару сомасы')?></span><b id="rt_tot">0 ₸</b></div>
			<div class="rt_t" id="rt_ref_w"><span><?=t::w('Refund to client', 'Клиентке қайтарылады')?></span><b id="rt_ref">0 ₸</b></div>
			<div class="rt_note" id="rt_dnote"></div>
			<div class="btn rt_ok rt_dis" id="rt_ok"><i class="far fa-undo"></i> <span><?=t::w('Make return', 'Қайтаруды рәсімдеу')?></span></div>
		</div>
		<? endif ?>
		<? if ($prev): ?>
		<div class="rt_c"><div class="rt_s"><?=t::w('Previous returns', 'Бұрынғы қайтарулар')?></div>
			<? foreach ($prev as $p): ?><div class="rt_l" style="grid-template-columns:1fr auto auto"><a href="/orders/return_print.php?id=<?=(int)$p['id']?>" target="_blank" rel="noopener">№<?=(int)$p['number']?></a><span class="rt_s"><?=$h(date('d.m.Y H:i', strtotime($p['ins_dt'])))?> · <?=$h($ms[$p['method']] ?? $p['method'])?></span><b class="rt_p"><?=$m($p['total'])?></b></div><? endforeach ?>
		</div>
		<? endif ?>
	</div>
	<script>
	(function () {
		var box = document.getElementById('rt'); if (!box || !document.getElementById('rt_ok')) return
		var rows = box.querySelectorAll('.rt_l[data-max]'), ok = document.getElementById('rt_ok'), busy = false
		var fmt = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') }
		var num = function (v) { var x = parseFloat(String(v).replace(',', '.').replace(/\s/g, '')); return isFinite(x) && x > 0 ? x : 0 }
		var show = function (q, kg) { return kg ? String(Math.round(q * 1000) / 1000).replace('.', ',') : String(q) }
		function qOf(r, fix) {
			var i = r.querySelector('.rt_qi'), kg = r.getAttribute('data-kg') === '1', max = parseFloat(r.getAttribute('data-max'))
			var q = num(i.value); if (!kg) q = Math.floor(q); q = Math.min(q, max)
			if (fix && i.value !== '' && num(i.value) !== q) i.value = show(q, kg)
			return q
		}
		function calc(fix) {
			var tot = 0, n = 0
			rows.forEach(function (r) {
				var q = qOf(r, fix), max = parseFloat(r.getAttribute('data-max'))
				// соңғы қалдықты толық қайтарса — сома дөңгелектеусіз (сервер де солай санайды)
				var s = Math.round(q * parseFloat(r.getAttribute('data-per')))
				r.querySelector('.rt_ls').textContent = fmt(s); tot += s; n += q
			})
			var debt = +box.getAttribute('data-debt'), off = Math.min(tot, debt), ref = Math.min(tot - off, +box.getAttribute('data-paid'))
			document.getElementById('rt_tot').textContent = fmt(tot) + ' ₸'; document.getElementById('rt_ref').textContent = fmt(ref) + ' ₸'
			document.getElementById('rt_dnote').textContent = off > 0 ? <?=json_encode(t::w('Debt reduced by', 'Қарыз азаяды:'), JSON_UNESCAPED_UNICODE)?> + ' ' + fmt(off) + ' ₸' : ''
			ok.classList.toggle('rt_dis', n <= 0 || busy)
			return n
		}
		box.addEventListener('click', function (e) {
			var b = e.target.closest('.rt_plus, .rt_minus'); if (!b) return
			var r = b.closest('.rt_l'), i = r.querySelector('.rt_qi'), kg = r.getAttribute('data-kg') === '1', max = parseFloat(r.getAttribute('data-max'))
			var step = kg ? 0.1 : 1, q = num(i.value) + (b.classList.contains('rt_plus') ? step : -step)
			q = Math.max(0, Math.min(max, Math.round(q * 1000) / 1000))
			i.value = show(q, kg); calc(true)
		})
		box.addEventListener('input', function () { calc(false) })
		box.addEventListener('change', function () { calc(true) }); calc(true)
		box.addEventListener('focusin', function (e) { if (e.target.classList.contains('rt_qi')) e.target.select() })
		ok.addEventListener('click', function () {
			if (busy || calc(true) <= 0) return
			var f = new FormData(); f.append('csrf', box.getAttribute('data-csrf')); f.append('order_id', box.getAttribute('data-oid'))
			f.append('method', box.querySelector('input[name=rt_m]:checked').value); f.append('reason', document.getElementById('rt_reason').value)
			rows.forEach(function (r) { f.append('qty[' + r.getAttribute('data-id') + ']', qOf(r, false)) })
			busy = true; calc(true)
			fetch('/orders/return_get.php?create', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json() }).then(function (j) {
				if (j.ok) { window.open('/orders/return_print.php?id=' + j.id, 'mywin', 'width=570,height=570,left=250,top=50'); location.href = '/orders/returns.php'; return }
				busy = false; calc(true)
				if (j.code === 'noshift') { var ov = document.getElementById('sh_ov'); if (ov) ov.classList.remove('dsp_n') }
				;(window.mess || alert)(j.msg || <?=json_encode(t::w('Error', 'Қате шықты'), JSON_UNESCAPED_UNICODE)?>)
			}).catch(function () { busy = false; calc(true); (window.mess || alert)(<?=json_encode(t::w('net_err', 'Байланыс қатесі, қайта көріңіз'), JSON_UNESCAPED_UNICODE)?>) })
		})
	})()
	</script>
<? include "../block/footer.php"; ?>
	<? include "../shift/ov.php"; ?>
