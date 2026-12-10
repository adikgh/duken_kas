<?php
	// Жаңа касса (kassa-win) үшін жеңіл каталог (pull.php орнына): компания, точка, чек, санаттар, тауарлар, штрихкодтар, акциялар.
	// {"since": "Y-m-d H:i:s"} болса — тек upd_dt >= since санаттар мен тауарлар (өшірілгені arh = 1 болып келеді),
	// штрихкодтар — сол тауарлардың барлығы (касса сол тауарлардың штрихкодын ауыстырады). since жоқ болса — бәрі.
	// upd_dt өзі жаңарады (007: ON UPDATE), сондықтан админдегі кез келген өзгеріс келеді.
	require __DIR__.'/lib.php';
	require_once __DIR__.'/../../config/stock.php';
	require_once __DIR__.'/../../config/unit.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	$branch = (int)$dev['branch_id'];
	$b = body();
	$since = dt_ok(@$b['since']);
	if (isset($b['since']) && $b['since'] !== null && !$since) fail('bad_input');
	$time = (string)row("SELECT NOW() t")['t']; // келесі сұраудың since-і (база уақыты, upd_dt-мен бір сағатта)

	$c = row("SELECT * FROM company WHERE id = '$company'");
	$br = row("SELECT * FROM company_branch WHERE id = '$branch'");
	$company_out = ['id' => $company, 'name' => $c['name'], 'bin' => $c['bin'] ?? null, 'phone' => $c['phone'] ?? null, 'address' => $c['address'] ?? null];
	// Таразы жапсырмасы (012): касса сол ережемен оқиды (bc::parse_weight). Баған жоқ болса null
	require_once __DIR__.'/../../config/barcode.php';
	$company_out['debt'] = paytp::debt_on($company) ? 1 : 0; // «Қарызға сату» (company.debt_on, 036)
	$company_out['pay_types'] = paytp::list($company, $branch); // осы точканың батырмалары, ретімен (админ: точка карточкасы → «Кассадағы төлем түрлері»)
	$wc = bc::wcfg($company);
	$company_out['weight_barcode'] = $wc ? ['enabled' => (bool)$wc['on'], 'prefix' => $wc['prefix'], 'prefixes' => bc::prefixes($wc['prefix']) ?: [],
		'plu_len' => $wc['plu'], 'value' => $wc['type'], 'value_len' => $wc['val']] : null;
	$branch_out = ['id' => $branch, 'name' => $br['name'], 'address' => $br['address'] ?? null, 'pay_types' => $br['pay_types'] ?? null,
		'pay_default' => $br['pay_default'] ?? null, 'print_width' => isset($br['print_width']) ? (int)$br['print_width'] : null, 'print_title' => $br['print_title'] ?? null,
		'price_type' => (int)@$br['price_type'] == 1 ? 1 : 0];
	require_once __DIR__.'/../../config/rcode.php';
	$branch_out['kassa_no'] = has_col('company_device', 'kassa_no') ? (rcode::dev_no($company, (int)$dev['id']) ?: null) : null; // чек кодындағы осы кассаның нөмірі (032)

	// Чек: компанияның cfg-і, 2+ точкалы компанияда точканың receipt_cfg-і үстіне жазылады (pull.php-дегідей)
	$rc = table_exists('company_receipt') ? stk::row("SELECT cfg, logo, upd_dt FROM company_receipt WHERE company_id = ?", [$company]) : null;
	$receipt = $rc ? json_decode((string)$rc['cfg'], true) : [];
	if (!is_array($receipt)) $receipt = [];
	$own = isset($br['receipt_cfg']) ? json_decode((string)$br['receipt_cfg'], true) : null;
	if (is_array($own) && $own && (int)row("SELECT COUNT(*) n FROM company_branch WHERE company_id = '$company'")['n'] > 1) { unset($own['logo']); $receipt = array_merge($receipt, $own); }
	unset($receipt['logo']);

	// точка бойынша бөлек мәзір (company.branch_menu): тек өз точкасының тауары мен санаты (NULL = барлық точка)
	$bm = has_col('company', 'branch_menu') && (int)@$c['branch_menu'];
	$bw = $bm ? " AND (branch_id IS NULL OR branch_id = $branch)" : '';
	$sw = $since ? " AND upd_dt >= ?" : '';
	$p = $since ? [$company, $since] : [$company];

	$catalogs = [];
	foreach (stk::all("SELECT id, parent_id, name_kz, name_ru, name, number, color, arh FROM product_catalog WHERE company_id = ?$bw$sw ORDER BY id", $p) as $r)
		$catalogs[] = ['id' => (int)$r['id'], 'parent_id' => $r['parent_id'] === null ? null : (int)$r['parent_id'],
			'name' => trim((string)($r['name_kz'] ?: ($r['name_ru'] ?: $r['name']))), 'name_kz' => $r['name_kz'], 'name_ru' => $r['name_ru'],
			'number' => $r['number'] === null ? null : (int)$r['number'], 'color' => $r['color'], 'arh' => (int)$r['arh']];

	$products = []; $ids = [];
	$plu = bc::has_plu() ? 'plu' : 'NULL plu';
	$opt = has_col('product', 'opt_price') ? 'opt_price' : 'NULL opt_price'; // көтерме баға (008), Оптом точкасы үшін
	foreach (stk::all("SELECT id, catalog_id, name_kz, name_ru, price, $opt, cost_price, unit, article, $plu, change_price, sale, arh, number, img, is_set, upd_dt
		FROM product WHERE company_id = ?$bw$sw ORDER BY id", $p) as $r) {
		$ids[] = (int)$r['id'];
		$products[] = ['id' => (int)$r['id'], 'catalog_id' => $r['catalog_id'] === null ? null : (int)$r['catalog_id'],
			'name_kz' => $r['name_kz'], 'name_ru' => $r['name_ru'], 'price' => (int)round((float)$r['price']),
			'opt_price' => $r['opt_price'] === null || (int)$r['opt_price'] <= 0 ? null : (int)$r['opt_price'], 'cost_price' => (int)round((float)$r['cost_price']),
			'unit' => $r['unit'], 'unit_name' => un::lbl($r['unit']), 'frac' => un::frac($r['unit']) ? 1 : 0, 'article' => $r['article'], 'plu' => $r['plu'] === null ? null : (int)$r['plu'], 'change_price' => (int)$r['change_price'], 'sale' => (int)$r['sale'], 'arh' => (int)$r['arh'],
			'number' => $r['number'] === null ? null : (int)$r['number'], 'img' => $r['img'], 'is_set' => $r['is_set'] === null ? null : (int)$r['is_set'], 'upd_dt' => $r['upd_dt']];
	}

	// Штрихкодтар: since жоқ — компанияның бәрі, бар — өзгерген тауарлардікі (штрихкод қосылса/өшсе тауардың upd_dt-і жаңарады)
	$barcodes = [];
	if (table_exists('product_barcode') && (!$since || $ids)) {
		$bq = $since ? stk::all("SELECT barcode, product_id FROM product_barcode WHERE company_id = ? AND product_id IN (".implode(',', $ids).") ORDER BY id", [$company])
			: stk::all("SELECT b.barcode, b.product_id FROM product_barcode b JOIN product p ON p.id = b.product_id WHERE b.company_id = ?".str_replace('branch_id', 'p.branch_id', $bw)." ORDER BY b.id", [$company]);
		foreach ($bq as $r) $barcodes[] = ['barcode' => $r['barcode'], 'product_id' => (int)$r['product_id']];
	}

	// Акциялар: аз, әрдайым толық тізім (касса ауыстырады)
	$promos = table_exists('company_promo') ? stk::all("SELECT * FROM company_promo WHERE company_id = ? AND arh = 0 AND (branch_id IS NULL OR branch_id = ?) ORDER BY id", [$company, $branch]) : [];

	$res = ['ok' => true, 'api' => SYNC_API_VER, 'time' => $time, 'since' => $since, 'company' => $company_out, 'branch' => $branch_out, 'receipt' => (object)$receipt,
		'catalogs' => $catalogs, 'products' => $products, 'barcodes' => $barcodes, 'barcodes_full' => !$since, 'promos' => $promos,
		'points' => points($company)]; // Оптом / Розница (035): [{id, name, price_type}], бос болса — точка таңдалмайды
	// Әр точканың өз бағасы (037): әрдайым толық тізім [{product_id, branch_id, price}] (касса ауыстырады; өшірілген баға тізімде болмайды)
	$res['branch_prices'] = [];
	$res['price_mode'] = has_col('company', 'price_mode') && (int)@$c['price_mode'] == 1 ? 1 : 0;
	if ($res['price_mode'] == 1 && points($company) && table_exists('product_branch_price'))
		foreach (stk::all("SELECT x.product_id, x.branch_id, x.price FROM product_branch_price x JOIN product p ON p.id = x.product_id
			JOIN company_branch b ON b.id = x.branch_id WHERE p.company_id = ? AND b.company_id = ? AND x.price > 0 ORDER BY x.product_id, x.branch_id", [$company, $company]) as $r)
			$res['branch_prices'][] = ['product_id' => (int)$r['product_id'], 'branch_id' => (int)$r['branch_id'], 'price' => (int)$r['price']];
	// Чек логотипі (үлкен): толық сұрауда не өзгерсе ғана
	if ($rc && (!$since || (string)$rc['upd_dt'] >= $since)) $res['receipt_logo'] = $rc['logo'];
	out($res);
