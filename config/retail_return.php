<?
	// Ішінара қайтару (006_debt_return.sql): retail_return (құжат, өз нөмірі) + retail_return_item (жолдар).
	// Түпнұсқа тапсырыс сатылым болып қалады, әр жолдың қайтарылған саны осы құжаттардан есептеледі.
	// Склад: stk::move 'return' (тапсырыс қайдан шығарса сол склад), қозғалыс ret_id-мен белгіленеді — stk::order_sync қайта санамайды.
	class rtn {
		const METHODS = ['bank', 'qr', 'transfer', 'cash']; // bank = Перевод (036), transfer = Карта
		private static $ok = null;

		public static function ok() {
			if (self::$ok === null) {
				try {
					self::$ok = mysqli_num_rows(db::query("SHOW TABLES LIKE 'retail_return'")) > 0
						&& mysqli_num_rows(db::query("SHOW TABLES LIKE 'retail_return_item'")) > 0;
				} catch (Throwable $e) { self::$ok = false; }
			}
			return self::$ok;
		}

		// Тапсырыс жолдары: sold, returned, left (қайтаруға болады), unit (жеңілдік ескерілген бағасы)
		public static function lines($oid) {
			$o = stk::row("select total from retail_orders where id = ?", [(int)$oid]);
			$rows = stk::all("select op.id, op.product_id, op.quantity, op.price, ifnull(op.weight, 0) weight, p.name_ru, p.name_kz, p.unit punit,
				ifnull((select sum(i.qty) from retail_return_item i where i.order_product_id = op.id), 0) ret
				from retail_orders_products op left join product p on p.id = op.product_id where op.order_id = ? order by op.id", [(int)$oid]);
			$gross = 0; foreach ($rows as $r) $gross += (int)$r['quantity'] * (int)$r['price'];
			$ratio = $gross > 0 && $o ? min(1, (int)$o['total'] / $gross) : 1; // акция/кэшбэк жеңілдігі қайтарым сомасына пропорционал
			foreach ($rows as &$r) {
				// Салмақты жол (weight > 0): қайтару үлеспен (0,5 = жолдың жартысы), дана жолы — бүтін сан (019_return_qty_decimal.sql)
				$r['kg'] = (float)$r['weight'] > 0;
				$r['sold'] = (float)$r['quantity']; $r['ret'] = round((float)$r['ret'], 4); $r['left'] = max(0, round($r['sold'] - $r['ret'], 4));
				if (!$r['kg']) { $r['sold'] = (int)$r['sold']; $r['ret'] = (int)round($r['ret']); $r['left'] = (int)round($r['left']); }
				$r['unit'] = $ratio * (int)$r['price'];
				$r['name'] = trim((string)($r['name_kz'] ?: $r['name_ru'])) ?: '#'.(int)$r['product_id'];
			}
			return $rows;
		}
		// Қайтаруға болатын нәрсе бар ма
		public static function can($o) {
			if (!self::ok() || !$o || (int)$o['paid'] !== 1 || in_array((int)$o['order_status'], [5, 6, 10], true)) return false;
			foreach (self::lines($o['id']) as $l) if ($l['left'] > 0) return true;
			return false;
		}
		// Бастапқы төлем түрі (қайтару әдісінің әдепкісі)
		public static function def_method($o) {
			$m = (string)$o['payment_method'];
			if (in_array($m, self::METHODS, true)) return $m;
			$best = 'cash'; $mx = (int)$o['pay_cash'];
			if ((int)$o['pay_qr'] > $mx) { $best = 'qr'; $mx = (int)$o['pay_qr']; }
			if ((int)@$o['pay_transfer'] > $mx) { $best = 'transfer'; $mx = (int)$o['pay_transfer']; }
			if ((int)@$o['pay_bank'] > $mx) $best = 'bank';
			return $best;
		}

		public static function get($id, $company) {
			return stk::row("select r.*, o.number onum, o.phone, o.client_id from retail_return r left join retail_orders o on o.id = r.order_id where r.id = ? and r.company_id = ?", [(int)$id, (int)$company]);
		}
		public static function items($rid) {
			// kg — салмақты жолда қайтарылған кг (qty үлесі × сатылған кг), дана жолында null
			return stk::all("select i.*, p.name_ru, p.name_kz, p.unit punit, if(ifnull(op.weight, 0) > 0, round(i.qty * op.weight, 3), null) kg
				from retail_return_item i left join product p on p.id = i.product_id left join retail_orders_products op on op.id = i.order_product_id where i.return_id = ? order by i.id", [(int)$rid]);
		}

		// $qty: [order_product_id => қайтарылатын саны]. Қайтарады ['ok' => bool, 'id' => .., 'err' => код]
		// $ext (офлайн касса, api/sync/push.php): ['uuid' => offline_uuid, 'device_id' => ..]. uuid бұрын жазылса — сол құжат қайтады ('dup' => true),
		// склад/қарыз қайта жазылмайды, кэшбэк тек жазылмай қалса ғана (on_return бір құжатқа бір рет)
		public static function create($company, $branch, $uid, $shift, $oid, array $qty, $method, $reason, $dt, array $ext = []) {
			$oid = (int)$oid;
			$uu = isset($ext['uuid']) && preg_match('/^[a-f0-9-]{36}$/', (string)$ext['uuid']) ? (string)$ext['uuid'] : null;
			if (!self::ok() || !in_array($method, self::METHODS, true)) return ['ok' => false, 'err' => 'bad'];
			stk::order_sync($oid, $uid); // сатылым қозғалысы жазылғанына көз жеткіземіз (қайтару сол складқа)
			$lk = "return_order_$oid"; stk::q("select get_lock(?, 5)", [$lk]);
			try {
				if ($uu && ($d = self::dup($uu, $company, $uid))) return $d;
				$o = stk::row("select * from retail_orders where id = ? and company_id = ?", [$oid, (int)$company]);
				if (!$o || (int)$o['paid'] !== 1 || in_array((int)$o['order_status'], [5, 6, 10], true)) return ['ok' => false, 'err' => 'order'];
				$lines = self::lines($oid); $pick = []; $tot = 0; $all_back = true;
				foreach ($lines as $l) {
					$q = max(0, round((float)($qty[$l['id']] ?? 0), 4));
					if (!$l['kg'] && $q != floor($q)) return ['ok' => false, 'err' => 'over'];
					if ($q > $l['left'] + 0.00005) return ['ok' => false, 'err' => 'over'];
					$q = min($q, $l['left']);
					if ($q > 0) { $s = (int)round($l['unit'] * $q); $pick[] = [$l, $q, $s]; $tot += $s; }
					if ($l['left'] - $q > 0.00005) $all_back = false;
				}
				if (!$pick) return ['ok' => false, 'err' => 'empty'];
				$prev = stk::row("select ifnull(sum(total), 0) t, ifnull(sum(refund_sum), 0) rf from retail_return where order_id = ?", [$oid]);
				// барлық жол қайтса — қалған соманы толық береміз (дөңгелектеу айырмасы қалмайды)
				if ($all_back) { $tot = max(0, (int)$o['total'] - (int)$prev['t']); $pick[count($pick) - 1][2] += $tot - array_sum(array_column($pick, 2)); }
				$tot = min($tot, max(0, (int)$o['total'] - (int)$prev['t']));
				// қарыз бар болса, алдымен қарыз жабылады, ақша тек қалғанына қайтады
				$debt_off = min($tot, dbt::order_rest($oid));
				$paid_now = (int)$o['pay_cash'] + (int)$o['pay_qr'] + (int)@$o['pay_transfer'] + (int)@$o['pay_bank'];
				$refund = min($tot - $debt_off, max(0, $paid_now - (int)$prev['rf']));
				$no = (int)stk::row("select ifnull(max(number), 0) m from retail_return where company_id = ? and branch_id = ?", [(int)$company, (int)$o['branch_id']])['m'] + 1;
				mysqli_begin_transaction(db::$connect);
				try {
					stk::q("insert into retail_return (company_id, branch_id, number, order_id, user_id, shift_id, method, total, refund_sum, debt_off, reason, ins_dt) values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
						[(int)$company, (int)$o['branch_id'], $no, $oid, $uid ? (int)$uid : null, $shift ? (int)$shift : null, $method, $tot, $refund, $debt_off, mb_substr($reason, 0, 255), $dt]);
					$rid = stk::id();
					if ($uu) stk::q("update retail_return set offline_uuid = ?, device_id = ? where id = ?", [$uu, isset($ext['device_id']) ? (int)$ext['device_id'] : null, $rid]);
					foreach ($pick as [$l, $q, $s])
						stk::q("insert into retail_return_item (return_id, order_product_id, product_id, qty, price, sum) values (?, ?, ?, ?, ?, ?)", [$rid, (int)$l['id'], (int)$l['product_id'], $q, (int)$l['price'], $s]);
					if (stk::ok()) self::to_stock($company, $o, $pick, $rid, $uid);
					mysqli_commit(db::$connect);
				} catch (Throwable $e) { mysqli_rollback(db::$connect); error_log('rtn::create: '.$e->getMessage()); return ['ok' => false, 'err' => 'error']; }
				// Кэшбэк (loyalty::on_return): түскені үлесіне қарай алынады, кэшбэкпен төленгені үлесіне қарай баланска қайтады. Қайтару құжаты сақталғаннан кейін, өз транзакциясымен
				$cb = ['back' => 0, 'earn' => 0];
				if (!empty($o['client_id'])) {
					try { require_once __DIR__.'/loyalty.php'; $cb = loyalty::on_return($o, $rid, (int)$prev['t'], (int)$prev['t'] + $tot, $uid); }
					catch (Throwable $e) { error_log('rtn::create cashback: '.$e->getMessage()); }
				}
				if (function_exists('order_log')) order_log($oid, 'return', '', '#'.$no.' '.$tot.($cb['back'] || $cb['earn'] ? ' cb+'.$cb['back'].' cb-'.$cb['earn'] : ''));
				return ['ok' => true, 'id' => $rid, 'number' => $no, 'total' => $tot, 'refund' => $refund, 'debt_off' => $debt_off, 'cb_back' => (int)$cb['back'], 'cb_earn' => (int)$cb['earn']];
			} finally { stk::q("select release_lock(?)", [$lk]); }
		}

		// uuid бойынша бұрын жазылған құжат: кэшбэк жазылмай қалса (құлау), қайта тексеріледі (тег ret#id бойынша бір рет)
		public static function dup($uu, $company, $uid) {
			$r = stk::row("select * from retail_return where offline_uuid = ? and company_id = ?", [$uu, (int)$company]);
			if (!$r) return null;
			$o = stk::row("select * from retail_orders where id = ?", [(int)$r['order_id']]);
			$cb = $o && !empty($o['client_id']) && mysqli_num_rows(db::query("SHOW TABLES LIKE 'company_client_cashback'")) > 0
				? stk::row("select count(*) n from company_client_cashback where order_id = ? and (note = ? or note like ?)", [(int)$o['id'], 'ret#'.(int)$r['id'], 'ret#'.(int)$r['id'].' %']) : null;
			if ($cb && !(int)$cb['n']) {
				$prev = (int)stk::row("select ifnull(sum(total), 0) t from retail_return where order_id = ? and id < ?", [(int)$r['order_id'], (int)$r['id']])['t'];
				try { require_once __DIR__.'/loyalty.php'; loyalty::on_return($o, (int)$r['id'], $prev, $prev + (int)$r['total'], $uid); }
				catch (Throwable $e) { error_log('rtn::dup cashback: '.$e->getMessage()); }
			}
			return ['ok' => true, 'dup' => true, 'id' => (int)$r['id'], 'number' => (int)$r['number'], 'total' => (int)$r['total'], 'refund' => (int)$r['refund_sum'], 'debt_off' => (int)$r['debt_off']];
		}

		// Қайтарылған тауар сатылым шыққан складқа: өзіндік құны = қазіргі орташа құн
		private static function to_stock($company, $o, array $pick, $rid, $uid) {
			$w = stk::row("select warehouse_id from stock_move where order_id = ? and ret_id is null order by id limit 1", [(int)$o['id']]);
			$wh = $w ? (int)$w['warehouse_id'] : stk::wh_default($company, (int)$o['branch_id']);
			foreach ($pick as [$l, $q]) {
				$k = (float)$l['weight'] > 0 ? (float)$l['weight'] * $q : (float)$q; // салмақты тауар: кг
				$p = stk::row("select is_set from product where id = ?", [(int)$l['product_id']]);
				$set = $p && (int)$p['is_set'] ? stk::all("select product_id, quantity from product_set_item where set_id = ? and product_id is not null", [(int)$l['product_id']]) : [];
				$parts = [];
				if ($set) foreach ($set as $s) $parts[(int)$s['product_id']] = $k * max(0, (float)$s['quantity']);
				else $parts[(int)$l['product_id']] = $k;
				foreach ($parts as $pid => $pq) {
					$b = stk::row("select cost from stock_balance where warehouse_id = ? and product_id = ?", [$wh, $pid]);
					stk::move($company, $wh, $pid, $pq, 'return', $b ? (float)$b['cost'] : 0, null, (int)$o['id'], $uid, $rid);
				}
			}
		}
	}
