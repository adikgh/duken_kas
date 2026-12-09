<?
	// Қарызға сату және қарыз өтеу (006_debt_return.sql). Қарыз = retail_orders.debt_sum − client_debt_pay − қайтару құжатымен жабылған (retail_return.debt_off).
	// Сатылым төленген (paid = 1) болып, қоймадан шығады; төленген бөлігі pay_cash/pay_qr/pay_transfer-де.
	// Ескі «Қарызға» (to_debt: төленбеген, status 4) бөлек қалады: /debts/ екеуін бірге көрсетеді.
	class dbt {
		const METHODS = ['bank', 'qr', 'transfer', 'cash']; // bank = Перевод (036), transfer = Карта
		private static $ok = null;

		public static function ok() {
			if (self::$ok === null) {
				try {
					self::$ok = mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'debt_sum'")) > 0
						&& mysqli_num_rows(db::query("SHOW TABLES LIKE 'client_debt_pay'")) > 0
						&& mysqli_num_rows(db::query("SHOW TABLES LIKE 'retail_return'")) > 0;
				} catch (Throwable $e) { self::$ok = false; }
			}
			return self::$ok;
		}

		// Қарызы бар тапсырыстар (қалдығы > 0), ескіден жаңаға. $client = 0 → барлық клиент
		public static function rows($company, $client = 0, $branch = 0, $oid = 0) {
			if (!self::ok()) return [];
			$off = "ifnull((select sum(r.debt_off) from retail_return r where r.order_id = o.id), 0)";
			$sql = "select * from (select o.id, o.number, o.branch_id, o.client_id, o.total, o.debt_sum, o.ins_dt, o.phone,
				o.debt_sum - ifnull((select sum(p.amount) from client_debt_pay p where p.order_id = o.id), 0) - $off rest
				from retail_orders o where o.company_id = ? and o.debt_sum > 0 and o.paid = 1 and (o.order_status is null or o.order_status not in (5, 6, 10))";
			$p = [(int)$company];
			if ($client) { $sql .= " and o.client_id = ?"; $p[] = (int)$client; }
			if ($oid) { $sql .= " and o.id = ?"; $p[] = (int)$oid; }
			if ($branch) { $sql .= " and (o.branch_id is null or o.branch_id = ?)"; $p[] = (int)$branch; }
			return stk::all($sql." ) t where rest > 0 order by ins_dt, id", $p);
		}
		public static function order_rest($oid) {
			if (!self::ok()) return 0;
			$r = stk::row("select o.debt_sum, o.company_id from retail_orders o where o.id = ?", [(int)$oid]);
			if (!$r || !(int)$r['debt_sum']) return 0;
			$x = self::rows((int)$r['company_id'], 0, 0, (int)$oid);
			return $x ? (int)$x[0]['rest'] : 0;
		}
		public static function client_rest($company, $client) {
			$n = 0; foreach (self::rows($company, $client) as $x) $n += (int)$x['rest']; return $n;
		}
		// Клиент қарызы: [client_id => қалдық] (adm/кабинет үшін)
		public static function by_client($company) {
			$r = [];
			foreach (self::rows($company) as $x) $r[(int)$x['client_id']] = ($r[(int)$x['client_id']] ?? 0) + (int)$x['rest'];
			return $r;
		}
		public static function history($company, $client, $limit = 30) {
			if (!self::ok()) return [];
			return stk::all("select p.*, o.number onum from client_debt_pay p left join retail_orders o on o.id = p.order_id where p.company_id = ? and p.client_id = ? order by p.id desc limit ".(int)$limit, [(int)$company, (int)$client]);
		}

		// Қарызды өтеу: сома ескі тапсырыстардан бастап бөлінеді (әр тапсырысқа бір жол). '' = сәтті, әйтпесе қате коды
		// $ext (офлайн касса, api/sync/push.php): ['uuid', 'device_id', 'order_id' => тек осы тапсырыстың қарызы]. uuid бірінші жолға жазылады,
		// бұрын жазылған болса ештеңе қосылмай '' қайтады (қайта жіберу қауіпсіз)
		public static function repay($company, $branch, $uid, $shift, $client, $amount, $method, $dt, array $ext = []) {
			$amount = (int)$amount;
			$uu = isset($ext['uuid']) && preg_match('/^[a-f0-9-]{36}$/', (string)$ext['uuid']) ? (string)$ext['uuid'] : null;
			if (!self::ok() || $amount <= 0 || !in_array($method, self::METHODS, true)) return 'amount';
			$lk = "debt_repay_{$company}_{$client}"; stk::q("select get_lock(?, 5)", [$lk]);
			try {
				if ($uu && stk::row("select id from client_debt_pay where offline_uuid = ?", [$uu])) return '';
				$rows = self::rows($company, $client, 0, (int)@$ext['order_id']);
				$sum = 0; foreach ($rows as $x) $sum += (int)$x['rest'];
				if ($amount > $sum) return 'over';
				mysqli_begin_transaction(db::$connect);
				$left = $amount;
				foreach ($rows as $x) {
					if ($left <= 0) break;
					$a = min($left, (int)$x['rest']); $left -= $a;
					stk::q("insert into client_debt_pay (company_id, branch_id, client_id, order_id, amount, method, user_id, shift_id, ins_dt) values (?, ?, ?, ?, ?, ?, ?, ?, ?)",
						[(int)$company, (int)$branch, (int)$client, (int)$x['id'], $a, $method, $uid ? (int)$uid : null, $shift ? (int)$shift : null, $dt]);
					if ($uu) { stk::q("update client_debt_pay set offline_uuid = ?, device_id = ? where id = ?", [$uu, isset($ext['device_id']) ? (int)$ext['device_id'] : null, stk::id()]); $uu = null; }
				}
				mysqli_commit(db::$connect);
				return '';
			} catch (Throwable $e) { mysqli_rollback(db::$connect); error_log('dbt::repay: '.$e->getMessage()); return 'error'; }
			finally { stk::q("select release_lock(?)", [$lk]); }
		}
	}
