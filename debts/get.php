<? include "../config/core.php";
	// Қарыз өтеу (POST + csrf): ?repay → client_id, amount, method (cash/qr/transfer). Жауап — JSON. Смена ашық болуы керек (noshift)
	header('Content-Type: application/json; charset=utf-8');
	$out = function ($ok, $d = []) { exit(json_encode(array_merge(['ok' => $ok], $d), JSON_UNESCAPED_UNICODE)); };
	if (!$user_id) $out(false, ['msg' => t::w('Please sign in', 'Кіріңіз')]);
	require_once "../config/debt.php"; require_once "../shift/lib.php"; require_once "../config/inp.php";
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_GET['repay'])) $out(false, ['msg' => 'POST']);
	if (!shl::csrf_ok()) $out(false, ['msg' => t::w('Refresh the page and try again', 'Бетті жаңартып, қайта көріңіз'), 'code' => 'csrf']);
	if (!dbt::ok()) $out(false, ['msg' => t::w('Debt tables missing', 'Қарыз кестелері жоқ') . ' (006_debt_return.sql)']);
	$sh = shl::ok() ? shl::cur($company, $branch, $user_id) : null;
	if (shl::ok() && !$sh) $out(false, ['msg' => t::w('Open shift to take debt payment', 'Қарыз қабылдау үшін алдымен сменаны ашыңыз'), 'code' => 'noshift']);
	$cid = (int)@$_POST['client_id'];
	$amt = (int)inp::int(@$_POST['amount']); // әріп не таңба болса 0 → қате
	$m = (string)@$_POST['method'];
	if (!stk::row("select id from company_client where id = ? and company_id = ?", [$cid, (int)$company])) $out(false, ['msg' => t::w('Client not found', 'Клиент табылмады')]);
	if ($amt < 1 || !in_array($m, dbt::METHODS, true)) $out(false, ['msg' => t::w('Enter amount and choose payment type', 'Соманы жазыңыз және төлем түрін таңдаңыз')]);
	$e = dbt::repay($company, $branch, $user_id, $sh ? (int)$sh['id'] : 0, $cid, $amt, $m, $datetime);
	if ($e === '') $out(true, ['rest' => dbt::client_rest($company, $cid)]);
	$out(false, ['msg' => $e === 'over' ? t::w('More than debt', 'Сома қарыздан артық') : t::w('Error', 'Қате шықты'), 'code' => $e]);
