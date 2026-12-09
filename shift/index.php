<? include "../config/core.php";

	//
	if (!$user_id) header('location: /');

	include __DIR__.'/lib.php';
	$money = function($n) { return number_format((int)$n, 0, '', ' ').' ₸'; };
	$h = function($v) { return shl::h($v); };

	// Смена: 005_shift_cash.sql бар болса — ашу/жабу (бастапқы ақша, енгізу/алу), болмаса ескі жасырын смена
	$cash_mode = shl::ok();
	$cur = null; $s = null; $moves = []; $history = [];
	$has_shift = mysqli_num_rows(db::query("SHOW TABLES LIKE 'retail_shifts'")) > 0
		&& mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_shifts` LIKE 'company_id'")) > 0;

	if ($cash_mode) {
		$sh_end = date('Y-m-d H:i:s');
		$cur = shl::cur($company, $branch, $user_id);
		if ($cur) { $s = shl::snap($cur, $sh_end); $moves = shl::moves($cur['id']); }
		$history = stk::all("select * from retail_shifts where company_id = ? and branch_id = ? and status = 'closed' and close_dt is not null order by close_dt desc, id desc limit 10", [(int)$company, (int)$branch]);
	} else {
		// Смена: соңғы жабылған сменадан (не бүгінгі жұмыс күнінің басынан) қазірге дейін
		include_once __DIR__.'/calc.php';
		$sh_start = $start_cdate;
		$last_shift = null;
		if ($has_shift) {
			$last_shift = mysqli_fetch_assoc(db::query("select * from retail_shifts where company_id = '$company' and branch_id = '$branch' and user_id = '$user_id' and close_dt is not null order by close_dt desc limit 1"));
			if ($last_shift && $last_shift['close_dt'] > $sh_start) $sh_start = $last_shift['close_dt'];
		}
		$sh_end = date('Y-m-d H:i:s');
		$s = shift_calc($company, $branch, $user_id, $sh_start, $sh_end);
		if ($has_shift) {
			$q = db::query("select * from retail_shifts where company_id = '$company' and branch_id = '$branch' and user_id = '$user_id' and close_dt is not null order by close_dt desc limit 10");
			while ($r = mysqli_fetch_assoc($q)) $history[] = $r;
		}
	}

	// site setting
	$menu_name = 'shift';
	$css = [];
	$js = [];
?>
<? include "../block/header.php"; ?>

	<div class="flex_clm_rev">
		<div class="bl_c">
			<div class="sh_c">

<? if ($cash_mode && !$cur): // ---------- смена ашық емес: ашу ---------- ?>
				<div class="sh_card">
					<div class="sh_hd">
						<div>
							<h4><i class="fal fa-cash-register"></i> <?=t::w('Open shift title', 'Сменаны ашу')?></h4>
							<p><?=t::w('No open shift', 'Ашық смена жоқ. Сату үшін сменаны ашыңыз.')?></p>
						</div>
						<div class="sh_user"><i class="fal fa-user"></i> <?=$h(@$user['name'])?> <?=$h(@$user['surname'])?></div>
					</div>
					<div style="margin-top:20px"><? include __DIR__.'/open_form.php'; ?></div>
				</div>

<? elseif ($cash_mode): // ---------- ашық смена ---------- ?>
				<div class="sh_card" id="sh_cur" data-csrf="<?=$h(shl::csrf())?>" data-exp="<?=(int)$s['expected']?>">
					<div class="sh_hd">
						<div>
							<h4><i class="fal fa-cash-register"></i> <?=t::w('Shift is open', 'Ашық смена')?> №<?=(int)$cur['number']?></h4>
							<p><?=t::w('Opened', 'Ашылды')?>: <?=date('d.m.Y H:i', strtotime($cur['ins_dt']))?></p>
						</div>
						<div class="sh_user"><i class="fal fa-user"></i> <?=$h(@$user['name'])?> <?=$h(@$user['surname'])?></div>
					</div>
					<div class="sh_hd_b">
						<a class="sh_x" href="/shift/report.php?x" target="_blank"><i class="fal fa-print"></i> <?=t::w('X report', 'X-есеп')?></a>
					</div>

					<div class="sh_grid">
						<div class="sh_i sh_i_main"><span><?=t::w('Cash in drawer expected', 'Кассада болуы тиіс қолма-қол')?></span><b class="sh_exp"><?=$money($s['expected'])?></b></div>
						<div class="sh_i"><span><?=t::w('Total received', 'Менің қабылдаған ақшам')?></span><b><?=$money($s['my'])?></b></div>
						<div class="sh_i"><span><?=t::w('Cash', 'Қолма-қол')?></span><b><?=$money($s['cash'])?></b></div>
						<div class="sh_i"><span>Kaspi QR</span><b><?=$money($s['qr'])?></b></div>
						<div class="sh_i"><span><?=t::w('Card', 'Карта')?></span><b><?=$money($s['transfer'])?></b></div>
						<? if (!empty($s['bank'])): ?><div class="sh_i"><span><?=t::w('Bank transfer', 'Аударым')?></span><b><?=$money($s['bank'])?></b></div><? endif ?>
					</div>

					<div class="sh_sub"><?=t::w('Cash drawer', 'Кассадағы қолма-қол')?></div>
					<div class="sh_rows">
						<div class="sh_row"><span><?=t::w('Opening cash', 'Бастапқы ақша')?></span><span></span><b><?=$money($s['opening'])?></b></div>
						<div class="sh_row"><span><?=t::w('Cash sales', 'Қолма-қол сатылым')?></span><span><?=(int)$s['cnt']?> <?=t::w('pcs', 'дана')?></span><b>+<?=$money($s['cash'])?></b></div>
						<? if ($s['debt_cash']): ?><div class="sh_row sh_row_m"><span><?=t::w('incl. debt payments', 'оның ішінде қарыз төлемі')?></span><span></span><b><?=$money($s['debt_cash'])?></b></div><? endif ?>
						<div class="sh_row"><span><?=t::w('Cash returns', 'Қолма-қол қайтарулар')?></span><span></span><b>−<?=$money($s['cash_ret'])?></b></div>
						<? if (!empty($s['ret_qr'])): ?><div class="sh_row sh_row_m"><span><?=t::w('Returns via Kaspi QR (not from the drawer)', 'QR-мен қайтарулар (кассадан емес)')?></span><span></span><b><?=$money($s['ret_qr'])?></b></div><? endif ?>
						<? if (!empty($s['ret_bank'])): ?><div class="sh_row sh_row_m"><span><?=t::w('Returns via bank transfer (not from the drawer)', 'Аударыммен қайтарулар (кассадан емес)')?></span><span></span><b><?=$money($s['ret_bank'])?></b></div><? endif ?>
						<? if (!empty($s['ret_transfer'])): ?><div class="sh_row sh_row_m"><span><?=t::w('Returns to card (not from the drawer)', 'Картаға қайтарулар (кассадан емес)')?></span><span></span><b><?=$money($s['ret_transfer'])?></b></div><? endif ?>
						<div class="sh_row"><span><?=t::w('Cash in', 'Енгізілді')?></span><span></span><b>+<?=$money($s['in'])?></b></div>
						<div class="sh_row"><span><?=t::w('Cash out', 'Алынды')?></span><span></span><b>−<?=$money($s['out'])?></b></div>
						<div class="sh_row sh_row_t"><span><?=t::w('Expected cash', 'Болуы тиіс')?></span><span></span><b><?=$money($s['expected'])?></b></div>
						<? if ($s['off']): ?>
							<div class="sh_row sh_row_m"><span><?=t::w('Cancelled sales', 'Бас тартылған сатылымдар')?></span><span><?=(int)$s['off']?> <?=t::w('pcs', 'дана')?></span><b>—</b></div>
						<? endif ?>
					</div>
				</div>

				<div class="sh_card">
					<div class="sh_sub" style="margin-top:0"><?=t::w('Cash in/out', 'Ақша енгізу / алу')?></div>
					<div class="sh_mv_f" id="sh_mv">
						<div class="sh_mv_t">
							<label><input type="radio" name="sh_t" value="in"><?=t::w('Put cash in', 'Енгізу')?></label>
							<label class="sh_out"><input type="radio" name="sh_t" value="out" checked><?=t::w('Take cash out', 'Алу')?></label>
						</div>
						<div class="form_im">
							<div class="form_span"><?=t::w('Category', 'Санат')?></div>
							<select class="form_txt sh_c_cat"><? foreach (shl::CATS as $c): ?><option value="<?=$h($c)?>"><?=$h($c)?></option><? endforeach ?></select>
						</div>
						<div class="form_im">
							<div class="form_span"><?=t::w('Amount', 'Сома')?></div>
							<input type="text" inputmode="numeric" autocomplete="off" class="form_txt sh_c_amt" placeholder="0">
							<i class="fal fa-coins form_icon"></i>
						</div>
						<div class="form_im">
							<div class="form_span"><?=t::w('Note', 'Түсініктеме')?></div>
							<input type="text" autocomplete="off" maxlength="255" class="form_txt sh_c_com">
							<i class="fal fa-comment-alt form_icon"></i>
						</div>
						<div class="btn sh_c_btn"><i class="far fa-check"></i><span><?=t::w('Save', 'Сақтау')?></span></div>
					</div>
					<? if ($moves): ?>
						<div class="sh_sub"><?=t::w('Movements', 'Қозғалыстар')?></div>
						<div class="sh_rows">
							<? foreach ($moves as $m): ?>
								<div class="sh_row">
									<span><?=date('H:i', strtotime($m['ins_dt']))?> · <?=$h($m['category'])?><? if ($m['comment'] !== ''): ?> · <?=$h($m['comment'])?><? endif ?></span>
									<span></span>
									<b class="<?=($m['type'] == 'in' ? 'sh_pos' : 'sh_neg')?>"><?=($m['type'] == 'in' ? '+' : '−')?><?=$money($m['amount'])?></b>
								</div>
							<? endforeach ?>
						</div>
					<? endif ?>
				</div>

				<div class="sh_card sh_close" id="sh_cl" style="margin-top:16px;border-top:0">
					<div class="sh_sub" style="margin-top:0"><?=t::w('Close shift', 'Сменаны жабу')?></div>
					<div class="form_im">
						<div class="form_span"><?=t::w('Counted cash', 'Санап тапсырылған қолма-қол')?></div>
						<input type="text" inputmode="numeric" autocomplete="off" class="form_txt sh_counted" value="<?=(int)$s['expected']?>">
						<i class="fal fa-coins form_icon"></i>
					</div>
					<details class="sh_cnt">
						<summary><?=t::w('Bill counter', 'Купюра санауышы')?></summary>
						<div class="sh_cnt_g">
							<? foreach (shl::DENOMS as $d): ?>
								<label class="sh_cnt_i"><b><?=number_format($d, 0, '', ' ')?></b><input type="text" inputmode="numeric" class="sh_dn" data-d="<?=$d?>" placeholder="0"><em>0</em></label>
							<? endforeach ?>
							<div class="sh_cnt_s"><?=t::w('Counter total', 'Жиыны')?>: <span class="sh_cnt_sum">0</span> ₸</div>
						</div>
					</details>
					<div class="sh_diff"><span><?=t::w('Difference', 'Айырма')?></span><b class="sh_diff_v">0 ₸</b></div>
					<div class="form_im" style="margin-top:14px">
						<div class="form_span"><?=t::w('Shift note', 'Түсініктеме (міндетті емес):')?></div>
						<input type="text" class="form_txt sh_comment" placeholder="<?=t::w('Shift comment example', 'Мысалы: кассада 2 000 ₸ артық')?>">
						<i class="fal fa-comment-alt form_icon"></i>
					</div>
					<div class="btn sh_close_btn"><i class="far fa-check"></i><span><?=t::w('Close shift', 'Сменаны жабу')?></span></div>
				</div>

<? elseif ($has_shift): // ---------- ескі жасырын смена (005 қолданылмаған база) ---------- ?>
				<div class="sh_card">
					<div class="sh_hd">
						<div>
							<h4><i class="fal fa-cash-register"></i> <?=t::w('Current shift', 'Ағымдағы смена')?></h4>
							<p><?=date('d.m.Y H:i', strtotime($sh_start))?> — <?=date('d.m.Y H:i', strtotime($sh_end))?></p>
						</div>
						<div class="sh_user"><i class="fal fa-user"></i> <?=$h(@$user['name'])?> <?=$h(@$user['surname'])?></div>
					</div>

					<div class="sh_grid">
						<div class="sh_i sh_i_main"><span><?=t::w('My received money', 'Менің қабылдаған ақшам')?></span><b><?=$money($s['my'])?></b></div>
						<div class="sh_i"><span><?=t::w('Cash', 'Қолма-қол')?></span><b><?=$money($s['cash'])?></b></div>
						<div class="sh_i"><span>Kaspi QR</span><b><?=$money($s['qr'])?></b></div>
						<div class="sh_i"><span><?=t::w('Card', 'Карта')?></span><b><?=$money($s['transfer'])?></b></div>
						<? if (!empty($s['bank'])): ?><div class="sh_i"><span><?=t::w('Bank transfer', 'Аударым')?></span><b><?=$money($s['bank'])?></b></div><? endif ?>
					</div>

					<div class="sh_sub"><?=t::w('Where from', 'Қайдан түсті')?></div>
					<div class="sh_rows">
						<div class="sh_row">
							<span><?=t::w('Sales', 'Сатылымдар')?></span>
							<span><?=(int)$s['cnt']?> <?=t::w('pcs', 'дана')?></span>
							<b><?=$money($s['my'])?></b>
						</div>
						<? if ($s['off']): ?>
							<div class="sh_row sh_row_m">
								<span><?=t::w('Cancelled sales', 'Бас тартылған сатылымдар')?></span>
								<span><?=(int)$s['off']?> <?=t::w('pcs', 'дана')?></span>
								<b>—</b>
							</div>
						<? endif ?>
					</div>

					<div class="sh_close">
						<div class="form_im">
							<div class="form_span"><?=t::w('Shift note', 'Түсініктеме (міндетті емес):')?></div>
							<input type="text" class="form_txt sh_comment" placeholder="<?=t::w('Shift comment example', 'Мысалы: кассада 2 000 ₸ артық')?>">
							<i class="fal fa-comment-alt form_icon"></i>
						</div>
						<div class="btn sh_close_btn sh_close_old" data-start="<?=$sh_start?>" data-end="<?=$sh_end?>"><i class="far fa-check"></i><span><?=t::w('Close shift', 'Сменаны жабу')?></span></div>
					</div>
				</div>
<? else: ?>
				<div class="sh_card"><div class="pre_note"><?=t::w('Shift SQL needed', 'Сменаны жабу үшін базаға retail_shifts бағандарын қосу керек.')?></div></div>
<? endif ?>

				<? if ($history): ?>
					<div class="sh_card">
						<div class="sh_sub" style="margin-top:0"><?=t::w('Closed shifts', 'Жабылған сменалар')?></div>
						<div class="sh_rows">
							<? foreach ($history as $r): $hu = fun::user($r['user_id']); ?>
								<div class="sh_row">
									<span><? if ($cash_mode && $r['z_number']): ?>Z<?=(int)$r['z_number']?> · <? endif ?><?=date('d.m H:i', strtotime($r['ins_dt']))?> — <?=date('d.m H:i', strtotime($r['close_dt']))?></span>
									<span><?=$h(@$hu['name'])?> · <?=(int)$r['orders_cnt']?> <?=t::w('pcs', 'дана')?></span>
									<b><?=$money($r['totol'])?><? if ($cash_mode && $r['diff'] !== null && (int)$r['diff'] !== 0): ?> <small class="<?=((int)$r['diff'] > 0 ? 'sh_pos' : 'sh_neg')?>">(<?=$h(shl::signed($r['diff']))?>)</small><? endif ?></b>
									<? if ($cash_mode && $r['z_number']): ?><a href="/shift/report.php?z=<?=(int)$r['id']?>" target="_blank" title="Z"><i class="fal fa-print"></i></a><? endif ?>
								</div>
								<? if ($r['comment']): ?><div class="sh_row_c"><?=$h($r['comment'])?></div><? endif ?>
							<? endforeach ?>
						</div>
					</div>
				<? endif ?>

			</div>
		</div>
	</div>

	<script>
		function shMsg(m){ (window.mess || alert)(m) }
		function shNum(v){ return parseInt(String(v).replace(/\D/g, ''), 10) || 0 }
		function shFmt(n){ return (n < 0 ? '−' : '') + String(Math.abs(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸' }
		function shPost(url, data, ok, btn, warn){
			var f = new FormData(); for (var k in data) f.append(k, data[k])
			if (btn) btn.classList.add('sh_busy')
			fetch(url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function(r){ return r.json() }).then(function(j){
				if (j.ok) ok(j); else if (j.warn && warn) { if (btn) btn.classList.remove('sh_busy'); warn(j) } else { if (btn) btn.classList.remove('sh_busy'); shMsg(j.msg || 'Қате шықты') }
			}).catch(function(){ if (btn) btn.classList.remove('sh_busy'); shMsg('Қате шықты') })
		}
<? if ($cash_mode && $cur): ?>
		(function(){
			var cur = document.getElementById('sh_cur'), csrf = cur.getAttribute('data-csrf'), exp = parseInt(cur.getAttribute('data-exp'), 10) || 0
			var cnt = document.getElementById('sh_cl'), counted = cnt.querySelector('.sh_counted'), dv = cnt.querySelector('.sh_diff'), dvv = cnt.querySelector('.sh_diff_v')

			function diff(){
				var d = shNum(counted.value) - exp
				dvv.textContent = (d > 0 ? '+' : '') + shFmt(d) + (d > 0 ? ' (артық)' : (d < 0 ? ' (кем)' : ''))
				dv.className = 'sh_diff' + (d > 0 ? ' sh_d_pos' : (d < 0 ? ' sh_d_neg' : ''))
			}
			counted.addEventListener('input', diff); diff()

			// купюра санауышы: қосынды «санап тапсырылған» өрісіне түседі
			var dn = cnt.querySelectorAll('.sh_dn')
			function recount(){
				var sum = 0
				dn.forEach(function(i){ var n = shNum(i.value), s = n * i.getAttribute('data-d'); sum += s; i.parentNode.querySelector('em').textContent = n ? shFmt(s) : '0' })
				cnt.querySelector('.sh_cnt_sum').textContent = String(sum).replace(/\B(?=(\d{3})+(?!\d))/g, ' ')
				if (sum > 0) { counted.value = sum; diff() }
			}
			dn.forEach(function(i){ i.addEventListener('input', recount) })

			// ақша енгізу / алу
			document.querySelector('.sh_c_btn').addEventListener('click', function(){
				var b = this, box = document.getElementById('sh_mv'); if (b.classList.contains('sh_busy')) return
				var d = { csrf: csrf, type: box.querySelector('input[name=sh_t]:checked').value, category: box.querySelector('.sh_c_cat').value,
					amount: box.querySelector('.sh_c_amt').value, comment: box.querySelector('.sh_c_com').value }
				// кассадағыдан көп алынса сервер ескертеді (warn), растаса confirm=1 қосып қайта жібереміз
				shPost('/shift/get.php?cash', d, function(){ location.reload() }, b, function(j){
					ask(j.msg, function(){ d.confirm = '1'; shPost('/shift/get.php?cash', d, function(){ location.reload() }, b) }, { danger: true })
				})
			})

			// жабу
			document.querySelector('.sh_close_btn').addEventListener('click', function(){
				var b = this; if (b.classList.contains('sh_busy')) return
				ask(<?=json_encode(t::w('Close shift confirm', 'Сменаны жабасыз ба?'), JSON_UNESCAPED_UNICODE)?>, function(){
					var den = {}; dn.forEach(function(i){ var n = shNum(i.value); if (n) den[i.getAttribute('data-d')] = n })
					shPost('/shift/get.php?close', { csrf: csrf, counted: counted.value, comment: cnt.querySelector('.sh_comment').value, denoms: JSON.stringify(den) },
						function(j){ location.href = '/shift/report.php?z=' + j.id }, b)
				})
			})
		})()
<? elseif (!$cash_mode && $has_shift): ?>
		document.querySelector('.sh_close_old').addEventListener('click', function(){
			var btn = this
			if (btn.classList.contains('sh_busy')) return
			ask(<?=json_encode(t::w('Close shift confirm', 'Сменаны жабасыз ба?'), JSON_UNESCAPED_UNICODE)?>, function(){
				btn.classList.add('sh_busy')
				var f = new FormData(); f.append('start', btn.getAttribute('data-start')); f.append('end', btn.getAttribute('data-end')); f.append('comment', document.querySelector('.sh_comment').value)
				fetch('/shift/get.php?close', { method: 'POST', body: f, credentials: 'same-origin' }).then(function(r){ return r.text() }).then(function(data){
					if (data == 'yes') { shMsg(<?=json_encode(t::w('Shift closed', 'Смена жабылды'), JSON_UNESCAPED_UNICODE)?>); setTimeout(function(){ location.reload() }, 600) }
					else { btn.classList.remove('sh_busy'); shMsg(<?=json_encode(t::w('Error', 'Қате шықты'), JSON_UNESCAPED_UNICODE)?>) }
				}).catch(function(){ btn.classList.remove('sh_busy'); shMsg(<?=json_encode(t::w('Error', 'Қате шықты'), JSON_UNESCAPED_UNICODE)?>) })
			})
		})
<? endif ?>
	</script>

<? include "../block/footer.php"; ?>
