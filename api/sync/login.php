<?php
	// Құрылғыны бір рет байлау: компанияның коды (company.code, мысалы #n135; # белгісіз де болады).
	// Код арқылы компания табылады, точканы таңдатады. Жауапта құрылғы токені қайтады.
	// Кейін кассирлер офлайнда өз PIN-кодымен кіреді (кассаның кәдімгі кіруі).
	require __DIR__.'/lib.php';

	$b = body();
	$code = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)@$b['company_code']));
	$name = mb_substr(trim(strip_tags((string)@$b['device_name'])), 0, 100);
	// 2026-12-09: қысқа кодтар да (мысалы d1) өтеді, қате әрекетті төмендегі IP шегі ұстайды
	if ($code === '' || strlen($code) > 10) fail('bad_input');

	// Код қысқа, сондықтан қате әрекетті шектейміз: бір IP-ден 10 минутта 10 рет
	$ip = esc(substr((string)@$_SERVER['REMOTE_ADDR'], 0, 45));
	$tmp = sys_get_temp_dir().'/berik_login_'.md5($ip);
	$tries = is_file($tmp) && filemtime($tmp) > time() - 600 ? (int)file_get_contents($tmp) : 0;
	if ($tries >= 10) fail('too_many', 429);

	$c = row("SELECT id, name FROM company WHERE LOWER(TRIM(LEADING '#' FROM code)) = '$code' LIMIT 1");
	if (!$c) { file_put_contents($tmp, $tries + 1); fail('bad_code', 401); }
	$company = (int)$c['id'];
	// тариф: офлайн касса модулі жоқ не мерзімі өткен болса (жабу қосулы болса ғана, config/plan.php)
	require_once __DIR__.'/../../config/plan.php';
	plan::load($company);
	if (plan::blocked('offline')) fail('plan', 402);

	// Точка: компанияда біреу болса — өзі, бірнешеу болса — тізім қайтады, программа таңдатады
	$branch_id = (int)@$b['branch_id'];
	$branches = rows("SELECT id, name FROM company_branch WHERE company_id = '$company' ORDER BY id");
	if (!$branches) fail('no_branch', 403);
	if (!$branch_id && count($branches) == 1) $branch_id = (int)$branches[0]['id'];
	// Оптом / Розница (035): точканы кассир PIN-нен кейін таңдайды, құрылғы бірінші точкаға (әдепкі) байланады
	if (!$branch_id && ($pts = points($company))) $branch_id = $pts[0]['id'];
	$ok = false; foreach ($branches as $br) if ((int)$br['id'] == $branch_id) $ok = true;
	if (!$ok) out(['ok' => false, 'error' => 'choose_branch', 'company' => $c['name'], 'branches' => $branches], 409);

	$token = bin2hex(random_bytes(32));
	$dt = date('Y-m-d H:i:s');
	db::query("INSERT INTO company_device (company_id, branch_id, name, token, ins_dt, last_dt, last_ip)
		VALUES ('$company', '$branch_id', ".sqlv($name ?: 'Касса').", '$token', '$dt', '$dt', '$ip')");
	$did = (int)mysqli_insert_id(db::$connect);
	if (!$did) fail('db_error', 500);
	@unlink($tmp);
	// Құрылғы тұзы: кассир PIN-нің хэші (staff.php pin_hash = sha256(salt + ":" + code)), 007 миграциясынан кейін
	$salt = device_salt(row("SELECT * FROM company_device WHERE id = '$did'"));

	require_once __DIR__.'/../../config/stock.php'; require_once __DIR__.'/../../config/rcode.php';
	$kno = has_col('company_device', 'kassa_no') ? rcode::dev_no($company, $did) : 0; // чек кодындағы касса нөмірі (032)
	out(['ok' => true, 'kassa_no' => $kno ?: null, 'token' => $token, 'device_id' => $did, 'company_id' => $company, 'branch_id' => $branch_id, 'salt' => $salt, 'api' => SYNC_API_VER, 'points' => points($company)]);
