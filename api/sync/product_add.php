<?php
	// Кассадан жаңа тауар қосу (kassa-win «+ Тауар қосу», 2026-12-09). POST JSON:
	// {"name": "...", "price": 1200, "unit": "" | "kg" | "l" | ..., "catalog_id": 5, "barcode": "..." (міндетті емес), "opt_price": 1000 (міндетті емес)}
	// Жауап: {"ok": true, "product": {catalog.php products[] пішімі}, "barcode": "..."} не {"ok": false, "error": name|price|unit|catalog|barcode|dup_barcode, "product"?: бар тауар}
	// Кез келген құрылғы (касса рөлі) қоса алады. Тауарды өшіретін endpoint жоқ.
	require __DIR__.'/lib.php';
	require_once __DIR__.'/../../config/stock.php';
	require_once __DIR__.'/../../config/padd.php';

	if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('post_only', 405);
	$dev = device();
	rate_limit('padd_'.(int)$dev['id'], 30, 60);
	$b = body();
	$r = padd::create((int)$dev['company_id'], $b);
	if (!$r['ok']) {
		$res = ['ok' => false, 'error' => $r['error']];
		if ($r['error'] == 'dup_barcode' && !empty($r['product_id'])) $res['product'] = padd::out($r['product_id']);
		out($res, $r['error'] == 'dup_barcode' ? 409 : 400);
	}
	out(['ok' => true, 'product' => padd::out($r['id']), 'barcode' => $r['barcode']]);
