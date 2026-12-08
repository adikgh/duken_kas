<?
	// Кассирдің өз қабылдаған ақшасы: смена ішіндегі сатылымдардың қолма-қол, Kaspi QR және аударым сомасы
	function shift_calc($company, $branch, $user_id, $start, $end) {
		$col = function($c) { return mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE '$c'")) > 0; };
		$has_tr = $col('pay_transfer');

		// «Отказ» (money=none) есепке кірмейді
		$st_off = []; $st_none = [];
		$q = db::query("select id, money from retail_orders_status where money <> 'full'");
		while ($r = mysqli_fetch_assoc($q)) { $st_off[] = (int)$r['id']; if ($r['money'] != 'kept') $st_none[] = (int)$r['id']; }
		$st_cond = $st_none ? "and (order_status is null or order_status not in (".implode(',', $st_none)."))" : '';

		$res = ['cash' => 0, 'qr' => 0, 'transfer' => 0, 'my' => 0, 'cnt' => 0, 'off' => 0];

		$base = "from retail_orders where company_id = '$company' and branch_id = '$branch' and user_id = '$user_id' and paid = 1 and ins_dt >= '$start' and ins_dt <= '$end'";
		if ($st_off) $res['off'] = (int)mysqli_fetch_assoc(db::query("select count(*) c $base and order_status in (".implode(',', $st_off).")"))['c'];

		$q = db::query("select * $base $st_cond");
		while ($o = mysqli_fetch_assoc($q)) {
			$res['cash'] += (int)$o['pay_cash']; $res['qr'] += (int)$o['pay_qr'];
			if ($has_tr) $res['transfer'] += (int)$o['pay_transfer'];
			$res['cnt']++;
		}
		$res['my'] = $res['cash'] + $res['qr'] + $res['transfer'];
		return $res;
	}

	// Смена есебінің Telegram мәтіні (config/tg_report.php: tgr_head, tgr_money, tgr_h)
	function shift_tg_text($s, $company, $branch, $number, $cashier, $start, $end, $comment = '') {
		$t = tgr_head('🧾', 'Смена жабылды №' . (int)$number, $company, $branch, $end);
		$t .= "<b>Кассир:</b> " . tgr_h($cashier) . "\n";
		$t .= "<b>Ашылды:</b> " . date('d.m H:i', strtotime($start)) . " · <b>Жабылды:</b> " . date('d.m H:i', strtotime($end)) . "\n\n";
		$t .= "<b>Тапсырыс:</b> " . (int)$s['cnt'] . "\n";
		foreach (['cash' => 'Қолма-қол', 'qr' => 'Kaspi QR', 'transfer' => 'Аударым'] as $k => $nm)
			if ((int)$s[$k]) $t .= "  • $nm: " . tgr_money($s[$k]) . "\n";
		$t .= "<b>Барлығы (кассирде):</b> " . tgr_money($s['my']) . "\n";
		if ((int)$s['off']) $t .= "<b>Отказ:</b> " . (int)$s['off'] . "\n";
		$comment = trim(strip_tags((string)$comment));
		if ($comment !== '') $t .= "\n<b>Түсініктеме:</b> " . tgr_h(mb_substr($comment, 0, 300)) . "\n";
		return $t;
	}
