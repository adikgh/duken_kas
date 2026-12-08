<? include "../config/core.php";
	// Ішінара қайтару: тапсырыс жолдары мен саны (сатылған − қайтарылған), қайтару түрі, себебі. Сақтау: orders/return_get.php?create
	if (!$user_id) { header('location: /'); exit(); }
	require_once "../config/retail_return.php"; require_once "../config/debt.php"; require_once "../shift/lib.php";
	$menu_name = 'orders';
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
	$m = function ($v) { return number_format((float)$v, 0, '', ' ').' тг'; };
	$oid = (int)@$_GET['id'];
	$o = stk::row("select * from retail_orders where id = ? and company_id = ?", [$oid, (int)$company]);
	$own_br = (int)@$user_right['branch_id'];
	if (!$o || ($own_br && (int)$o['branch_id'] !== $own_br)) { header('location: /orders/'); exit(); }
	$lines = rtn::ok() ? rtn::lines($oid) : [];
	$can = rtn::can($o);
	$def = rtn::def_method($o);
	$rest = dbt::order_rest($oid);
	$paid_now = (int)$o['pay_cash'] + (int)$o['pay_qr'] + (int)$o['pay_transfer'];
	$ms = ['cash' => t::w('Cash', 'Қолма-қол'), 'qr' => 'Kaspi QR', 'transfer' => t::w('Transfer', 'Аударым')];
	$prev = rtn::ok() ? stk::all("select r.id, r.number, r.total, r.refund_sum, r.method, r.ins_dt from retail_return r where r.order_id = ? order by r.id", [$oid]) : [];
?>
<? include "../block/header.php"; ?>
	<style>
		.rt_w { max-width: 900px } .rt_c { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; padding: 12px 16px; margin-bottom: 12px }
		.rt_l { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; gap: 8px 14px; align-items: center; padding: 10px 0; border-top: 1px solid #eef0ed }
		.rt_l:first-child { border-top: 0 } .rt_n { font-weight: 600 } .rt_s { font-size: 13px; color: #6b716d } .rt_p { font-variant-numeric: tabular-nums; text-align: right; min-width: 80px }
		.rt_q { display: flex; align-items: center; gap: 6px } .rt_q button { width: 40px; height: 40px; border: 1px solid #d6dbd8; background: #fff; border-radius: 10px; font-size: 18px; cursor: pointer }
		.rt_q input { width: 56px; height: 40px; text-align: center; border: 1px solid #d6dbd8; border-radius: 10px; font: inherit }
		.rt_m { display: flex; gap: 8px; flex-wrap: wrap; margin: 6px 0 12px } .rt_m label { border: 1px solid #d6dbd8; border-radius: 10px; padding: 10px 14px; min-height: 44px; cursor: pointer; display: flex; align-items: center; gap: 6px }
		.rt_m input { accent-color: #0c8f59 } .rt_m label:has(input:checked) { border-color: #0c8f59; color: #0c8f59; font-weight: 600 }
		.rt_r { width: 100%; max-width: 100%; box-sizing: border-box; border: 1px solid #d6dbd8; border-radius: 10px; padding: 10px 12px; font: inherit; min-height: 44px }
		.rt_t { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; font-size: 18px } .rt_t b { font-variant-numeric: tabular-nums }
		.rt_note { color: #6b716d; font-size: 13px; margin-top: 4px } .rt_ok { margin-top: 12px }
		.rt_ok.rt_dis { opacity: .5; pointer-events: none }
	</style>
	<div class="bl_c"><div class="head_c or_head"><h1><?=t::w('Return', 'Қайтару')?> · #<?=$h(fun::onum($o))?></h1></div></div>
	<div class="bl_c rt_w" id="rt" data-csrf="<?=$h(shl::csrf())?>" data-oid="<?=$oid?>" data-debt="<?=$rest?>" data-paid="<?=$paid_now?>">
		<? if (!$can): ?>
			<div class="rt_c"><?=t::w('Nothing to return for this order', 'Бұл тапсырыс бойынша қайтаратын тауар жоқ.')?> <a href="/orders/"><?=t::w('Back', 'Артқа')?></a></div>
		<? else: ?>
		<div class="rt_c">
			<? foreach ($lines as $l): if ($l['left'] < 1) continue; $wt = (float)$l['weight'] > 0; ?>
			<div class="rt_l" data-id="<?=(int)$l['id']?>" data-unit="<?=$h($l['unit'])?>" data-max="<?=(int)$l['left']?>">
				<div><div class="rt_n"><?=$h($l['name'])?></div><div class="rt_s"><?=t::w('Sold', 'Сатылды')?> <?=(int)$l['sold']?><?=($wt ? ' · '.$h(fun::kg($l['weight'])) : '')?> · <?=t::w('returned', 'қайтарылған')?> <?=(int)$l['ret']?> · <?=$m($l['unit'])?></div></div>
				<div class="rt_q"><button type="button" class="rt_minus">−</button><input type="number" inputmode="numeric" min="0" max="<?=(int)$l['left']?>" value="0" class="rt_qi"><button type="button" class="rt_plus">+</button></div>
				<div class="rt_p"><span class="rt_ls">0</span> тг</div>
			</div>
			<? endforeach ?>
		</div>
		<div class="rt_c">
			<div class="rt_s"><?=t::w('Refund method', 'Қайтару түрі')?></div>
			<div class="rt_m"><? foreach ($ms as $k => $nm): ?><label><input type="radio" name="rt_m" value="<?=$k?>" <?=($k == $def ? 'checked' : '')?>><?=$h($nm)?></label><? endforeach ?></div>
			<div class="rt_s"><?=t::w('Reason', 'Себебі')?></div>
			<input class="rt_r" id="rt_reason" maxlength="255" placeholder="<?=t::w('e.g. defective, wrong size', 'Мысалы: ақаулы, өлшемі сай емес')?>">
		</div>
		<div class="rt_c">
			<div class="rt_t"><span><?=t::w('Return total', 'Қайтару сомасы')?></span><b id="rt_tot">0 тг</b></div>
			<div class="rt_t" id="rt_ref_w"><span><?=t::w('Refund to client', 'Клиентке қайтарылады')?></span><b id="rt_ref">0 тг</b></div>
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
		function calc() {
			var tot = 0, n = 0
			rows.forEach(function (r) {
				var i = r.querySelector('.rt_qi'), max = +r.getAttribute('data-max'), q = Math.max(0, Math.min(max, parseInt(i.value, 10) || 0))
				if (String(q) !== i.value && i.value !== '') i.value = q
				var s = Math.round(q * parseFloat(r.getAttribute('data-unit'))); r.querySelector('.rt_ls').textContent = fmt(s); tot += s; n += q
			})
			var debt = +box.getAttribute('data-debt'), off = Math.min(tot, debt), ref = Math.min(tot - off, +box.getAttribute('data-paid'))
			document.getElementById('rt_tot').textContent = fmt(tot) + ' тг'; document.getElementById('rt_ref').textContent = fmt(ref) + ' тг'
			document.getElementById('rt_dnote').textContent = off > 0 ? <?=json_encode(t::w('Debt reduced by', 'Қарыз азаяды:'), JSON_UNESCAPED_UNICODE)?> + ' ' + fmt(off) + ' тг' : ''
			ok.classList.toggle('rt_dis', n < 1 || busy)
			return n
		}
		box.addEventListener('click', function (e) {
			var b = e.target.closest('.rt_plus, .rt_minus'); if (!b) return
			var i = b.parentNode.querySelector('.rt_qi'); i.value = Math.max(0, (parseInt(i.value, 10) || 0) + (b.classList.contains('rt_plus') ? 1 : -1)); calc()
		})
		box.addEventListener('input', calc); calc()
		ok.addEventListener('click', function () {
			if (busy || calc() < 1) return
			var f = new FormData(); f.append('csrf', box.getAttribute('data-csrf')); f.append('order_id', box.getAttribute('data-oid'))
			f.append('method', box.querySelector('input[name=rt_m]:checked').value); f.append('reason', document.getElementById('rt_reason').value)
			rows.forEach(function (r) { f.append('qty[' + r.getAttribute('data-id') + ']', r.querySelector('.rt_qi').value || 0) })
			busy = true; calc()
			fetch('/orders/return_get.php?create', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json() }).then(function (j) {
				if (j.ok) { window.open('/orders/return_print.php?id=' + j.id, 'mywin', 'width=570,height=570,left=250,top=50'); location.href = '/orders/returns.php'; return }
				busy = false; calc()
				if (j.code === 'noshift') { var ov = document.getElementById('sh_ov'); if (ov) ov.classList.remove('dsp_n') }
				;(window.mess || alert)(j.msg || 'Қате')
			}).catch(function () { busy = false; calc(); (window.mess || alert)('Байланыс қатесі') })
		})
	})()
	</script>
<? include "../block/footer.php"; ?>
	<? include "../shift/ov.php"; ?>
