<?php
	// Жаңа касса (kassa-win) үшін қарызы бар клиенттер тізімі (тек онлайн): компания бойынша (барлық точка), қарыз > 0 ғана.
	// {} → {"ok": true, "clients": [{client_id, name, phone (соңғы 10 сан), debt, orders: [{uuid, server_id, number, ins_dt, total, debt_rest}]}]}
	// Қарыз — dbt::rows (debt_sum − өтеу − қайтарумен жабылғаны), заказдар ескіден жаңаға. Заказда uuid жоқ болса (веб-касса) осында беріледі (order.php-дегідей).
	// Өтеу өзгермейді: push debt_pays (order_uuid не client_phone).
	require __DIR__.'/lib.php';
	require_once __DIR__.'/../../config/stock.php';
	require_once __DIR__.'/../../config/debt.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	out(['ok' => false, 'error' => 'debt_removed'], 410); // қарыз барлық жерден алынды (иесі, 2026-12-09). Ескі касса нақты қате алады
	body();
	rate_limit('debts_'.(int)$dev['id'], 120, 600);

	$rows = array_filter(dbt::rows($company), function ($r) { return (int)$r['client_id'] > 0; });
	if (!$rows) out(['ok' => true, 'clients' => []]);

	$ids = array_map(function ($r) { return (int)$r['id']; }, $rows);
	$in = implode(',', $ids); // тек int
	stk::q("UPDATE retail_orders SET offline_uuid = UUID() WHERE id IN ($in) AND offline_uuid IS NULL");
	$uu = [];
	foreach (stk::all("SELECT id, offline_uuid FROM retail_orders WHERE id IN ($in)") as $r) $uu[(int)$r['id']] = $r['offline_uuid'];

	$cl = [];
	foreach ($rows as $r) {
		$cid = (int)$r['client_id'];
		if (!isset($cl[$cid])) $cl[$cid] = ['client_id' => $cid, 'name' => '', 'phone' => '', 'debt' => 0, 'orders' => []];
		$cl[$cid]['debt'] += (int)$r['rest'];
		$cl[$cid]['orders'][] = ['uuid' => $uu[(int)$r['id']] ?? null, 'server_id' => (int)$r['id'], 'number' => $r['number'] === null ? null : (int)$r['number'],
			'ins_dt' => $r['ins_dt'], 'total' => (int)$r['total'], 'debt_rest' => (int)$r['rest']];
	}
	foreach (stk::all("SELECT id, name, phone FROM company_client WHERE company_id = ? AND id IN (".implode(',', array_keys($cl)).")", [$company]) as $c) {
		$cl[(int)$c['id']]['name'] = (string)$c['name'];
		$cl[(int)$c['id']]['phone'] = substr(preg_replace('/\D/', '', (string)$c['phone']), -10);
	}
	$list = array_values(array_filter($cl, function ($c) { return $c['debt'] > 0; }));
	usort($list, function ($a, $b) { return strcmp($a['name'], $b['name']) ?: $a['client_id'] <=> $b['client_id']; });
	out(['ok' => true, 'clients' => $list]);
