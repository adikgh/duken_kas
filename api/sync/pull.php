<?php
	// Серверден кассаға: базаның құрылымы (барлық кесте) + анықтамалық деректер (меню, қызметкерлер т.б.).
	// Заказдар мен сменалар тартылмайды: олар кассада жасалып, push.php арқылы серверге жүктеледі.
	require __DIR__.'/lib.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	$branch = (int)$dev['branch_id'];

	// Деректері толық тартылатын кестелер (company_id бағаны болса, тек осы компанияныкі)
	// Клиенттердің деректері (company_client, клиент user) кассаға тартылмайды (user 2026-11-24)
	$ref = ['company_staff', 'company_staff_positions',
		'product', 'product_item', 'product_item_quantity', 'product_catalog', 'product_warehouses',
		'product_item_color', 'product_item_size', 'product_ch_brand', 'product_ch_style', 'product_ch_country', 'product_ch_collection',
		'retail_orders_status', 'retail_orders_type', 'site', 'site_word', 'site_menu', 'word_block', 'info',
		// 2026-11-15: акциялар (кассадағы % жеңілдік), чек баптауы (админдегі «Чек»), клиент кабинеті баптауы
		'company_promo', 'company_receipt',
		// 2026-11-24: сет құрамы, тариф (Дүкен: жеткізу, стоп-лист, шикізат алынды)
		'product_set_item',
		// 2026-12-09: штрихкод (бір тауарда бірнешеу, компания ішінде бірегей), кассада сканер үшін
		'product_barcode',
		'company_sub', 'company_tariff', 'company_tariff_module', 'company_plan_conf'];

	// Бұл кестелерде пароль сияқты құпия бағандар кассаға жіберілмейді
	$hide = ['user' => ['password', 'code'], 'company' => ['code', 'smsc_login', 'smsc_password', 'tg_token', 'kaspi_token']];
	// Кассир PIN-і (company_staff.code) ашық түрде тек ескі poswin-ге кетеді: оның жергілікті веб-кассасы кодты базадан тікелей салыстырады.
	// Жаңа касса ({"api": 3}) PIN-ді staff.php-ден хэшпен алады, оған ашық код жіберілмейді
	if ((int)@body()['api'] >= 3) $hide['company_staff'] = ['code'];

	$all = []; foreach (rows("SHOW TABLES") as $r) $all[] = array_values($r)[0];

	$schema = [];
	foreach ($all as $t) {
		if ($t == 'company_device') continue; // токендер кассаға керек емес
		$c = row("SHOW CREATE TABLE `".esc($t)."`");
		if ($c && isset($c['Create Table'])) $schema[$t] = $c['Create Table'];
	}

	function clean($t, $list, $hide) {
		if (!isset($hide[$t])) return $list;
		foreach ($list as &$r) foreach ($hide[$t] as $h) if (array_key_exists($h, $r)) $r[$h] = null;
		return $list;
	}

	$data = [];
	$bm_on = has_col('company', 'branch_menu') && (int)@row("SELECT branch_menu FROM company WHERE id = '$company'")['branch_menu'];
	$data['company'] = clean('company', rows("SELECT * FROM company WHERE id = '$company'"), $hide);
	$data['company_branch'] = rows("SELECT * FROM company_branch WHERE id = '$branch'");
	foreach ($ref as $t) {
		if (!in_array($t, $all)) continue;
		$w = has_col($t, 'company_id') ? " WHERE (company_id = '$company' OR company_id IS NULL)" : '';
		// точка бойынша бөлек мәзір (company.branch_menu): кассаға тек өз точкасының тағамы мен категориясы (NULL = барлық точка)
		if ($bm_on && in_array($t, ['product', 'product_catalog']) && has_col($t, 'branch_id')) $w .= " AND (branch_id IS NULL OR branch_id = '$branch')";
		$data[$t] = clean($t, rows("SELECT * FROM `$t`$w"), $hide);
	}
	// user: тек осы компанияның қызметкерлері (клиенттер жоқ)
	$uids = [];
	foreach ((array)@$data['company_staff'] as $r) if ((int)@$r['user_id']) $uids[(int)$r['user_id']] = 1;
	$data['user'] = $uids ? clean('user', rows("SELECT * FROM user WHERE id IN (".implode(',', array_keys($uids)).")"), $hide) : [];

	// 2026-12-07: 2+ точкалы компанияда офлайн касса тек өз точкасын біледі: точканың өз баптаулары (тапсырыс түрлері, авто чек,
	// Kaspi Red, жеткізу, Telegram) компания жолының үстіне, точканың чегі (receipt_cfg) компанияның чегінің үстіне жазылып жіберіледі
	if ($branch && (int)@row("SELECT COUNT(*) n FROM company_branch WHERE company_id = '$company'")['n'] > 1 && !empty($data['company'][0]) && !empty($data['company_branch'][0])) {
		$bw = $data['company_branch'][0];
		foreach (['delivery', 'yourself', 'coffee', 'service', 'table_mode', 'type_def', 'print', 'red', 'multi_cart', 'multi_cart_max', 'kv', 'delivery_price', 'chat_id', 'chat_send', 'tg_title'] as $k)
			if (isset($bw[$k]) && array_key_exists($k, $data['company'][0])) $data['company'][0][$k] = $bw[$k];
		$own = isset($bw['receipt_cfg']) ? json_decode((string)$bw['receipt_cfg'], true) : null;
		if (is_array($own) && $own) {
			unset($own['logo']);
			if (empty($data['company_receipt'])) $data['company_receipt'] = [['company_id' => $company, 'cfg' => '{}', 'logo' => null, 'upd_dt' => null]];
			foreach ($data['company_receipt'] as &$rr) if ((int)$rr['company_id'] == $company) { $j = json_decode((string)$rr['cfg'], true); $rr['cfg'] = json_encode(array_merge(is_array($j) ? $j : [], $own), JSON_UNESCAPED_UNICODE); }
			unset($rr);
		}
	}

	out(['ok' => true, 'api' => SYNC_API_VER, 'no_clients' => true, 'time' => date('Y-m-d H:i:s'), 'company_id' => $company, 'branch_id' => $branch,
		'device_id' => (int)$dev['id'], 'schema' => $schema, 'data' => $data]);
