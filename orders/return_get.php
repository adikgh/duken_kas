<? include "../config/core.php";
	// Қайтару құжатын жасау (POST + csrf). Жауап — JSON {ok, id, msg, code}. Смена ашық болуы керек (noshift)
	header('Content-Type: application/json; charset=utf-8');
	$out = function ($ok, $d = []) { exit(json_encode(array_merge(['ok' => $ok], $d), JSON_UNESCAPED_UNICODE)); };
	if (!$user_id) $out(false, ['msg' => 'Кіріңіз']);
	include_once __DIR__.'/log.php';
	require_once "../config/retail_return.php"; require_once "../config/debt.php"; require_once "../shift/lib.php";
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_GET['create'])) $out(false, ['msg' => 'POST']);
	if (!shl::csrf_ok()) $out(false, ['msg' => 'Бетті жаңартып, қайта көріңіз', 'code' => 'csrf']);
	if (!rtn::ok()) $out(false, ['msg' => 'Қайтару кестелері жоқ (006_debt_return.sql)']);
	$sh = shl::ok() ? shl::cur($company, $branch, $user_id) : null;
	if (shl::ok() && !$sh) $out(false, ['msg' => 'Қайтару үшін алдымен сменаны ашыңыз', 'code' => 'noshift']);
	$oid = (int)@$_POST['order_id'];
	$own_br = (int)@$user_right['branch_id'];
	$o = stk::row("select branch_id from retail_orders where id = ? and company_id = ?", [$oid, (int)$company]);
	if (!$o || ($own_br && (int)$o['branch_id'] !== $own_br)) $out(false, ['msg' => 'Чек табылмады']);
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
	if (in_array($method, rtn::METHODS, true) && !paytp::on($company, $method)) $out(false, ['msg' => t::w('This payment type is turned off', 'Бұл төлем түрі өшірулі'), 'code' => 'pay_off']);
	$reason = trim(strip_tags((string)@$_POST['reason']));
	$r = rtn::create($company, $branch, $user_id, $sh ? (int)$sh['id'] : 0, $oid, $qty, $method, $reason, $datetime);
	if ($r['ok']) $out(true, ['id' => $r['id'], 'number' => $r['number'], 'total' => $r['total'], 'refund' => $r['refund'], 'debt_off' => $r['debt_off'], 'cb_back' => $r['cb_back'], 'cb_earn' => $r['cb_earn']]);
	$msg = ['over' => 'Қайтарылатын саны сатылғаннан артық', 'empty' => 'Қайтаратын тауарды таңдаңыз', 'order' => 'Бұл тапсырысты қайтаруға болмайды', 'bad' => 'Қайтару түрін таңдаңыз'];
	$out(false, ['msg' => $msg[$r['err']] ?? 'Қате шықты', 'code' => $r['err']]);
