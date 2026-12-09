<? include "../config/core.php";
	// Қарыз өтеу (POST + csrf): ?repay → client_id, amount, method (cash/qr/transfer). Жауап — JSON. Смена ашық болуы керек (noshift)
	header('Content-Type: application/json; charset=utf-8');
	$out = function ($ok, $d = []) { exit(json_encode(array_merge(['ok' => $ok], $d), JSON_UNESCAPED_UNICODE)); };
	if (!$user_id) $out(false, ['msg' => 'Кіріңіз']);
	require_once "../config/debt.php"; require_once "../shift/lib.php"; require_once "../config/inp.php";
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_GET['repay'])) $out(false, ['msg' => 'POST']);
	if (!shl::csrf_ok()) $out(false, ['msg' => 'Бетті жаңартып, қайта көріңіз', 'code' => 'csrf']);
	if (!dbt::ok()) $out(false, ['msg' => 'Қарыз кестелері жоқ (006_debt_return.sql)']);
	if (!paytp::debt_on($company)) $out(false, ['msg' => t::w('Debt sales are turned off', 'Қарызға сату өшірулі'), 'code' => 'debt_off']);
	$sh = shl::ok() ? shl::cur($company, $branch, $user_id) : null;
	if (shl::ok() && !$sh) $out(false, ['msg' => 'Қарыз қабылдау үшін алдымен сменаны ашыңыз', 'code' => 'noshift']);
	$cid = (int)@$_POST['client_id'];
	$amt = (int)inp::int(@$_POST['amount']); // әріп не таңба болса 0 → қате
	$m = (string)@$_POST['method'];
	if (!stk::row("select id from company_client where id = ? and company_id = ?", [$cid, (int)$company])) $out(false, ['msg' => 'Клиент табылмады']);
	if (in_array($m, dbt::METHODS, true) && !paytp::on($company, $m)) $out(false, ['msg' => t::w('This payment type is turned off', 'Бұл төлем түрі өшірулі'), 'code' => 'pay_off']);
	if ($amt < 1 || !in_array($m, dbt::METHODS, true)) $out(false, ['msg' => 'Соманы жазыңыз және төлем түрін таңдаңыз']);
	$e = dbt::repay($company, $branch, $user_id, $sh ? (int)$sh['id'] : 0, $cid, $amt, $m, $datetime);
	if ($e === '') $out(true, ['rest' => dbt::client_rest($company, $cid)]);
	$out(false, ['msg' => $e === 'over' ? 'Сома қарыздан артық' : 'Қате шықты', 'code' => $e]);
