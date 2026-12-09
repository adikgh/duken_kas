<?php
	// Жаңа касса (kassa-win) үшін қызметкерлер: ашық PIN жоқ, тек хэші. pin_hash = sha256(salt + ":" + code), hex.
	// salt — құрылғыныкі (company_device.salt, login.php да береді). code — 4 таңбаға дейін алдынан 0-мен толтырылған (company_staff.code int).
	// Рұқсаттар (perm): config/roles.php (лауазымның тұрақты рұқсаттары, базада баптау жоқ). Кілттер мен 0/1 форматы бұрынғыдай.
	// Кассаға кіре алмайтын лауазымға (Маркетолог) pin_hash: null беріледі — касса оны кіргізе алмайды.
	require __DIR__.'/lib.php';
	require_once __DIR__.'/../../config/stock.php';
	require_once __DIR__.'/../../config/roles.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	$branch = (int)$dev['branch_id'];
	$salt = device_salt($dev);
	if (!$salt) fail('no_salt', 500); // 007 миграциясы жоқ

	const PERMS = roles::SYNC;

	// Оптом / Розница (035): точкалар болса, кассир құрылғының точкасына қарамай шығады, оның точкалары — points
	$pts = points($company);
	$staff = [];
	foreach (stk::all("SELECT s.id, s.user_id, s.positions_id, s.branch_id, s.archive, s.code, u.name, u.surname, p.name_kz pkz, p.name_ru pru
		FROM company_staff s LEFT JOIN user u ON u.id = s.user_id LEFT JOIN company_staff_positions p ON p.id = s.positions_id
		WHERE s.company_id = ?".($pts ? '' : " AND (s.branch_id IS NULL OR s.branch_id = ?)")." ORDER BY s.id", $pts ? [$company] : [$company, $branch]) as $r) {
		$pid = $r['positions_id'] === null ? null : (int)$r['positions_id'];
		$pp = [];
		foreach (PERMS as $k) $pp[$k] = $pid !== null && roles::has($pid, $k) ? 1 : 0;
		$code = $r['code'] === null || (int)$r['code'] <= 0 || ($pid !== null && !roles::has($pid, 'kassa')) ? null : str_pad((string)(int)$r['code'], 4, '0', STR_PAD_LEFT);
		$staff[] = ['id' => (int)$r['id'], 'user_id' => $r['user_id'] === null ? null : (int)$r['user_id'], 'name' => $r['name'], 'surname' => $r['surname'],
			'position_id' => $pid, 'position' => $r['pkz'] ?: $r['pru'], 'branch_id' => $r['branch_id'] === null ? null : (int)$r['branch_id'],
			'archive' => (int)$r['archive'], 'pin_hash' => $code === null ? null : hash('sha256', $salt.':'.$code), 'perm' => $pp,
			'points' => $pts ? staff_points($company, (int)$r['id'], $r['branch_id']) : []];
	}

	out(['ok' => true, 'api' => SYNC_API_VER, 'time' => date('Y-m-d H:i:s'), 'salt' => $salt, 'points' => $pts, 'staff' => $staff,
		'company' => ['id' => $company, 'debt' => paytp::debt_on($company) ? 1 : 0, 'pay_types' => paytp::list($company)]]);
