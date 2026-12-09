<?php
	// Кассадан серверге: заказдар (тауарларымен, статус тарихымен) және сменалар.
	// Әр жазбаның offline_uuid-і бар, сондықтан қайта жіберілсе, қосарланбайды, жаңартылады.
	// 2026-12-09 (api 3, kassa-win): тауар жолы uuid бойынша жаңартылады (id өзгермейді, қайтару сілтемесі үзілмейді),
	// shift_cash (ақша енгізу/алу), returns (rtn::create), debt_pays (dbt::repay), смена нөмірі мен Z нөмірін сервер береді.
// 2026-12-09: ЗАКАЗ нөмірін де сервер береді (config/onum.php: веб-кассамен бір құлып пен бір ереже). Кассаның өз нөмірі — local_number.
	// Бәрі uuid бойынша: қайта жіберсе, склад/қарыз/кэшбэк қайта жазылмайды.
	require __DIR__.'/lib.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	$branch = (int)$dev['branch_id'];
	$did = (int)$dev['id'];
	require_once __DIR__.'/../../config/stock.php';
	require_once __DIR__.'/../../config/debt.php';
	require_once __DIR__.'/../../config/retail_return.php';
	require_once __DIR__.'/../../config/onum.php';
	require_once __DIR__.'/../../config/padd.php';
	require_once __DIR__.'/../../config/rcode.php';
	$kno = has_col('company_device', 'kassa_no') ? rcode::dev_no($company, $did) : 0; // чек кодындағы осы кассаның нөмірі
	$b = body();

	$res = ['ok' => true, 'kassa_no' => $kno ?: null, 'rcodes' => [], 'orders' => [], 'order_list' => [], 'shifts' => [], 'shift_cash' => [], 'returns' => [], 'debt_pays' => [], 'nums' => [], 'shift_nums' => [], 'errors' => []];
	$err = function ($type, $u, $e) use (&$res) { $res['errors'][] = ['uuid' => is_string($u) ? $u : null, 'type' => $type, 'error' => $e]; };
	$tg_new = []; // серверге алғаш келген төленген заказдар: Telegram хабары (sid => ескерту)
	$pushed = []; // осы push-тағы заказдар: склад пен кэшбэк әрқайсысы бойынша түзеледі (күніне қарамай)

	// Клиент: телефон бойынша серверде табамыз, жоқ болса қосамыз
	function client_id($c, $company) {
		$phone = substr(preg_replace('/\D/', '', (string)@$c['phone']), -10);
		if (strlen($phone) != 10 || !table_exists('company_client')) return null;
		$pcol = has_col('company_client', 'phone') ? 'phone' : null;
		if (!$pcol) return null;
		$ex = row("SELECT id FROM company_client WHERE company_id = '$company' AND phone = '$phone' LIMIT 1");
		if ($ex) return (int)$ex['id'];
		$c['company_id'] = $company; $c['phone'] = $phone;
		$u = row("SELECT id FROM user WHERE phone = '$phone' LIMIT 1");
		$c['user_id'] = $u ? (int)$u['id'] : null;
		return save_row('company_client', $c);
	}
	// Кассир осы компанияның қызметкері ме (user_id), болмаса null
	function staff_uid($uid, $company) {
		$uid = (int)$uid;
		return $uid > 0 && stk::row("SELECT id FROM company_staff WHERE company_id = ? AND user_id = ? LIMIT 1", [$company, $uid]) ? $uid : null;
	}
	function shift_by_uuid($u, $company) {
		return uuid_ok($u) ? stk::row("SELECT id, user_id, branch_id FROM retail_shifts WHERE offline_uuid = ? AND company_id = ?", [$u, $company]) : null;
	}

	// Заказ жолдары. uuid (не offline_uuid) бар жол сол жолды жаңартады (id өзгермейді); uuid-сіз жол (ескі poswin) — бұрынғыдай қайта жазылады.
	// Қайтару сілтейтін жол (retail_return_item.order_product_id) ешқашан өшпейді: сол тауардың uuid-сіз жолы оның үстіне жазылады.
	function save_lines($sid, array $lines, $did) {
		$has = has_col('retail_orders_products', 'offline_uuid');
		$ref = [];
		if (table_exists('retail_return_item'))
			foreach (stk::all("SELECT DISTINCT i.order_product_id id FROM retail_return_item i JOIN retail_orders_products op ON op.id = i.order_product_id WHERE op.order_id = ?", [$sid]) as $r) $ref[(int)$r['id']] = 1;
		$free = []; // сілтемелі жолдар: product_id => [[id, uuid]]
		if ($ref) foreach (stk::all("SELECT id, product_id".($has ? ", offline_uuid" : ", NULL offline_uuid")." FROM retail_orders_products WHERE order_id = ? AND id IN (".implode(',', array_keys($ref)).") ORDER BY id", [$sid]) as $r)
			$free[(int)$r['product_id']][] = ['id' => (int)$r['id'], 'u' => $r['offline_uuid']];
		$keep = [];
		// uuid-і жоқ жол кез келген сілтемелі жолды алады, uuid-і бар (серверде жаңа) жол тек uuid-сіз сілтемелі жолды
		$take = function ($pid, $any) use (&$free, &$keep) {
			foreach ((array)@$free[$pid] as $i => $f) if (!isset($keep[$f['id']]) && ($any || $f['u'] === null)) { unset($free[$pid][$i]); return $f['id']; }
			return null;
		};
		// алдымен uuid-і бар жолдар (өз жолын алады), сосын uuid-сіздер (ретін сақтап)
		$a = []; $z = [];
		foreach ($lines as $p) if (is_array($p)) { if (uuid_ok($p['uuid'] ?? ($p['offline_uuid'] ?? null))) $a[] = $p; else $z[] = $p; }
		foreach (array_merge($a, $z) as $p) {
			$u = $p['uuid'] ?? ($p['offline_uuid'] ?? null);
			unset($p['uuid'], $p['offline_uuid'], $p['id'], $p['device_id']);
			$p['order_id'] = $sid;
			foreach (['product_id', 'quantity', 'price'] as $k) if (isset($p[$k])) $p[$k] = (int)$p[$k];
			if (isset($p['weight'])) $p['weight'] = round((float)$p['weight'], 3);
			if ($has && uuid_ok($u)) {
				$ex = stk::row("SELECT id, order_id FROM retail_orders_products WHERE offline_uuid = ?", [$u]);
				if ($ex && (int)$ex['order_id'] !== $sid) throw new Exception('line_uuid');
				$id = $ex ? (int)$ex['id'] : $take((int)@$p['product_id'], false);
				$p['offline_uuid'] = $u; $p['device_id'] = $did;
			} else $id = $take((int)@$p['product_id'], true);
			$id = save_row('retail_orders_products', $p, $id);
			if (!$id) throw new Exception('line_insert');
			$keep[$id] = 1;
		}
		// payload-та жоқ жолдар өшеді, қайтару сілтейтіндері қалады
		$skip = array_keys($keep + $ref);
		stk::q("DELETE FROM retail_orders_products WHERE order_id = ?".($skip ? " AND id NOT IN (".implode(',', $skip).")" : ''), [$sid]);
	}

	foreach ((array)@$b['orders'] as $o) {
		$u = @$o['uuid'];
		if (!uuid_ok($u) || !is_array(@$o['order'])) { $err('order', $u, 'bad_order'); continue; }
		// Төлем түрі (2026-12-09, API_payments.md): белгісіз түр — bad_pay_type; қарыз өшірулі компанияда қарызға сату — debt_off
		$pm_in = (string)@$o['order']['payment_method'];
		if ($pm_in !== '' && !in_array($pm_in, paytp::ALL, true)) { $err('order', $u, 'bad_pay_type'); continue; }
		if (($pm_in === 'bank' || (int)@$o['order']['pay_bank'] > 0) && !paytp::bank_ok()) { $err('order', $u, 'bad_pay_type'); continue; }
		// Админде өшірілген түр — pay_off (тек жаңа заказ: бұрын қабылданғаны қайта келсе өтеді)
		$is_new = !row("SELECT id FROM retail_orders WHERE offline_uuid = '".esc($u)."' AND company_id = '$company' LIMIT 1");
		$o_pp = ['bank' => (int)@$o['order']['pay_bank'], 'qr' => (int)@$o['order']['pay_qr'], 'transfer' => (int)@$o['order']['pay_transfer'], 'cash' => (int)@$o['order']['pay_cash']];
		if ($is_new && (in_array($pm_in, paytp::ORDER, true) && !paytp::on($company, $pm_in) || paytp::check($company, $o_pp, $pm_in === 'debt' || (int)@$o['order']['debt_sum'] > 0))) { $err('order', $u, 'pay_off'); continue; }
		if (($pm_in === 'debt' || (int)@$o['order']['debt_sum'] > 0) && !paytp::debt_on($company)
			&& !row("SELECT id FROM retail_orders WHERE offline_uuid = '".esc($u)."' AND company_id = '$company' AND debt_sum > 0 LIMIT 1")) { $err('order', $u, 'debt_off'); continue; } // бұрын қабылданған қарыз заказы қайта келсе — өтеді
		// Нөмір құлпы транзакциядан БҰРЫН алынады (START TRANSACTION-нан кейінгі snapshot басқа push-тың COMMIT-ін көрмей қалмасын)
		if (!onum::lock($company)) { $err('order', $u, 'num_lock'); continue; }
		db::query("START TRANSACTION");
		try {
			$ord = $o['order'];
			$ord['offline_uuid'] = $u; $ord['device_id'] = $did;
			// Оптом / Розница (035): касса кассирдің таңдаған точкасын жібереді (order.branch_id), компанияныкі болмаса — құрылғының точкасы
			$obr = point_ok($company, @$ord['branch_id'], $branch);
			$ord['company_id'] = $company; $ord['branch_id'] = $obr;
			unset($ord['synced_at']);
			// Дүкен (013): статус тек 4 «Сатылды» не 5 «Бас тарту» (5/6/10 → 5, қалғаны → 4)
			$st_in = (int)@$ord['order_status'];
			if (in_array($st_in, [5, 6, 10], true)) $ord['order_status'] = 5; elseif (!empty($ord['paid'])) $ord['order_status'] = 4;
			if (is_array(@$o['client'])) $ord['client_id'] = client_id($o['client'], $company);
			elseif (array_key_exists('client_id', $ord)) $ord['client_id'] = null;

			$ex = row("SELECT id, number".($kno ? ", rcode" : ", NULL rcode")." FROM retail_orders WHERE offline_uuid = '".esc($u)."' LIMIT 1");
			// Нөмірді сервер береді: кассаның нөмірі тек local_number-ге (жаңа заказда). Бар заказдың нөмірі өзгермейді (қайта push — сол нөмір)
			$local = (int)@$ord['number']; unset($ord['number'], $ord['local_number']);
			if (!$ex && $local > 0 && has_col('retail_orders', 'local_number')) $ord['local_number'] = $local;
			if ((!$ex || !(int)$ex['number']) && ($local > 0 || !empty($ord['paid']))) $ord['number'] = onum::next($company, $obr, @$ord['ins_dt']);
			// Чек коды (032): касса өзі береді (9 ЖЖААКК КК СССС Б). Сервер тексереді: Luhn, касса нөмірі осы құрылғыныкі, компанияда бос.
			// Жарамсыз не бос емес болса — сервер осы касса нөмірімен келесі кодты береді (жауапта rcodes). Бар код өзгермейді.
			$rc_in = (string)@$ord['rcode']; unset($ord['rcode']);
			if ($kno && !($ex && $ex['rcode']) && ($local > 0 || !empty($ord['paid']))) {
				$rc_ok = rcode::ok($rc_in) && rcode::kassa($rc_in) === $kno && !row("SELECT id FROM retail_orders WHERE company_id = '$company' AND rcode = '".esc($rc_in)."'".($ex ? " AND id <> '".(int)$ex['id']."'" : '')." LIMIT 1");
				$ord['rcode'] = $rc_ok ? $rc_in : rcode::next($company, $kno, @$ord['ins_dt']);
			}
			$sid = save_row('retail_orders', $ord, $ex ? (int)$ex['id'] : null);
			if (!$sid) throw new Exception('order_insert');

			// Еркін баға жолы (офлайн, 2026-12-09): product_id 0 + name → компанияның arh = 2 тауары (веб-кассадағы cashbox_uni-мен бір ереже). product_id 0 сақталмайды
			$lns = (array)@$o['products'];
			foreach ($lns as $li => $ln) if (is_array($ln) && !(int)@$ln['product_id']) { $lns[$li]['product_id'] = padd::uni($company, (string)@$ln['name']); unset($lns[$li]['name']); }
			save_lines($sid, $lns, $did);
			// Бір тапсырыс = бір точка (2026-12-05): құрылғының точкасынан басқа точканың тағамы бар заказ қабылданбайды
			if (has_col('product', 'branch_id') && row("SELECT p.id FROM retail_orders_products op JOIN product p ON p.id = op.product_id
				WHERE op.order_id = '$sid' AND p.branch_id IS NOT NULL AND p.branch_id != '$obr' LIMIT 1")) throw new Exception('branch_mix');

			// Тарих: тек әлі жоқ жазбалар қосылады
			if (table_exists('retail_orders_log')) foreach ((array)@$o['log'] as $l) {
				$lu = @$l['uuid'];
				if (!uuid_ok($lu) || row("SELECT id FROM retail_orders_log WHERE offline_uuid = '".esc($lu)."' LIMIT 1")) continue;
				unset($l['uuid']); $l['offline_uuid'] = $lu; $l['order_id'] = $sid;
				save_row('retail_orders_log', $l);
			}
			db::query("COMMIT");
			$res['orders'][$u] = $sid;
			$nr = row("SELECT number".($kno ? ", rcode" : ", NULL rcode")." FROM retail_orders WHERE id = '$sid'"); $num = (int)$nr['number'];
			if ($nr['rcode']) $res['rcodes'][$u] = $nr['rcode'];
			$res['order_list'][] = ['uuid' => $u, 'server_id' => $sid, 'number' => $num ?: null, 'rcode' => $nr['rcode'] ?: null];
			if ($num && $local > 0 && $num !== $local) $res['nums'][$u] = $num; // касса өз базасындағы нөмірді түзейді
			$pushed[$sid] = 1;

			// Telegram: программада токен жоқ, хабарды сервер жібереді. Тек заказ серверге алғаш келгенде
			// (offline_uuid бұрын болмаса), сондықтан қайта жүктелсе не өзгертілсе қайталанбайды.
			// Ұзақ офлайннан кейін (12 сағаттан ескі) жиналған заказдар топқа жіберілмейді.
			if (!$ex && (int)@$ord['paid'] == 1) {
				$made = '';
				foreach ((array)@$o['log'] as $l) if (@$l['field'] == 'created' && !empty($l['ins_dt'])) { $made = (string)$l['ins_dt']; break; }
				if ($made === '') $made = (string)(@$ord['upd_dt'] ?: @$ord['ins_dt']);
				$mt = strtotime($made);
				if ($mt && $mt > time() - 12 * 3600) $tg_new[$sid] = $mt < time() - 10 * 60 ? 'Касса программасынан кешігіп жүктелді (жасалған уақыты '.date('H:i', $mt).')' : '';
			}
		} catch (Throwable $e) {
			db::query("ROLLBACK");
			$err('order', $u, $e->getMessage());
		}
		onum::unlock($company);
	}

	// Склад: әр келген заказ өз бойынша түзеледі (бұрынғы 3 күндік reconcile орнына). order_sync тек айырмасын жазады,
	// сондықтан қайта жіберу не өзгерту қозғалысты қосарламайды (stock_move.order_id). Кэшбэк те сол сияқты (sync_order).
	$loy = is_file(__DIR__.'/../../config/loyalty.php');
	if ($loy) require_once __DIR__.'/../../config/loyalty.php';
	foreach (array_keys($pushed) as $sid) {
		stk::order_sync($sid);
		if ($loy) try { if (loyalty::on()) loyalty::sync_order((int)$sid); } catch (Throwable $e) { error_log('push cashback '.$sid.': '.$e->getMessage()); }
	}

	foreach ((array)@$b['shifts'] as $s) {
		$u = @$s['uuid'];
		if (!uuid_ok($u) || !is_array(@$s['shift'])) { $err('shift', $u, 'bad_shift'); continue; }
		$sh = $s['shift'];
		$sh['offline_uuid'] = $u; $sh['device_id'] = $did;
		$sbr = point_ok($company, @$sh['branch_id'], $branch); // Оптом / Розница: сменаның точкасы (035)
		$sh['company_id'] = $company; $sh['branch_id'] = $sbr; $sh['point_sale_id'] = $sbr;
		unset($sh['synced_at'], $sh['z_number']); // нөмір мен Z нөмірін сервер береді
		$lk = "shift_num_{$company}_{$sbr}"; stk::q("SELECT GET_LOCK(?, 5)", [$lk]);
		try {
			$ex = row("SELECT id FROM retail_shifts WHERE offline_uuid = '".esc($u)."' LIMIT 1");
			if (!$ex) $sh['number'] = (int)@row("SELECT count(*) c FROM retail_shifts WHERE company_id = '$company' AND branch_id = '$sbr'")['c'] + 1;
			else unset($sh['number']);
			$sid = save_row('retail_shifts', $sh, $ex ? (int)$ex['id'] : null);
			if (!$sid) { $err('shift', $u, 'shift_insert'); continue; }
			// Z нөмірі: смена жабылғанда, точка бойынша келесі нөмір (веб shift/get.php-дегідей), бір рет
			if (has_col('retail_shifts', 'z_number') && has_col('retail_shifts', 'status')) {
				$z = (int)stk::row("SELECT IFNULL(MAX(z_number), 0) m FROM retail_shifts WHERE company_id = ? AND branch_id = ?", [$company, $sbr])['m'] + 1;
				stk::q("UPDATE retail_shifts SET z_number = ? WHERE id = ? AND status = 'closed' AND z_number IS NULL", [$z, $sid]);
			}
		} finally { stk::q("SELECT RELEASE_LOCK(?)", [$lk]); }
		$res['shifts'][$u] = $sid;
		$n = stk::row("SELECT number".(has_col('retail_shifts', 'z_number') ? ', z_number' : ', NULL z_number')." FROM retail_shifts WHERE id = ?", [$sid]);
		$res['shift_nums'][$u] = ['number' => $n['number'] === null ? null : (int)$n['number'], 'z_number' => $n['z_number'] === null ? null : (int)$n['z_number']];
	}

	// Ақша енгізу/алу: смена әлі серверде жоқ болса — wait_shift (касса келесі push-та қайта жібереді)
	$sc_ok = table_exists('retail_shift_cash') && has_col('retail_shift_cash', 'offline_uuid');
	foreach ((array)@$b['shift_cash'] as $m) {
		$u = @$m['uuid']; $type = (string)@$m['type']; $amt = (int)@$m['amount'];
		if (!uuid_ok($u) || !in_array($type, ['in', 'out'], true) || $amt <= 0) { $err('shift_cash', $u, 'bad_shift_cash'); continue; }
		if (!$sc_ok) { $err('shift_cash', $u, 'not_supported'); continue; }
		$sh = shift_by_uuid(@$m['shift_uuid'], $company);
		if (!$sh) { $err('shift_cash', $u, 'wait_shift'); continue; }
		$uid = staff_uid(@$m['user_id'], $company) ?: (int)$sh['user_id'];
		if (!$uid) { $err('shift_cash', $u, 'bad_user'); continue; }
		$v = [(int)$sh['id'], $company, (int)$sh['branch_id'] ?: $branch, $uid, $type, mb_substr(trim(strip_tags((string)@$m['category'])), 0, 32), $amt,
			mb_substr(trim(strip_tags((string)@$m['comment'])), 0, 255), dt_ok(@$m['ins_dt']) ?: date('Y-m-d H:i:s')];
		try {
			$ex = stk::row("SELECT id FROM retail_shift_cash WHERE offline_uuid = ?", [$u]);
			if ($ex) {
				stk::q("UPDATE retail_shift_cash SET shift_id = ?, company_id = ?, branch_id = ?, user_id = ?, type = ?, category = ?, amount = ?, comment = ?, ins_dt = ? WHERE id = ?", array_merge($v, [(int)$ex['id']]));
				$res['shift_cash'][$u] = (int)$ex['id'];
			} else {
				stk::q("INSERT INTO retail_shift_cash (shift_id, company_id, branch_id, user_id, type, category, amount, comment, ins_dt, offline_uuid, device_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", array_merge($v, [$u, $did]));
				$res['shift_cash'][$u] = stk::id();
			}
		} catch (Throwable $e) {
			$ex = stk::row("SELECT id FROM retail_shift_cash WHERE offline_uuid = ?", [$u]); // бір мезгілде екі push: UNIQUE ұстайды
			if ($ex) $res['shift_cash'][$u] = (int)$ex['id']; else $err('shift_cash', $u, 'db_error');
		}
	}

	// Смена (не жоқ) және кассир: returns, debt_pays үшін ортақ. false = смена әлі келмеген
	$ctx = function ($x) use ($company) {
		$sh = null;
		if (isset($x['shift_uuid']) && $x['shift_uuid'] !== '' && $x['shift_uuid'] !== null) { $sh = shift_by_uuid($x['shift_uuid'], $company); if (!$sh) return false; }
		$uid = staff_uid(@$x['user_id'], $company) ?: ($sh ? (int)$sh['user_id'] : null);
		return [$sh ? (int)$sh['id'] : null, $uid ?: null, dt_ok(@$x['ins_dt']) ?: date('Y-m-d H:i:s')];
	};

	// Қайтару: rtn::create (склад, қарызды жабу, кэшбэк). Заказ әлі жоқ болса — wait_order. uuid бойынша бір рет
	$rt_ok = rtn::ok() && has_col('retail_return', 'offline_uuid');
	foreach ((array)@$b['returns'] as $r) {
		$u = @$r['uuid'];
		if (!uuid_ok($u) || !is_array(@$r['items']) || !$r['items']) { $err('return', $u, 'bad_return'); continue; }
		if (!$rt_ok) { $err('return', $u, 'not_supported'); continue; }
		$c = $ctx($r);
		if ($c === false) { $err('return', $u, 'wait_shift'); continue; }
		[$shift, $uid, $dt] = $c;
		if ($d = rtn::dup($u, $company, $uid)) { $res['returns'][$u] = $d['id']; continue; }
		$o = uuid_ok(@$r['order_uuid']) ? stk::row("SELECT * FROM retail_orders WHERE offline_uuid = ? AND company_id = ?", [$r['order_uuid'], $company]) : null;
		if (!$o) { $err('return', $u, uuid_ok(@$r['order_uuid']) ? 'wait_order' : 'bad_return'); continue; }
		// debt: ақша қайтарылмайды, rtn қарызды өзі жабады (debt_off); әдіс — заказдың төлем түрі
		$method = (string)@$r['method'];
		$m_debt = $method === 'debt';
		if ($method === 'debt') $method = rtn::def_method($o);
		if (!in_array($method, rtn::METHODS, true)) { $err('return', $u, 'bad_method'); continue; }
		if (!$m_debt && !paytp::on($company, $method)) { $err('return', $u, 'pay_off'); continue; } // өшірулі түрмен қайтару жоқ
		// Жолдар: order_product_uuid бойынша, жоқ болса product_id бойынша (қайтаруға қалғаны бар бірінші жол)
		$lines = rtn::lines((int)$o['id']);
		$byu = [];
		if (has_col('retail_orders_products', 'offline_uuid'))
			foreach (stk::all("SELECT id, offline_uuid FROM retail_orders_products WHERE order_id = ? AND offline_uuid IS NOT NULL", [(int)$o['id']]) as $x) $byu[$x['offline_uuid']] = (int)$x['id'];
		$qty = []; $bad = false;
		foreach ($r['items'] as $it) {
			$q = (int)@$it['qty'];
			if (!is_array($it) || $q <= 0) { $bad = true; break; }
			$lid = 0;
			if (uuid_ok(@$it['order_product_uuid'])) $lid = $byu[$it['order_product_uuid']] ?? 0;
			elseif ((int)@$it['product_id'])
				foreach ($lines as $l) if ((int)$l['product_id'] === (int)$it['product_id'] && $l['left'] - ($qty[$l['id']] ?? 0) >= $q) { $lid = (int)$l['id']; break; }
			if (!$lid) { $bad = true; break; }
			$qty[$lid] = ($qty[$lid] ?? 0) + $q;
		}
		if ($bad) { $err('return', $u, 'bad_line'); continue; }
		$x = rtn::create($company, (int)$o['branch_id'] ?: $branch, $uid, $shift, (int)$o['id'], $qty, $method, mb_substr(trim(strip_tags((string)@$r['reason'])), 0, 255), $dt, ['uuid' => $u, 'device_id' => $did]);
		if ($x['ok']) $res['returns'][$u] = (int)$x['id']; else $err('return', $u, 'return_'.$x['err']);
	}

	// Қарыз өтеу: dbt::repay. Клиент — заказдан (order_uuid), болмаса телефоннан. uuid бойынша бір рет
	$dp_ok = dbt::ok() && has_col('client_debt_pay', 'offline_uuid');
	foreach ((array)@$b['debt_pays'] as $d) {
		$u = @$d['uuid']; $amt = (int)@$d['amount']; $method = (string)@$d['method'];
		if (!uuid_ok($u) || $amt <= 0 || !in_array($method, dbt::METHODS, true)) { $err('debt_pay', $u, 'bad_debt_pay'); continue; }
		if (!$dp_ok) { $err('debt_pay', $u, 'not_supported'); continue; }
		if (!paytp::debt_on($company)) { $err('debt_pay', $u, 'debt_off'); continue; }
		if (!paytp::on($company, $method)) { $err('debt_pay', $u, 'pay_off'); continue; }
		if ($ex = stk::row("SELECT id FROM client_debt_pay WHERE offline_uuid = ? AND company_id = ?", [$u, $company])) { $res['debt_pays'][$u] = (int)$ex['id']; continue; }
		$oid = 0; $client = 0; $dbr = $branch;
		if (isset($d['order_uuid']) && $d['order_uuid'] !== null && $d['order_uuid'] !== '') {
			$o = uuid_ok($d['order_uuid']) ? stk::row("SELECT id, client_id, branch_id FROM retail_orders WHERE offline_uuid = ? AND company_id = ?", [$d['order_uuid'], $company]) : null;
			if (!$o) { $err('debt_pay', $u, uuid_ok($d['order_uuid']) ? 'wait_order' : 'bad_debt_pay'); continue; }
			$oid = (int)$o['id']; $client = (int)$o['client_id']; $dbr = (int)$o['branch_id'] ?: $branch;
		}
		if (!$client) {
			$ph = substr(preg_replace('/\D/', '', (string)@$d['client_phone']), -10);
			$cl = strlen($ph) == 10 ? stk::row("SELECT id FROM company_client WHERE company_id = ? AND phone = ? LIMIT 1", [$company, $ph]) : null;
			$client = $cl ? (int)$cl['id'] : 0;
		}
		if (!$client) { $err('debt_pay', $u, 'no_client'); continue; }
		$c = $ctx($d);
		if ($c === false) { $err('debt_pay', $u, 'wait_shift'); continue; }
		[$shift, $uid, $dt] = $c;
		$e = dbt::repay($company, $dbr, $uid, $shift, $client, $amt, $method, $dt, ['uuid' => $u, 'device_id' => $did, 'order_id' => $oid]);
		$ex = $e === '' ? stk::row("SELECT id FROM client_debt_pay WHERE offline_uuid = ?", [$u]) : null;
		if ($ex) $res['debt_pays'][$u] = (int)$ex['id']; else $err('debt_pay', $u, 'debt_'.($e ?: 'error'));
	}

	db::query("UPDATE company_device SET last_push_dt = '".date('Y-m-d H:i:s')."' WHERE id = '$did'");
	// Бос map-тар JSON-да {} болып кетеді (жаңа касса объект күтеді; poswin екеуін де оқиды)
	foreach (['orders', 'shifts', 'shift_cash', 'returns', 'debt_pays', 'nums', 'shift_nums'] as $k) $res[$k] = (object)$res[$k];
	if (!$tg_new) out($res);

	// Жауапты бірден қайтарамыз (программа күтпейді), Telegram артынан жіберіледі
	$resp = json_encode($res, JSON_UNESCAPED_UNICODE);
	ignore_user_abort(true);
	set_time_limit(120);
	if (function_exists('fastcgi_finish_request')) {
		echo $resp;
		fastcgi_finish_request();
	} else {
		while (ob_get_level()) ob_end_clean();
		header('Connection: close');
		header('Content-Encoding: none');
		header('Content-Length: '.strlen($resp));
		echo $resp;
		flush();
	}
	require_once __DIR__.'/../../config/tg_order.php';
	foreach ($tg_new as $sid => $note) tg_order_send($sid, $note);
	exit();
