<?php
	// Жаңа касса (kassa-win) үшін қызметкерлер: ашық PIN жоқ, тек хэші. pin_hash = sha256(salt + ":" + code), hex.
	// salt — құрылғыныкі (company_device.salt, login.php да береді). code — 4 таңбаға дейін алдынан 0-мен толтырылған (company_staff.code int).
	// Рұқсаттар (perm): company_staff_perm (компания + лауазым), жол жоқ болса — бәрі 1.
	require __DIR__.'/lib.php';
	require_once __DIR__.'/../../config/stock.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	$branch = (int)$dev['branch_id'];
	$salt = device_salt($dev);
	if (!$salt) fail('no_salt', 500); // 007 миграциясы жоқ

	const PERMS = ['discount', 'price', 'delete', 'return', 'cash_out', 'z_report'];
	$perm = [];
	if (table_exists('company_staff_perm'))
		foreach (stk::all("SELECT * FROM company_staff_perm WHERE company_id = ?", [$company]) as $r)
			foreach (PERMS as $k) $perm[(int)$r['position_id']][$k] = (int)$r[$k];

	$staff = [];
	foreach (stk::all("SELECT s.id, s.user_id, s.positions_id, s.branch_id, s.archive, s.code, u.name, u.surname, p.name_kz pkz, p.name_ru pru
		FROM company_staff s LEFT JOIN user u ON u.id = s.user_id LEFT JOIN company_staff_positions p ON p.id = s.positions_id
		WHERE s.company_id = ? AND (s.branch_id IS NULL OR s.branch_id = ?) ORDER BY s.id", [$company, $branch]) as $r) {
		$pid = $r['positions_id'] === null ? null : (int)$r['positions_id'];
		$pp = [];
		foreach (PERMS as $k) $pp[$k] = $pid !== null && isset($perm[$pid][$k]) ? $perm[$pid][$k] : 1;
		$code = $r['code'] === null || (int)$r['code'] <= 0 ? null : str_pad((string)(int)$r['code'], 4, '0', STR_PAD_LEFT);
		$staff[] = ['id' => (int)$r['id'], 'user_id' => $r['user_id'] === null ? null : (int)$r['user_id'], 'name' => $r['name'], 'surname' => $r['surname'],
			'position_id' => $pid, 'position' => $r['pkz'] ?: $r['pru'], 'branch_id' => $r['branch_id'] === null ? null : (int)$r['branch_id'],
			'archive' => (int)$r['archive'], 'pin_hash' => $code === null ? null : hash('sha256', $salt.':'.$code), 'perm' => $pp];
	}

	out(['ok' => true, 'api' => SYNC_API_VER, 'time' => date('Y-m-d H:i:s'), 'salt' => $salt, 'staff' => $staff]);
