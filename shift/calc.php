<?
	// Кассирдің өз қабылдаған ақшасы: смена ішіндегі сатылымдардың қолма-қол, Kaspi QR және аударым сомасы
	function shift_calc($company, $branch, $user_id, $start, $end) {
		$col = function($c) { return mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE '$c'")) > 0; };
		$has_tr = $col('pay_transfer');
		$has_bk = $col('pay_bank'); // Перевод (036); transfer = Карта

		// «Отказ» (money=none) есепке кірмейді
		$st_off = []; $st_none = [];
		$q = db::query("select id, money from retail_orders_status where money <> 'full'");
		while ($r = mysqli_fetch_assoc($q)) { $st_off[] = (int)$r['id']; if ($r['money'] != 'kept') $st_none[] = (int)$r['id']; }
		// Қайтару құжаты (retail_return) бар тапсырыс кейін отказ (none) болса да сатылым ретінде кіреді: ақша шынымен түсті, құжаттағы қайтарулар мен
		// отказдағы қалғаны (төменде) кассадан шығады — сонда ештеңе екі рет шегерілмейді де, жоғалмайды да.
		$has_rr = mysqli_num_rows(db::query("SHOW TABLES LIKE 'retail_return'")) > 0;
		$rr_ok = $has_rr ? " or exists (select 1 from retail_return rr where rr.order_id = retail_orders.id)" : '';
		$st_cond = $st_none ? "and (order_status is null or order_status not in (".implode(',', $st_none).")$rr_ok)" : '';

		$res = ['cash' => 0, 'qr' => 0, 'transfer' => 0, 'bank' => 0, 'my' => 0, 'cnt' => 0, 'off' => 0];

		$base = "from retail_orders where company_id = '$company' and branch_id = '$branch' and user_id = '$user_id' and paid = 1 and ins_dt >= '$start' and ins_dt <= '$end'";
		if ($st_off) $res['off'] = (int)mysqli_fetch_assoc(db::query("select count(*) c $base and order_status in (".implode(',', $st_off).")"))['c'];

		$q = db::query("select * $base $st_cond");
		while ($o = mysqli_fetch_assoc($q)) {
			$res['cash'] += (int)$o['pay_cash']; $res['qr'] += (int)$o['pay_qr'];
			if ($has_tr) $res['transfer'] += (int)$o['pay_transfer'];
			if ($has_bk) $res['bank'] += (int)$o['pay_bank'];
			$res['cnt']++;
		}

		// Қолма-қол қайтарулар және ескі қарыздың төленуі (смена терезесінде, осы кассир қабылдаған).
		// Қайтару: тапсырыс статусы «отказ» (none) не «бізде қалды» (kept) болды. none тапсырыс осы смена ішінде сатылса — жоғарыда есептен шыққан,
		// сондықтан тек бұрынғы сменадағы сатылымы (не басқа кассирдікі) қайтарылса шегеріледі. kept: қайтарылатын нал = pay_cash - бізде қалған нал бөлігі.
		// Қарыз: тапсырыс бұрын сатылып, ақшасы қазір түсті (orders/get.php?mark_paid, accept_order) — ins_dt терезеден тыс болғандықтан жоғарыда кірмеген.
		$res['cash_ret'] = 0; $res['debt_cash'] = 0; $res['cash_sales'] = $res['cash'];
		if (class_exists('stk', false) && $start && $end) {
			$u = (int)$user_id; $cp = (int)$company; $br = (int)$branch;
			$none_set = array_map('strval', $st_none);
			// Қайтару құжаты бар тапсырыс кейін статуспен отказ болса: құжаттағы қолма-қол қайтарым (dc) жоғарыдағы құжат сұранысында есептелген,
			// сондықтан статус бойынша тек қалғаны (pay_cash − dc) шығады. Құжатсыз тапсырыс — бұрынғыдай.
			$dc = $has_rr ? "(select ifnull(sum(rr.refund_sum), 0) from retail_return rr where rr.order_id = o.id and rr.method = 'cash')" : '0';
			$hd = $has_rr ? "(select count(*) from retail_return rr where rr.order_id = o.id)" : '0';
			if ($st_off) {
				$in = implode(',', array_map('intval', $st_off));
				foreach (stk::all("select o.order_status, o.ins_dt, o.user_id, o.pay_cash, o.pay_qr, o.kept_sum, $dc dc, $hd hd".($has_tr ? ', o.pay_transfer' : ', 0 pay_transfer').($has_bk ? ', o.pay_bank' : ', 0 pay_bank')." from retail_orders_log l join retail_orders o on o.id = l.order_id
					where l.field = 'status' and l.new_value in ($in) and (l.old_value is null or l.old_value not in ($in)) and l.user_id = ? and l.ins_dt >= ? and l.ins_dt <= ?
					and o.company_id = ? and o.branch_id = ? and o.paid = 1 and o.order_status in ($in)", [$u, $start, $end, $cp, $br]) as $r) {
					if (in_array((string)$r['order_status'], $none_set, true)) {
						if ((int)$r['hd'] > 0) $res['cash_ret'] += max(0, (int)$r['pay_cash'] - (int)$r['dc']);
						elseif ($r['ins_dt'] < $start || (int)$r['user_id'] !== $u) $res['cash_ret'] += (int)$r['pay_cash'];
					} else {
						$kept_cash = min((int)$r['pay_cash'], max(0, (int)$r['kept_sum'] - (int)$r['pay_qr'] - (int)$r['pay_transfer'] - (int)$r['pay_bank']));
						$res['cash_ret'] += max(0, (int)$r['pay_cash'] - $kept_cash - (int)$r['dc']);
					}
				}
			}
			foreach (stk::all("select o.pay_cash, o.pay_qr".($has_tr ? ', o.pay_transfer' : ', 0 pay_transfer').($has_bk ? ', o.pay_bank' : ', 0 pay_bank')." from retail_orders_log l join retail_orders o on o.id = l.order_id
				where l.field = 'payment_method' and l.old_value = 'unpaid' and l.user_id = ? and l.ins_dt >= ? and l.ins_dt <= ?
				and o.company_id = ? and o.branch_id = ? and o.paid = 1 and (o.ins_dt < ? or ifnull(o.user_id, 0) <> ?)".($st_none ? " and (o.order_status is null or o.order_status not in (".implode(',', $st_none)."))" : ''),
				[$u, $start, $end, $cp, $br, $start, $u]) as $r) {
				$res['debt_cash'] += (int)$r['pay_cash']; $res['cash'] += (int)$r['pay_cash'];
				$res['qr'] += (int)$r['pay_qr']; $res['transfer'] += (int)$r['pay_transfer']; $res['bank'] += (int)$r['pay_bank'];
			}
			// Жаңа қарыз өтеулері (client_debt_pay: қарызға сатылған тапсырыстар) — құжаттан, лог арқылы емес: бір рет қана кіреді
			$res['debt_pay'] = 0;
			if (mysqli_num_rows(db::query("SHOW TABLES LIKE 'client_debt_pay'")) > 0)
				foreach (stk::all("select method, sum(amount) a from client_debt_pay where company_id = ? and branch_id = ? and user_id = ? and ins_dt >= ? and ins_dt <= ? group by method", [$cp, $br, $u, $start, $end]) as $r) {
					$a = (int)$r['a']; $res['debt_pay'] += $a;
					if ($r['method'] == 'cash') { $res['cash'] += $a; $res['debt_cash'] += $a; }
					elseif ($r['method'] == 'qr') $res['qr'] += $a;
					elseif ($r['method'] == 'transfer') $res['transfer'] += $a;
					elseif ($r['method'] == 'bank') $res['bank'] += $a;
				}
			// Қайтару құжаттары: қолма-қол қайтарылған сома кассадан шығады (QR/аударыммен қайтарылғаны — тек көрсетіледі)
			$res['ret_qr'] = 0; $res['ret_transfer'] = 0; $res['ret_bank'] = 0;
			if ($has_rr)
				foreach (stk::all("select method, sum(refund_sum) a from retail_return where company_id = ? and branch_id = ? and user_id = ? and ins_dt >= ? and ins_dt <= ? group by method", [$cp, $br, $u, $start, $end]) as $r) {
					$a = (int)$r['a'];
					if ($r['method'] == 'cash') $res['cash_ret'] += $a;
					elseif ($r['method'] == 'qr') $res['ret_qr'] += $a;
					elseif ($r['method'] == 'transfer') $res['ret_transfer'] += $a;
					elseif ($r['method'] == 'bank') $res['ret_bank'] += $a;
				}
		}
		$res['my'] = $res['cash'] + $res['qr'] + $res['transfer'] + $res['bank'];
		return $res;
	}

	// Смена есебінің Telegram мәтіні (config/tg_report.php: tgr_head, tgr_money, tgr_h)
	// $x (міндетті емес) — кассадағы ақша: ['opening', 'in', 'out', 'expected', 'counted', 'diff']
	function shift_tg_text($s, $company, $branch, $number, $cashier, $start, $end, $comment = '', $x = null) {
		$t = tgr_head('🧾', 'Смена жабылды №' . (int)$number, $company, $branch, $end);
		$t .= "<b>Кассир:</b> " . tgr_h($cashier) . "\n";
		$t .= "<b>Ашылды:</b> " . date('d.m H:i', strtotime($start)) . " · <b>Жабылды:</b> " . date('d.m H:i', strtotime($end)) . "\n\n";
		$t .= "<b>Чек саны:</b> " . (int)$s['cnt'] . "\n";
		foreach (['bank' => 'Аударым', 'qr' => 'Kaspi QR', 'transfer' => 'Карта', 'cash' => 'Қолма-қол'] as $k => $nm)
			if ((int)@$s[$k]) $t .= "  • $nm: " . tgr_money($s[$k]) . "\n";
		$t .= "<b>Барлығы (кассирде):</b> " . tgr_money($s['my']) . "\n";
		if ((int)$s['off']) $t .= "<b>Отказ:</b> " . (int)$s['off'] . "\n";
		if ($x) {
			$sg = function ($n) { $n = (int)$n; return ($n > 0 ? '+' : ($n < 0 ? '−' : '')) . tgr_money(abs($n)); };
			$t .= "\n<b>Касса (қолма-қол)</b>\n";
			$t .= "  • Бастапқы ақша: " . tgr_money($x['opening']) . "\n";
			$t .= "  • Қолма-қол сатылым: " . tgr_money((int)$s['cash']) . "\n";
			if ((int)$s['cash_ret']) $t .= "  • Қайтарулар: −" . tgr_money($s['cash_ret']) . "\n";
			if ((int)@$s['ret_qr']) $t .= "  • Қайтару Kaspi QR-мен (кассадан емес): " . tgr_money($s['ret_qr']) . "\n";
			if ((int)@$s['ret_bank']) $t .= "  • Қайтару аударыммен (кассадан емес): " . tgr_money($s['ret_bank']) . "\n";
			if ((int)@$s['ret_transfer']) $t .= "  • Қайтару картаға (кассадан емес): " . tgr_money($s['ret_transfer']) . "\n";
			if ((int)$x['in']) $t .= "  • Енгізілді: +" . tgr_money($x['in']) . "\n";
			if ((int)$x['out']) $t .= "  • Алынды: −" . tgr_money($x['out']) . "\n";
			$t .= "<b>Болуы тиіс:</b> " . tgr_money($x['expected']) . "\n";
			$t .= "<b>Санап тапсырылды:</b> " . tgr_money($x['counted']) . "\n";
			$t .= "<b>Айырма:</b> " . ((int)$x['diff'] === 0 ? 'жоқ' : $sg($x['diff']) . ((int)$x['diff'] > 0 ? ' (артық)' : ' (кем)')) . "\n";
		}
		$comment = trim(strip_tags((string)$comment));
		if ($comment !== '') $t .= "\n<b>Түсініктеме:</b> " . tgr_h(mb_substr($comment, 0, 300)) . "\n";
		return $t;
	}
