<? include "../config/core.php";
	// Қайтару құжатын жасау (POST + csrf). Жауап — JSON {ok, id, msg, code}. Смена ашық болуы керек (noshift)
	header('Content-Type: application/json; charset=utf-8');
	$out = function ($ok, $d = []) { exit(json_encode(array_merge(['ok' => $ok], $d), JSON_UNESCAPED_UNICODE)); };
	if (!$user_id) $out(false, ['msg' => t::w('Please sign in', 'Кіріңіз')]);
	include_once __DIR__.'/log.php';
	require_once "../config/retail_return.php"; require_once "../config/debt.php"; require_once "../shift/lib.php";
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_GET['create'])) $out(false, ['msg' => 'POST']);
	if (!shl::csrf_ok()) $out(false, ['msg' => t::w('Refresh the page and try again', 'Бетті жаңартып, қайта көріңіз'), 'code' => 'csrf']);
	if (!rtn::ok()) $out(false, ['msg' => t::w('Return tables missing', 'Қайтару кестелері жоқ').' (006_debt_return.sql)']);
	$sh = shl::ok() ? shl::cur($company, $branch, $user_id) : null;
	if (shl::ok() && !$sh) $out(false, ['msg' => t::w('Open shift to make a return', 'Қайтару үшін алдымен сменаны ашыңыз'), 'code' => 'noshift']);
	$oid = (int)@$_POST['order_id'];
	$own_br = (int)@$user_right['branch_id'];
	$o = stk::row("select branch_id from retail_orders where id = ? and company_id = ?", [$oid, (int)$company]);
	if (!$o || ($own_br && (int)$o['branch_id'] !== $own_br)) $out(false, ['msg' => t::w('Receipt not found', 'Чек табылмады')]);
	// Дана жолы — бүтін сан; салмақты жол — кг келеді (үтір не нүкте), жолдың үлесіне айналады: кг / сатылған кг
	$ln = []; foreach (rtn::lines($oid) as $l) $ln[(int)$l['id']] = $l;
	$qty = [];
	foreach ((array)@$_POST['qty'] as $k => $v) {
		$k = (int)$k; $l = $ln[$k] ?? null; if (!$l) continue;
		$v = (float)str_replace([',', ' '], ['.', ''], (string)$v);
		if ($v <= 0) continue;
		if ($l['kg']) { $w = (float)$l['weight']; $kg_left = $l['left'] * $w; $qty[$k] = $v >= $kg_left - 0.0005 ? $l['left'] : round($v / $w, 4); }
		else $qty[$k] = (int)$v == $v ? (int)$v : $v + 1e9; // бөлшек дана — 'over' қатесі
	}
	$method = (string)@$_POST['method'];
	$reason = trim(strip_tags((string)@$_POST['reason']));
	$r = rtn::create($company, $branch, $user_id, $sh ? (int)$sh['id'] : 0, $oid, $qty, $method, $reason, $datetime);
	if ($r['ok']) $out(true, ['id' => $r['id'], 'number' => $r['number'], 'total' => $r['total'], 'refund' => $r['refund'], 'debt_off' => $r['debt_off'], 'cb_back' => $r['cb_back'], 'cb_earn' => $r['cb_earn']]);
	$msg = ['over' => t::w('Return quantity exceeds sold', 'Қайтарылатын саны сатылғаннан артық'), 'empty' => t::w('Choose products to return', 'Қайтаратын тауарды таңдаңыз'), 'order' => t::w('This order cannot be returned', 'Бұл тапсырысты қайтаруға болмайды'), 'bad' => t::w('Choose return method', 'Қайтару түрін таңдаңыз')];
	$out(false, ['msg' => $msg[$r['err']] ?? t::w('Error', 'Қате шықты'), 'code' => $r['err']]);
