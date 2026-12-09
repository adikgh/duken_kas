<?php
	// Windows касса автожаңартуы (2026-12-09). Құрылғы токенімен.
	// POST {} + X-App-Ver: 0.6.5 → {"ok":true,"latest":{"ver","size","sha256","url","notes"}} не latest: null
	//   (жаңасы жоқ не компанияда company.app_autoupd = 0).
	// GET ?get=0.6.6 → zip ағыны (application/zip). Нұсқа /^\d+\.\d+\.\d+$/ ғана, файл тек dist папкасынан. Құрылғыға сағатына 10 жүктеу.
	require __DIR__.'/lib.php';
	require_once __DIR__.'/../../config/appdist.php';

	$dev = device();
	$company = (int)$dev['company_id'];

	if (isset($_GET['get'])) {
		$v = (string)$_GET['get'];
		if (!preg_match(appdist::RX, $v)) fail('bad_ver');
		rate_limit('appdl_'.(int)$dev['id'], 10, 3600);
		$f = appdist::file($v);
		if (!$f) fail('not_found', 404);
		header_remove('Content-Type');
		header('Content-Type: application/zip');
		header('Content-Length: '.filesize($f));
		header('Content-Disposition: attachment; filename="BerikDuken-'.$v.'.zip"');
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');
		while (ob_get_level()) ob_end_clean();
		readfile($f);
		exit();
	}

	rate_limit('app_'.(int)$dev['id'], 120, 3600);
	$on = has_col('company', 'app_autoupd') ? (int)@row("SELECT app_autoupd a FROM company WHERE id = '$company'")['a'] : 1;
	$cur = (string)@$_SERVER['HTTP_X_APP_VER'];
	if (!preg_match('/^\d{1,4}(\.\d{1,4}){0,2}$/', $cur)) $cur = '0.0.0';
	$l = $on ? appdist::latest() : null;
	if (!$l || !version_compare($l['ver'], $cur, '>')) out(['ok' => true, 'latest' => null, 'enabled' => (bool)$on]);
	out(['ok' => true, 'enabled' => true, 'latest' => ['ver' => $l['ver'], 'size' => $l['size'], 'sha256' => appdist::sha($l['file']),
		'url' => 'app.php?get='.$l['ver'], 'notes' => appdist::notes($l['file'])]]);
