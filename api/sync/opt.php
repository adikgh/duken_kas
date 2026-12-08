<?php
	// Windows касса программасының баптауы: «Заказ нөмірі» (company.order_num_mode, 2026-12-08)
	// Программа мәзірі ▸ «Заказ нөмірі» терезесі осыны оқиды/жазады (админдегі Компания баптаулары ▸ Точкалар ▸ Тапсырыс нөмірі сол баптау).
	// body жоқ — оқу; {"num_mode": 0|1} — жазу. 0 = точка бойынша бөлек, 1 = ортақ нөмір (барлық точка бір ретпен).
	require __DIR__.'/lib.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	$b = body();
	if (!has_col('company', 'order_num_mode')) out(['ok' => false, 'error' => 'no_column']);

	if (array_key_exists('num_mode', $b)) {
		$m = (int)$b['num_mode'];
		if (!in_array($m, [0, 1], true)) fail('bad_input');
		db::query("UPDATE company SET order_num_mode = '$m' WHERE id = '$company'");
	}

	$mode = (int)@row("SELECT order_num_mode m FROM company WHERE id = '$company'")['m'];
	$branches = (int)@row("SELECT count(*) c FROM company_branch WHERE company_id = '$company'")['c'];
	$ns = date('Y-m-d 06:00:00', strtotime('-6 hours')); $ne = date('Y-m-d 06:00:00', strtotime($ns.' +1 day'));
	$max = (int)@row("SELECT max(number) n FROM retail_orders WHERE company_id = '$company' AND ins_dt >= '$ns' AND ins_dt < '$ne'")['n'];
	out(['ok' => true, 'num_mode' => $mode, 'branches' => $branches, 'max' => $max]);
