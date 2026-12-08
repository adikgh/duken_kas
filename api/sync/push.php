<?php
	// Кассадан серверге: заказдар (тауарларымен, статус тарихымен) және сменалар.
	// Әр жазбаның offline_uuid-і бар, сондықтан қайта жіберілсе, қосарланбайды, жаңартылады.
	require __DIR__.'/lib.php';

	$dev = device();
	$company = (int)$dev['company_id'];
	$branch = (int)$dev['branch_id'];
	$did = (int)$dev['id'];
	// 2026-12-08 (Duken): офлайн кассадан келген заказдар бойынша склад қалдығын түзеу (жауаптан кейін)
	require_once __DIR__.'/../../config/stock.php';
	register_shutdown_function(function () use ($company) { stk::reconcile($company, 3); });
	$b = body();
	$uuid_ok = function ($u) { return is_string($u) && preg_match('/^[a-f0-9-]{36}$/', $u); };

	$res = ['ok' => true, 'orders' => [], 'shifts' => [], 'errors' => []];
	$tg_new = []; // серверге алғаш келген төленген заказдар: Telegram хабары (sid => ескерту)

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

	foreach ((array)@$b['orders'] as $o) {
		$u = @$o['uuid'];
		if (!$uuid_ok($u) || !is_array(@$o['order'])) { $res['errors'][] = ['uuid' => $u, 'error' => 'bad_order']; continue; }
		db::query("START TRANSACTION");
		try {
			$ord = $o['order'];
			$ord['offline_uuid'] = $u; $ord['device_id'] = $did;
			$ord['company_id'] = $company; $ord['branch_id'] = $branch;
			unset($ord['synced_at']);
			if (is_array(@$o['client'])) $ord['client_id'] = client_id($o['client'], $company);
			elseif (array_key_exists('client_id', $ord)) $ord['client_id'] = null;

			$ex = row("SELECT id FROM retail_orders WHERE offline_uuid = '".esc($u)."' LIMIT 1");
			$sid = save_row('retail_orders', $ord, $ex ? (int)$ex['id'] : null);
			if (!$sid) throw new Exception('order_insert');

			// Тауарлар: толық ауыстырамыз (касса — заказдың жалғыз иесі)
			db::query("DELETE FROM retail_orders_products WHERE order_id = '$sid'");
			foreach ((array)@$o['products'] as $p) {
				if (!is_array($p)) continue;
				$p['order_id'] = $sid;
				save_row('retail_orders_products', $p);
			}
			// Бір тапсырыс = бір точка (2026-12-05): құрылғының точкасынан басқа точканың тағамы бар заказ қабылданбайды
			if (has_col('product', 'branch_id') && row("SELECT p.id FROM retail_orders_products op JOIN product p ON p.id = op.product_id
				WHERE op.order_id = '$sid' AND p.branch_id IS NOT NULL AND p.branch_id != '$branch' LIMIT 1")) throw new Exception('branch_mix');

			// Тарих: тек әлі жоқ жазбалар қосылады
			if (table_exists('retail_orders_log')) foreach ((array)@$o['log'] as $l) {
				$lu = @$l['uuid'];
				if (!$uuid_ok($lu) || row("SELECT id FROM retail_orders_log WHERE offline_uuid = '".esc($lu)."' LIMIT 1")) continue;
				unset($l['uuid']); $l['offline_uuid'] = $lu; $l['order_id'] = $sid;
				save_row('retail_orders_log', $l);
			}
			// Ортақ нөмір (order_num_mode = 1): офлайн касса берген нөмір сол күні басқа точкада бар болса — жаңа нөмір, касса өз базасын түзетеді
			if (!$ex && (int)@$ord['number'] && has_col('company', 'order_num_mode') && (int)@row("SELECT order_num_mode m FROM company WHERE id = '$company'")['m'] == 1) {
				$odt = (string)(@$ord['ins_dt'] ?: date('Y-m-d H:i:s'));
				$ns = date('Y-m-d 06:00:00', strtotime($odt.' -6 hours')); $ne = date('Y-m-d 06:00:00', strtotime($ns.' +1 day'));
				if (row("SELECT id FROM retail_orders WHERE company_id = '$company' AND number = '".(int)$ord['number']."' AND id <> '$sid' AND ins_dt >= '$ns' AND ins_dt < '$ne' LIMIT 1")) {
					$nn = (int)@row("SELECT max(number) n FROM retail_orders WHERE company_id = '$company' AND ins_dt >= '$ns' AND ins_dt < '$ne'")['n'] + 1;
					db::query("UPDATE retail_orders SET number = '$nn' WHERE id = '$sid'");
					$res['nums'][$u] = $nn;
				}
			}
			db::query("COMMIT");
			$res['orders'][$u] = $sid;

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
			$res['errors'][] = ['uuid' => $u, 'error' => $e->getMessage()];
		}
	}

	foreach ((array)@$b['shifts'] as $s) {
		$u = @$s['uuid'];
		if (!$uuid_ok($u) || !is_array(@$s['shift'])) { $res['errors'][] = ['uuid' => $u, 'error' => 'bad_shift']; continue; }
		$sh = $s['shift'];
		$sh['offline_uuid'] = $u; $sh['device_id'] = $did;
		$sh['company_id'] = $company; $sh['branch_id'] = $branch; $sh['point_sale_id'] = $branch;
		unset($sh['synced_at']);
		$ex = row("SELECT id FROM retail_shifts WHERE offline_uuid = '".esc($u)."' LIMIT 1");
		if (!$ex) $sh['number'] = (int)@row("SELECT count(*) c FROM retail_shifts WHERE company_id = '$company' AND branch_id = '$branch'")['c'] + 1;
		else unset($sh['number']);
		$sid = save_row('retail_shifts', $sh, $ex ? (int)$ex['id'] : null);
		if ($sid) $res['shifts'][$u] = $sid; else $res['errors'][] = ['uuid' => $u, 'error' => 'shift_insert'];
	}

	db::query("UPDATE company_device SET last_push_dt = '".date('Y-m-d H:i:s')."' WHERE id = '$did'");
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
