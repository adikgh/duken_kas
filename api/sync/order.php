<?php
	// Жаңа касса (kassa-win) үшін ескі заказды табу (тек онлайн), қайтару жасау үшін: заказ, жолдары (uuid-імен),
	// әр жолдың қайтарылған/қалған саны, бұрынғы қайтару құжаттары. Тек құрылғының компаниясы мен точкасы.
	// {"uuid": "..."}, {"rcode": "926..."} не {"number": 12, "date": "2026-12-09"}. Күн — жұмыс күні (06:00-ден келесі 06:00-ге дейін, нөмір сол күні басталады),
	// табылмаса — күнтізбелік күн. Бірнеше заказ шықса — order: null, many: [қысқа тізім] (касса таңдатып, uuid-пен қайта сұрайды).
	// Заказда не жолда uuid жоқ болса (веб-касса), осында беріледі: касса push returns-те order_uuid / order_product_uuid ретінде жібереді.
	require __DIR__.'/lib.php';
	require_once __DIR__.'/../../config/stock.php';
	require_once __DIR__.'/../../config/debt.php';
	require_once __DIR__.'/../../config/retail_return.php';
	require_once __DIR__.'/../../config/rcode.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	$branch = (int)$dev['branch_id'];
	$b = body();
	rate_limit('order_'.(int)$dev['id'], 120, 600);

	$base = "SELECT * FROM retail_orders WHERE company_id = ? AND branch_id = ?";
	// Чек коды бойынша (2026-12-09): {"rcode":"92612080100069"} не қысқа {"rcode":"01-0069","date":"2026-12-08"} (жұмыс күні).
	// Компания бойынша (кез келген точка — push returns те компания бойынша іздейді). Luhn қате → 400 bad_rcode, жоқ → 404 not_found.
	if (isset($b['rcode'])) {
		$rc = is_string($b['rcode']) || is_int($b['rcode']) ? trim((string)$b['rcode']) : '';
		if (preg_match('/^(\d{1,2})-(\d{1,4})$/', $rc, $m)) {
			$day = is_string(@$b['date']) && preg_match('/^\d{4}-\d\d-\d\d$/', $b['date']) && strtotime($b['date']) ? $b['date'] : '';
			if ($day === '' || (int)$m[1] < 1 || (int)$m[2] < 1) fail('bad_rcode');
			$rc = rcode::make(date('ymd', strtotime($day)), (int)$m[1], (int)$m[2]);
		}
		if (!rcode::ok($rc)) fail('bad_rcode');
		$list = stk::all("SELECT * FROM retail_orders WHERE company_id = ? AND rcode = ? LIMIT 1", [$company, $rc]);
		if (!$list) fail('not_found', 404);
	} elseif (isset($b['uuid'])) {
		if (!uuid_ok($b['uuid'])) fail('bad_input');
		$list = stk::all("$base AND offline_uuid = ? LIMIT 1", [$company, $branch, $b['uuid']]);
	} else {
		$num = (int)@$b['number'];
		$day = is_string(@$b['date']) && preg_match('/^\d{4}-\d\d-\d\d$/', $b['date']) && strtotime($b['date']) ? $b['date'] : '';
		if ($num <= 0 || $day === '') fail('bad_input');
		$s = $day.' 06:00:00'; $e = date('Y-m-d 06:00:00', strtotime($day.' +1 day'));
		$list = stk::all("$base AND number = ? AND ins_dt >= ? AND ins_dt < ? ORDER BY id DESC LIMIT 20", [$company, $branch, $num, $s, $e]);
		if (!$list) $list = stk::all("$base AND number = ? AND ins_dt >= ? AND ins_dt < ? ORDER BY id DESC LIMIT 20", [$company, $branch, $num, $day.' 00:00:00', date('Y-m-d 00:00:00', strtotime($day.' +1 day'))]);
	}
	if (!$list) out(['ok' => true, 'order' => null]);
	if (count($list) > 1) {
		$many = [];
		foreach ($list as $o) {
			if (!$o['offline_uuid']) { stk::q("UPDATE retail_orders SET offline_uuid = UUID() WHERE id = ? AND offline_uuid IS NULL", [(int)$o['id']]); $o['offline_uuid'] = stk::row("SELECT offline_uuid FROM retail_orders WHERE id = ?", [(int)$o['id']])['offline_uuid']; }
			$many[] = ['uuid' => $o['offline_uuid'], 'server_id' => (int)$o['id'], 'number' => (int)$o['number'], 'ins_dt' => $o['ins_dt'], 'total' => (int)$o['total'], 'paid' => (int)$o['paid']];
		}
		out(['ok' => true, 'order' => null, 'many' => $many]);
	}

	$o = $list[0]; $oid = (int)$o['id'];
	// uuid жоқ болса береміз (заказға да, жолдарына да)
	stk::q("UPDATE retail_orders SET offline_uuid = UUID() WHERE id = ? AND offline_uuid IS NULL", [$oid]);
	if (has_col('retail_orders_products', 'offline_uuid'))
		foreach (stk::all("SELECT id FROM retail_orders_products WHERE order_id = ? AND offline_uuid IS NULL", [$oid]) as $r)
			stk::q("UPDATE retail_orders_products SET offline_uuid = UUID() WHERE id = ? AND offline_uuid IS NULL", [(int)$r['id']]);
	$o = stk::row("SELECT * FROM retail_orders WHERE id = ?", [$oid]);
	$u = $o['offline_uuid'];

	// Жолдар: sold/returned/left — rtn::lines (unit: акция/кэшбэк ескерілген бір бірлік бағасы, қайтарым сомасы осыдан)
	$rl = rtn::ok() ? rtn::lines($oid) : [];
	$ret = []; foreach ($rl as $l) $ret[(int)$l['id']] = $l;
	$lines = [];
	foreach (stk::all("SELECT * FROM retail_orders_products WHERE order_id = ? ORDER BY id", [$oid]) as $p) {
		$x = $ret[(int)$p['id']] ?? null;
		$lines[] = ['uuid' => $p['offline_uuid'] ?? null, 'server_id' => (int)$p['id'], 'product_id' => (int)$p['product_id'], 'name' => $x['name'] ?? null,
			'quantity' => (int)$p['quantity'], 'price' => (int)$p['price'], 'weight' => $p['weight'] === null ? null : (float)$p['weight'],
			'returned' => $x ? $x['ret'] + 0 : 0, 'left' => $x ? $x['left'] + 0 : (int)$p['quantity'], 'unit' => $x ? (int)round($x['unit']) : (int)$p['price']];
	}

	// Бұрынғы қайтару құжаттары (жолдарымен)
	$returns = [];
	if (rtn::ok()) {
		$luu = []; foreach ($lines as $l) $luu[$l['server_id']] = $l['uuid'];
		$has_u = has_col('retail_return', 'offline_uuid');
		foreach (stk::all("SELECT * FROM retail_return WHERE order_id = ? ORDER BY id", [$oid]) as $r) {
			$items = [];
			foreach (rtn::items((int)$r['id']) as $i) $items[] = ['order_product_uuid' => $luu[(int)$i['order_product_id']] ?? null, 'product_id' => (int)$i['product_id'], 'qty' => (float)$i['qty'] == (int)$i['qty'] ? (int)$i['qty'] : round((float)$i['qty'], 4), 'price' => (int)$i['price'], 'sum' => (int)$i['sum']];
			$returns[] = ['uuid' => $has_u ? $r['offline_uuid'] : null, 'server_id' => (int)$r['id'], 'number' => (int)$r['number'], 'method' => $r['method'], 'total' => (int)$r['total'],
				'refund_sum' => (int)$r['refund_sum'], 'debt_off' => (int)$r['debt_off'], 'reason' => $r['reason'], 'user_id' => $r['user_id'] === null ? null : (int)$r['user_id'],
				'ins_dt' => $r['ins_dt'], 'items' => $items];
		}
	}

	unset($o['offline_uuid'], $o['device_id']);
	$o['pay_bank'] = (int)@$o['pay_bank']; // Перевод (036); ескі заказда 0
	$o['server_id'] = $oid; unset($o['id']);
	out(['ok' => true, 'uuid' => $u, 'order' => $o, 'products' => $lines, 'returns' => $returns,
		'can_return' => rtn::ok() && rtn::can(['id' => $oid] + $o), 'debt_rest' => dbt::order_rest($oid)]);
