<? include "../config/core.php";

	// Қарыздар (2026-12-08, Опт): клиентке қарызға берілген тапсырыстар — төленбеген (unpaid) және Аяқталды (4).
	// «Қарызға» батырмасы (orders/get.php?to_debt) не курьер аяқтаған төленбеген жеткізу. Төлегенде orders/get.php?mark_paid.
	if (!$user_id) { header('location: /'); exit(); }
	$menu_name = 'debts';
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
	$m = function ($v) { return number_format((float)$v, 0, '', ' ').' ₸'; };
	$cmp = (int)$company;
	$own_br = (int)@$user_right['branch_id'];
	$q = db::query("select o.id, o.number, o.branch_id, o.total, o.order_type, o.ins_dt, o.upd_dt, o.client_id, o.phone, c.name cname, c.phone cphone
		from retail_orders o left join company_client c on c.id = o.client_id
		where o.company_id = '$cmp' and o.payment_method = 'unpaid' and o.order_status = 4".($own_br ? " and (o.branch_id is null or o.branch_id = '$own_br')" : '')."
		order by o.ins_dt asc limit 2000");
	$cl = []; $all = 0;
	while ($q && $o = mysqli_fetch_assoc($q)) {
		$k = (int)$o['client_id'];
		if (!isset($cl[$k])) $cl[$k] = ['name' => trim((string)$o['cname']), 'phone' => (string)($o['cphone'] ?: $o['phone']), 'sum' => 0, 'from' => $o['ins_dt'], 'orders' => []];
		$cl[$k]['sum'] += (int)$o['total']; $cl[$k]['orders'][] = $o; $all += (int)$o['total'];
	}
	uasort($cl, function ($a, $b) { return $b['sum'] <=> $a['sum']; });
	$days = function ($dt) { return max(0, (int)floor((time() - strtotime($dt)) / 86400)); };

	// Жаңа қарыздар: сатылымда (кассадан) қарызға қалған сома, ішінара төлеммен (config/debt.php). Клиентке бір өтеу, ескіден бастап бөлінеді
	require_once "../config/debt.php"; require_once "../shift/lib.php";
	foreach (dbt::rows($cmp, 0, $own_br) as $d) {
		$k = (int)$d['client_id'];
		if (!isset($cl[$k])) {
			$c = stk::row("select name, phone from company_client where id = ?", [$k]);
			$cl[$k] = ['name' => trim((string)@$c['name']), 'phone' => (string)(@$c['phone'] ?: $d['phone']), 'sum' => 0, 'from' => $d['ins_dt'], 'orders' => []];
		}
		if (strtotime($d['ins_dt']) < strtotime($cl[$k]['from'])) $cl[$k]['from'] = $d['ins_dt'];
		$cl[$k]['new'][] = $d; $cl[$k]['new_sum'] = (int)@$cl[$k]['new_sum'] + (int)$d['rest'];
		$cl[$k]['sum'] += (int)$d['rest']; $all += (int)$d['rest'];
	}
	uasort($cl, function ($a, $b) { return $b['sum'] <=> $a['sum']; });
?>
<? include "../block/header.php"; ?>
	<style>
		.db_w .db_c, .db_w .db_empty { max-width: 900px }
		.db_kpi { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 14px }
		.db_kpi div { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; padding: 12px 16px; min-width: 160px }
		.db_kpi b { display: block; font-size: 22px; font-variant-numeric: tabular-nums } .db_kpi span { color: #6b716d; font-size: 13px }
		.db_kpi .db_red b { color: #b42318 }
		.db_c { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; margin-bottom: 8px }
		.db_c summary { list-style: none; cursor: pointer; display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2px 12px; padding: 12px 16px; min-height: 48px }
		.db_c summary::-webkit-details-marker { display: none }
		.db_n { font-weight: 700 } .db_s { font-weight: 700; color: #b42318; text-align: right; font-variant-numeric: tabular-nums }
		.db_d { font-size: 13px; color: #6b716d } .db_d2 { font-size: 13px; color: #6b716d; text-align: right }
		.db_o { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 10px 16px; border-top: 1px solid #eef0ed }
		.db_o .db_oi { flex: 1; min-width: 160px; font-size: 14px } .db_o .db_oi b { font-variant-numeric: tabular-nums }
		.db_pay { display: flex; gap: 6px; flex-wrap: wrap }
		.db_pay button { border: 1px solid #d6dbd8; background: #fff; border-radius: 10px; padding: 8px 12px; min-height: 40px; font: inherit; font-size: 14px; cursor: pointer }
		.db_pay button:hover { border-color: #0c8f59; color: #0c8f59 } .db_pay button:disabled { opacity: .5; pointer-events: none }
		.db_rp { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; padding: 10px 16px; border-top: 1px solid #eef0ed; background: #fafbfa }
		.db_rp input { width: 130px; min-height: 40px; border: 1px solid #d6dbd8; border-radius: 10px; padding: 0 10px; font: inherit }
		.db_rp .db_pay button { background: #0c8f59; color: #fff; border-color: #0c8f59 } .db_rp .db_pay button:disabled { opacity: .45 }
		.db_left { font-size: 13px; color: #6b716d; font-variant-numeric: tabular-nums } .db_left.db_bad { color: #c0392b } .db_rp .db_full { background: #fff; color: #0c8f59 }
		.db_h { font-size: 13px; color: #6b716d; padding: 6px 16px 10px }
		.db_empty { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; padding: 22px; color: #6b716d }
	</style>
	<div class="bl_c">
		<div class="head_c or_head"><h1><?=t::w('Debts', 'Қарыздар')?></h1></div>
	</div>
	<div class="bl_c db_w">
		<div class="db_kpi">
			<div class="db_red"><b><?=$m($all)?></b><span><?=t::w('Total owed', 'Жалпы қарыз')?></span></div>
			<div><b><?=count($cl)?></b><span><?=t::w('Clients', 'Клиент')?></span></div>
		</div>
		<? if (!$cl): ?><div class="db_empty"><?=t::w('debts_none', 'Қарыз жоқ. Сатылымдар бетінде «Төледі» ▸ «Қарызға» деп берсеңіз, осында шығады.')?></div><? endif ?>
		<? foreach ($cl as $k => $c): ?>
			<details class="db_c">
				<summary>
					<span class="db_n"><?=$h($c['name'] !== '' ? $c['name'] : t::w('No client', 'Клиентсіз'))?></span><span class="db_s"><?=$m($c['sum'])?></span>
					<span class="db_d"><?=$h($c['phone'])?> · <?=count($c['orders']) + count(@$c['new'] ?: [])?> <?=t::w('i:orders', 'тапсырыс')?></span><span class="db_d2"><?=$days($c['from'])?> <?=t::w('i:days', 'күн')?></span>
				</summary>
				<? if (!empty($c['new'])): ?>
					<? foreach ($c['new'] as $o): ?>
						<div class="db_o"><span class="db_oi">#<?=$h(fun::onum($o))?> · <?=$h(date('d.m.Y', strtotime($o['ins_dt'])))?> · <?=$m($o['total'])?> · <?=t::w('i:debt', 'қарыз')?> <b><?=$m($o['rest'])?></b></span>
						<a class="db_pr" href="/orders/order_print.php?orderID=<?=(int)$o['id']?>" target="_blank" rel="noopener"><i class="far fa-print"></i></a></div>
					<? endforeach ?>
					<div class="db_rp" data-client="<?=(int)$k?>" data-rest="<?=(int)$c['new_sum']?>">
						<input type="text" inputmode="numeric" class="db_amt" data-num="money" data-max="<?=(int)$c['new_sum']?>" placeholder="<?=t::w('Amount', 'Сома')?>" autocomplete="off" aria-label="<?=t::w('Repayment amount', 'Өтеу сомасы')?>">
						<button type="button" class="db_full" style="border:1px solid #0c8f59;background:#fff;color:#0c8f59;border-radius:10px;padding:8px 12px;min-height:40px;cursor:pointer;font:inherit;font-size:14px"><?=t::w('Full', 'Толық')?> <?=$m($c['new_sum'])?></button>
						<span class="db_pay db_rpm">
							<button type="button" data-rm="cash"><?=t::w('Cash', 'Қолма-қол')?></button>
							<button type="button" data-rm="qr">Kaspi QR</button>
							<button type="button" data-rm="transfer"><?=t::w('Transfer', 'Аударым')?></button>
						</span>
						<span class="db_left"></span>
					</div>
					<? $hist = dbt::history($cmp, $k, 5); if ($hist): ?><div class="db_h"><?=t::w('Repayments', 'Төлемдер')?>: <? foreach ($hist as $x): ?><?=$h(date('d.m H:i', strtotime($x['ins_dt'])))?> <?=$m($x['amount'])?> (<?=$h($x['method'])?>); <? endforeach ?></div><? endif ?>
				<? endif ?>
				<? foreach ($c['orders'] as $o): ?>
					<div class="db_o" data-id="<?=(int)$o['id']?>">
						<span class="db_oi">#<?=$h(fun::onum($o))?> · <?=$h(date('d.m.Y', strtotime($o['ins_dt'])))?> · <b><?=$m($o['total'])?></b></span>
						<span class="db_pay">
							<button type="button" data-m="cash"><?=t::w('Cash', 'Қолма-қол')?></button>
							<button type="button" data-m="qr">Kaspi QR</button>
							<button type="button" data-m="transfer"><?=t::w('Transfer', 'Аударым')?></button>
							<a class="db_pr" href="/orders/order_print.php?orderID=<?=(int)$o['id']?>" target="_blank" rel="noopener"><i class="far fa-print"></i></a>
						</span>
					</div>
				<? endforeach ?>
			</details>
		<? endforeach ?>
	</div>
	<script>
	var dbCsrf = <?=json_encode(shl::csrf())?>;
	function dbNoShift() { var ov = document.getElementById('sh_ov'); if (ov) ov.classList.remove('dsp_n'); (window.mess || alert)(<?=json_encode(t::w('Open shift to take payment', 'Төлем қабылдау үшін алдымен сменаны ашыңыз'), JSON_UNESCAPED_UNICODE)?>) }
	// Клиент қарызын өтеу (толық не ішінара): сома + төлем түрі
	var dbFmt = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸' }
	function dbUpd(rp) {
		var rest = parseInt(rp.getAttribute('data-rest'), 10) || 0, amt = parseInt(rp.querySelector('.db_amt').value.replace(/\D/g, ''), 10) || 0, l = rp.querySelector('.db_left')
		var ok = amt >= 1 && amt <= rest
		rp.querySelectorAll('.db_rpm button').forEach(function (x) { x.disabled = !ok })
		l.classList.toggle('db_bad', amt > rest)
		l.textContent = !amt ? '' : (amt > rest ? <?=json_encode(t::w('More than debt', 'Сома қарыздан артық'), JSON_UNESCAPED_UNICODE)?> : <?=json_encode(t::w('Debt left', 'Қалған қарыз'), JSON_UNESCAPED_UNICODE)?> + ': ' + dbFmt(rest - amt))
	}
	document.querySelectorAll('.db_rp').forEach(dbUpd)
	document.addEventListener('input', function (e) { if (e.target.classList.contains('db_amt')) dbUpd(e.target.closest('.db_rp')) })
	document.addEventListener('click', function (e) {
		var full = e.target.closest('.db_full')
		if (full) { var rp = full.closest('.db_rp'), a = rp.querySelector('.db_amt'); a.value = rp.getAttribute('data-rest'); dbUpd(rp); a.focus(); return }
		var rb = e.target.closest('.db_rpm button'); if (!rb) return
		var rp = rb.closest('.db_rp'), amt = parseInt(rp.querySelector('.db_amt').value.replace(/\D/g, ''), 10) || 0
		if (amt < 1) { (window.mess || alert)(<?=json_encode(t::w('Enter amount', 'Соманы жазыңыз'), JSON_UNESCAPED_UNICODE)?>); return }
		if (amt > parseInt(rp.getAttribute('data-rest'), 10)) { (window.mess || alert)(<?=json_encode(t::w('More than debt', 'Сома қарыздан артық'), JSON_UNESCAPED_UNICODE)?>); return }
		if (!confirm(<?=json_encode(t::w('Accept payment?', 'Төлемді қабылдаймыз ба?'), JSON_UNESCAPED_UNICODE)?> + ' ' + amt + ' ₸ (' + rb.textContent + ')')) return
		rp.querySelectorAll('button').forEach(function (x) { x.disabled = true })
		var f = new FormData(); f.append('csrf', dbCsrf); f.append('client_id', rp.getAttribute('data-client')); f.append('amount', amt); f.append('method', rb.getAttribute('data-rm'))
		fetch('/debts/get.php?repay', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json() }).then(function (j) {
			if (j.ok) { location.reload(); return }
			rp.querySelectorAll('button').forEach(function (x) { x.disabled = false })
			if (j.code === 'noshift') dbNoShift(); else (window.mess || alert)(j.msg || <?=json_encode(t::w('Error', 'Қате шықты'), JSON_UNESCAPED_UNICODE)?>)
		}).catch(function () { rp.querySelectorAll('button').forEach(function (x) { x.disabled = false }); (window.mess || alert)(<?=json_encode(t::w('net_err', 'Байланыс қатесі, қайта көріңіз'), JSON_UNESCAPED_UNICODE)?>) })
	})
	document.addEventListener('click', function (e) {
		var b = e.target.closest('.db_o .db_pay button'); if (!b) return
		var row = b.closest('.db_o'), oid = row.getAttribute('data-id')
		if (!confirm(<?=json_encode(t::w('Mark as paid?', 'Төленді деп белгілейміз бе?'), JSON_UNESCAPED_UNICODE)?> + ' (' + b.textContent + ')')) return
		row.querySelectorAll('button').forEach(function (x) { x.disabled = true })
		var f = new URLSearchParams(); f.append('order_id', oid); f.append('method', b.getAttribute('data-m'))
		fetch('/orders/get.php?mark_paid', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.text() }).then(function (t) {
			if (/^yes/.test(t.trim())) location.reload()
			else if (t.trim() == 'noshift') { row.querySelectorAll('button').forEach(function (x) { x.disabled = false }); dbNoShift() }
			else { row.querySelectorAll('button').forEach(function (x) { x.disabled = false }); (window.mess || alert)(<?=json_encode(t::w('Error, try again', 'Қате, қайта көріңіз'), JSON_UNESCAPED_UNICODE)?>) }
		})
	})
	</script>
<? include "../block/footer.php"; ?>
<? include "../shift/ov.php"; ?>
