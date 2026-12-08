<?php
	// Жаңа касса (kassa-win) үшін қалдық: точканың складтары бойынша тауар саны (касса тек ескерту үшін қолданады).
	// Складтар: stock_warehouse.branch_id = точка; точкаға байланған склад жоқ болса — ортақ складтар (branch_id IS NULL), архивтегісі кірмейді.
	// {"since": "Y-m-d H:i:s"} болса — тек осы складтарда stock_balance.upd_dt >= since өзгерген тауарлар (саны бүкіл складтар бойынша).
	require __DIR__.'/lib.php';
	require_once __DIR__.'/../../config/stock.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	$branch = (int)$dev['branch_id'];
	$b = body();
	$since = dt_ok(@$b['since']);
	if (isset($b['since']) && $b['since'] !== null && !$since) fail('bad_input');
	$time = (string)row("SELECT NOW() t")['t'];
	if (!stk::ok()) out(['ok' => true, 'time' => $time, 'since' => $since, 'warehouses' => [], 'stock' => []]);

	$wh = [];
	foreach (stk::all("SELECT id FROM stock_warehouse WHERE company_id = ? AND branch_id = ? AND archive = 0", [$company, $branch]) as $r) $wh[] = (int)$r['id'];
	if (!$wh) foreach (stk::all("SELECT id FROM stock_warehouse WHERE company_id = ? AND branch_id IS NULL AND archive = 0", [$company]) as $r) $wh[] = (int)$r['id'];
	if (!$wh) out(['ok' => true, 'time' => $time, 'since' => $since, 'warehouses' => [], 'stock' => []]);
	$in = implode(',', $wh); // int тізімі

	$sql = "SELECT product_id, SUM(qty) q FROM stock_balance WHERE company_id = ? AND warehouse_id IN ($in)";
	$p = [$company];
	if ($since) { $sql .= " AND product_id IN (SELECT product_id FROM stock_balance WHERE company_id = ? AND warehouse_id IN ($in) AND upd_dt >= ?)"; $p[] = $company; $p[] = $since; }
	$stock = [];
	foreach (stk::all($sql." GROUP BY product_id ORDER BY product_id", $p) as $r) $stock[] = ['product_id' => (int)$r['product_id'], 'qty' => round((float)$r['q'], 3)];

	out(['ok' => true, 'time' => $time, 'since' => $since, 'warehouses' => $wh, 'stock' => $stock]);
