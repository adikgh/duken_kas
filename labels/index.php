<? include "../config/core.php";

	// Кассадағы «Жапсырма басу» (2026-12-09): баға жапсырмасы / этикетка, профиль мәзірінен ашылады.
	// Админдегі products/labels.php-мен бірдей жапсырма (config/label.php: өлшемдер, HTML, CSS). Тауар іздеп не сканерлеп қосылады.
	// ?test=1 — принтерді тексеретін бір тест жапсырма («Тест жапсырма» батырмасы, тізім бос кезде көрінеді). Форма POST-пен жүреді, базада ештеңе өзгермейді.
	if (!$user_id || !$company) { header('location: /'); exit(); }
	require_once "../config/stock.php"; require_once "../config/barcode.php"; require_once "../config/unit.php"; require_once "../config/label.php";
	$menu_name = 'labels';
	$cmp = (int)$company;
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
	$nm = function ($p) { return trim(strip_tags(html_entity_decode((string)(@$p['name_kz'] ?: @$p['name_ru']), ENT_QUOTES, 'UTF-8'))); };
	$R = $_POST + $_GET;
	$o = lbl::opts($R, false);
	$t = $o['t']; $a4 = $t === 'a4';

	// Тауарлар мен саны: [id => n]
	$want = []; $note = '';
	if (isset($R['ids'])) {
		$nn = (array)@$R['n'];
		foreach (explode(',', (string)$R['ids']) as $id) {
			$id = (int)$id; if ($id <= 0 || isset($want[$id])) continue;
			$want[$id] = isset($nn[$id]) ? max(0, min(500, (int)$nn[$id])) : 1;
			if (count($want) >= 500) break;
		}
	}
	unset($want[(int)@$R['del']]);
	// Іздеп қосу: дәл штрихкод болса бірден, әйтпесе атауы / артикул бойынша. Біреу табылса бірден қосылады
	$cands = []; $add = trim((string)@$R['add']);
	$own = function ($id) use ($cmp) { return (bool)stk::row("select id from product where id = ? and company_id = ? and ifnull(arh, 0) = 0", [(int)$id, $cmp]); };
	if ((int)@$R['pick']) { $add = ''; if ($own($R['pick'])) $want[(int)$R['pick']] = max(1, (int)@$want[(int)$R['pick']]); }
	elseif ($add !== '' && mb_check_encoding($add, 'UTF-8')) {
		$add = mb_substr($add, 0, 80);
		$p = bc::find($cmp, $add); $found = $p ? [$p] : [];
		if (!$found) {
			$lk = '%'.addcslashes($add, '%_\\').'%';
			$found = stk::all("select * from product where company_id = ? and ifnull(arh, 0) = 0 and (name_kz like ? or name_ru like ? or article like ?) order by coalesce(nullif(trim(name_kz), ''), name_ru), id limit 12", [$cmp, $lk, $lk, $lk]);
		}
		if (count($found) === 1) { $id = (int)$found[0]['id']; $want[$id] = isset($want[$id]) ? min(500, $want[$id] + 1) : 1; $add = ''; }
		elseif ($found) $cands = $found;
		else $note = '«'.$add.'» '.t::w('lb:not found', 'бойынша тауар табылмады');
	}

	$old_in = (array)@$R['o']; $rows = [];
	if ($want) {
		$ps = []; foreach (stk::all("select * from product where company_id = ? and id in (".implode(',', array_map('intval', array_keys($want))).")", [$cmp]) as $p) $ps[(int)$p['id']] = $p;
		foreach ($want as $id => $n) if (isset($ps[$id])) {
			$p = $ps[$id]; $codes = array_column(bc::codes($cmp, $id), 'barcode');
			$code = ''; foreach ($codes as $c) if (bc::ean13($c) !== '') { $code = $c; break; } // EAN-13 бар болса соны
			if ($code === '') $code = (string)(@$codes[0] ?: '');
			$old = (int)preg_replace('/\D/', '', (string)@$old_in[$id]);
			$rows[] = ['id' => $id, 'n' => $n, 'name' => $nm($p), 'price' => (int)$p['price'], 'opt' => null, 'kg' => un::frac(@$p['unit']), 'ul' => un::lbl(@$p['unit']),
				'code' => $code, 'art' => trim((string)@$p['article']), 'old' => $old];
		}
	}
	$test = !empty($R['test']) && !$rows; if ($test) $rows = [lbl::sample()];
	$total = array_sum(array_column($rows, 'n'));
	$cname = trim(strip_tags((string)@stk::row("select name from company where id = ?", [$cmp])['name']));
	$no_code = count(array_filter($rows, function ($r) { return $r['code'] === ''; }));
	list($W, $H) = lbl::dims($t);
	$chk = function ($k, $lbl) use ($o) { return '<label class="lp_chk"><input type="checkbox" name="f_'.$k.'" value="1" '.($o[$k] ? 'checked' : '').'> '.$lbl.'</label>'; };
?>
<? include "../block/header.php"; ?>
	<style>
		.lp_w { max-width: 980px }
		.lp_box { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; padding: 16px; margin-bottom: 12px }
		.lp_set { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; margin-bottom: 12px }
		.lp_seg { display: inline-flex; flex-wrap: wrap; border: 1px solid #e6e8e4; border-radius: 10px; overflow: hidden }
		.lp_seg button { min-height: 44px; padding: 0 12px; border: 0; background: #fff; color: #545a56; font: inherit; font-weight: 600; cursor: pointer }
		.lp_seg button + button { border-left: 1px solid #e6e8e4 }
		.lp_seg button.on { background: #e7f5ee; color: #08794b }
		.lp_btn { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 16px; border: 1px solid #d6dbd8; border-radius: 10px; background: #fff; color: #1c1f1d; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none }
		.lp_btn:hover { border-color: #0c8f59; color: #0c8f59 }
		.lp_go { background: #0c8f59; border-color: #0c8f59; color: #fff }
		.lp_test, .lp_small + .lp_go { margin-left: auto } .lp_go:hover { color: #fff; background: #0a7c4d }
		.lp_go:disabled { opacity: .45; pointer-events: none }
		.lp_row { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px }
		.lp_chk { display: inline-flex; align-items: center; gap: 6px; min-height: 40px; padding: 0 13px; border: 1px solid #e6e8e4; border-radius: 999px; background: #fff; color: #545a56; font-size: 14px; font-weight: 600; cursor: pointer; white-space: nowrap; user-select: none }
		.lp_chk input { position: absolute; opacity: 0; pointer-events: none }
		.lp_chk:has(input:checked) { background: #e7f5ee; border-color: #bfe5d2; color: #08794b }
		.lp_chk:has(input:checked)::before { content: "✓"; font-weight: 800 }
		.lp_chk:has(input:focus-visible) { outline: 2px solid #0ea768; outline-offset: 1px }
		.lp_inp { min-height: 44px; border: 1px solid #d6dbd8; border-radius: 10px; padding: 0 12px; font: inherit; background: #fff }
		.lp_add { flex: 1; min-width: 200px; max-width: 460px }
		.lp_small { font-size: 13px; color: #6b716d } .lp_red { color: #b42318 } .lp_warn { color: #8a5a00 }
		.lp_t { display: grid; grid-template-columns: minmax(0, 1fr) auto auto auto; gap: 0; align-items: stretch }
		.lp_t.lp_t_old { grid-template-columns: minmax(0, 1fr) auto auto auto auto }
		.lp_t > div { display: flex; flex-direction: column; justify-content: center; padding: 8px 0 8px 12px; border-top: 1px solid #eef0ed; font-variant-numeric: tabular-nums }
		.lp_t > .lp_nm { padding-left: 0 }
		.lp_t .lp_nm b { display: block; font-weight: 600 } .lp_t .lp_nm span { font-size: 13px; color: #6b716d }
		.lp_t .lp_pr { white-space: nowrap; text-align: right }
		.lp_qty { width: 78px; text-align: right } .lp_oldi { width: 100px; text-align: right }
		.lp_x { border: 0; background: none; color: #9aa19b; cursor: pointer; font-size: 18px; min-width: 40px; min-height: 40px } .lp_x:hover { color: #c62828 }
		.lp_empty { color: #6b716d; padding: 6px 0 }
		.lp_prev { overflow: auto; padding: 16px; background: #f1f3f0; border-radius: 14px }
		@media (max-width: 600px) { .lp_go { margin-left: 0; width: 100% ; justify-content: center } .lp_pr { display: none } }
		<?=lbl::css($t)?>
	</style>
	<div class="bl_c">
		<div class="head_c or_head"><h1><?=t::w('Print labels', 'Жапсырма басу')?></h1></div>
	</div>
	<div class="bl_c lp_w">
		<form class="lp_box lp_form" method="post" action="/labels/">
			<input type="hidden" name="set" value="1">
			<input type="hidden" name="t" value="<?=$h($t)?>">
			<input type="hidden" name="ids" value="<?=$h(implode(',', array_filter(array_column($rows, 'id'))))?>">
			<div class="lp_set">
				<div class="lp_seg" role="group" aria-label="<?=$h(t::w('Label size', 'Жапсырма өлшемі'))?>">
					<? foreach (lbl::SIZES as $k => $s): ?><button type="submit" name="t" value="<?=$k?>" class="<?=($t === $k ? 'on' : '')?>"><?=$s[0]?>×<?=$s[1]?></button><? endforeach ?>
					<button type="submit" name="t" value="a4" class="<?=($a4 ? 'on' : '')?>" title="A4 парақ, 3×8 ценник">A4</button>
				</div>
				<span class="lp_small"><b><?=$total?></b> <?=t::w('lb:labels', 'жапсырма')?></span>
				<? if (!$rows || $test): ?><a class="lp_btn lp_test" href="/labels/?test=1" title="<?=$h(t::w('lb:test_t', 'Принтерді тексеру: бір тест жапсырма басылады'))?>"><i class="fal fa-vial"></i> <?=t::w('lb:Test label', 'Тест жапсырма')?></a><? endif ?>
				<button type="button" class="lp_btn lp_go" <?=($total && $total <= lbl::MAX ? '' : 'disabled')?>><i class="fal fa-print"></i> <?=t::w('lb:Print', 'Басып шығару')?></button>
			</div>
			<div class="lp_row">
				<?=$chk('shop', t::w('lb:Shop name', 'Дүкен атауы'))?><?=$chk('art', t::w('lb:Article', 'Артикул'))?><?=$chk('date', t::w('lb:Date', 'Күні'))?><?=$chk('bc', t::w('lb:Barcode', 'Штрихкод'))?><?=$chk('old', t::w('lb:Old price', 'Ескі баға'))?>
			</div>
			<div class="lp_row">
				<input class="lp_inp lp_add" type="search" name="add" value="<?=$h($cands ? $add : '')?>" placeholder="<?=$h(t::w('lb:add_ph', 'Тауар қосу: атауы, артикул не штрихкод'))?>" autocomplete="off" aria-label="<?=$h(t::w('lb:Add product', 'Тауар қосу'))?>" autofocus>
				<button type="submit" class="lp_btn"><i class="fal fa-plus"></i> <?=t::w('lb:Add', 'Қосу')?></button>
			</div>
			<? if ($cands): ?><div class="lp_row"><? foreach ($cands as $p): ?><button type="submit" name="pick" value="<?=(int)$p['id']?>" class="lp_btn"><?=$h($nm($p))?> · <?=lbl::money($p['price'])?> ₸</button><? endforeach ?></div><? endif ?>
			<? if ($note !== ''): ?><div class="lp_small lp_red" style="padding-bottom:10px"><?=$h($note)?></div><? endif ?>
			<? if ($no_code && $o['bc']): ?><div class="lp_small lp_warn" style="padding-bottom:10px"><?=$no_code?> <?=t::w('lb:no_code', 'тауарда штрихкод жоқ: жапсырмада сызықсыз шығады. Штрихкодты админдегі «Жапсырма басу» бетінде жасауға болады.')?></div><? endif ?>
			<? if ($total > lbl::MAX): ?><div class="lp_small lp_red" style="padding-bottom:10px"><?=t::w('lb:too_many', 'Бір рет 2000 жапсырмаға дейін басылады, санын азайтыңыз.')?></div><? endif ?>
			<? if ($rows && !$test): ?>
			<div class="lp_t<?=($o['old'] ? ' lp_t_old' : '')?>">
				<? foreach ($rows as $r): ?>
					<div class="lp_nm"><b><?=$h($r['name'])?></b><span><?=($r['code'] !== '' ? $h($r['code']) : '—')?></span></div>
					<div class="lp_pr"><?=lbl::money($r['price'])?> ₸<?=($r['kg'] ? '/'.$h($r['ul']) : '')?></div>
					<? if ($o['old']): ?><div><input class="lp_inp lp_oldi" type="text" inputmode="numeric" name="o[<?=$r['id']?>]" value="<?=($r['old'] ?: '')?>" placeholder="<?=$h(t::w('lb:Old price', 'Ескі баға'))?>" aria-label="<?=$h(t::w('lb:Old price', 'Ескі баға'))?>"></div><? endif ?>
					<div><input class="lp_inp lp_qty" type="number" name="n[<?=$r['id']?>]" min="0" max="500" value="<?=$r['n']?>" aria-label="<?=$h(t::w('Qty', 'Саны'))?>"></div>
					<div><button type="submit" name="del" value="<?=$r['id']?>" class="lp_x" aria-label="<?=$h(t::w('Remove', 'Алып тастау'))?>"><i class="fal fa-times"></i></button></div>
				<? endforeach ?>
			</div>
			<? elseif (!$rows): ?><div class="lp_empty"><?=t::w('lb:empty', 'Тауар таңдалмаған. Жоғарыдағы өріске атауын жазыңыз не штрихкодын сканерлеңіз.')?></div><? endif ?>
		</form>

		<? if ($total && $total <= lbl::MAX): ?>
		<div class="lp_prev"><?=lbl::sheet($rows, $o, $cname)?></div>
		<div class="lp_small" style="padding:10px 4px"><?=t::w('lb:hint', 'Басу терезесінде жапсырма принтерін таңдап, қағаз өлшемін')?> <?=($a4 ? 'A4' : $W.'×'.$H.' мм')?>, <?=t::w('lb:hint2', '«Жиектер: жоқ», «Масштаб: 100%» етіңіз.')?></div>
		<? endif ?>
	</div>
	<script>
	(function () {
		var f = document.querySelector('.lp_form');
		var keep = function () { try { sessionStorage.lp_y = window.scrollY } catch (e) {} };
		f.addEventListener('change', function (e) { if (e.target.name !== 'add') { keep(); f.submit() } });
		f.addEventListener('submit', keep);
		try { if (sessionStorage.lp_y) { window.scrollTo(0, +sessionStorage.lp_y); sessionStorage.removeItem('lp_y') } } catch (e) {}
		// Enter (сканер де Enter жібереді) тауар қосады: бірінші submit батырмасы өлшем болғандықтан
		f.elements.add.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); f.submit() } });
		f.querySelectorAll('.lp_oldi').forEach(function (i) { i.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '') }) });
		<?=lbl::print_js('.lp_go', $test)?>
	})();
	</script>
<? include "../block/footer.php"; ?>
