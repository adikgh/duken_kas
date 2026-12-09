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
	if (isset($R['pick_all'])) { $add = ''; foreach (stk::all("select id from product where company_id = ? and ifnull(arh, 0) = 0 and id in (".(implode(',', array_filter(array_map('intval', explode(',', (string)$R['pick_all'])))) ?: '0').") limit 50", [$cmp]) as $p) $want[(int)$p['id']] = max(1, (int)@$want[(int)$p['id']]); }
	elseif ((int)@$R['pick']) { $add = ''; if ($own($R['pick'])) $want[(int)$R['pick']] = max(1, (int)@$want[(int)$R['pick']]); }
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
	$LV = ['action' => '/labels/', 'opt' => false, 'doc' => 0, 'no_code' => array_column(array_filter($rows, function ($r) { return $r['code'] === '' && $r['id'] > 0; }), 'id'),
		'gen' => '', 'csrf' => '', 'nm' => $nm];
?>
<? include "../block/header.php"; ?>
	<div class="bl_c">
		<div class="head_c or_head"><h1><?=t::w('Print labels', 'Жапсырма басу')?></h1></div>
	</div>
	<div class="bl_c lp_w">
		<? include "../config/label_view.php"; // бет көрінісі админдегі products/labels.php-мен ортақ ?>
	</div>
<? include "../block/footer.php"; ?>
