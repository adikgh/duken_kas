<?
// Berik Duken: склад пен тауар қалдығы (2026-12-08). Бұл файл adm мен pos-тың config/ ішінде БІРДЕЙ.
// Қалдық = stock_move.qty қосындысы: әр өзгеріс жеке жол (түрі, құжаты не тапсырысы, кім, қашан).
// stock_balance — сол қосындының кэші, қозғалыспен бір транзакцияда жаңарады (stk::rebuild() журналдан қайта есептейді).
// Сатылым мен қайтару: stk::order_sync($oid) тапсырыстың қазіргі күйіне қарай айырмасын ғана жазады,
// сондықтан қайта шақыру қауіпсіз (өзгерту, қайтару, өшіру — бәрі дұрыс есептеледі).
// Кестелер: sql/duken/002_stock.sql. Кесте жоқ болса (Berik базасы) ештеңе істемейді.

if (!class_exists('stk', false)) {

class stk {
	// құжат түрлері => [kz, ru, белгі (+ кіріс, − шығыс, ± түгендеу, ⇄ ауыстыру)]
	const DOCS = [
		'receive' => ['Приемка', 'Приёмка', '+'],
		'transfer' => ['Ауыстыру', 'Перемещение', '⇄'],
		'writeoff' => ['Есептен шығару', 'Списание', '−'],
		'supplier_return' => ['Жеткізушіге қайтару', 'Возврат поставщику', '−'],
		'count' => ['Түгендеу', 'Ревизия', '±'],
		'oprih' => ['Оприходование', 'Оприходование', '+'],
	];
	// қозғалыс түрлері (журнал)
	const MOVES = [
		'sale' => 'Сатылым', 'return' => 'Сатылымнан қайтару', 'receive' => 'Приемка', 'transfer_out' => 'Ауыстыру (шықты)',
		'transfer_in' => 'Ауыстыру (кірді)', 'writeoff' => 'Есептен шығару', 'supplier_return' => 'Жеткізушіге қайтару',
		'count' => 'Түгендеу айырмасы', 'oprih' => 'Оприходование',
	];
	const OUT_STATUS = [5, 6, 10]; // қайтарылған / бас тартқан тапсырыс: тауар складқа қайтады

	private static $ok = null;

	// ---- база ----
	public static function ok() {
		if (self::$ok === null) {
			try { $q = mysqli_query(db::$connect, "SHOW TABLES LIKE 'stock_move'"); self::$ok = $q && mysqli_num_rows($q) > 0; }
			catch (Throwable $e) { self::$ok = false; }
		}
		return self::$ok;
	}
	// stock_move.ret_id бағаны бар ма (006_debt_return.sql): қайтару құжатының қозғалысы
	private static $ret = null;
	public static function ret_ok() {
		if (self::$ret === null) {
			try { $q = mysqli_query(db::$connect, "SHOW COLUMNS FROM `stock_move` LIKE 'ret_id'"); self::$ret = $q && mysqli_num_rows($q) > 0; }
			catch (Throwable $e) { self::$ret = false; }
		}
		return self::$ret;
	}
	// Дайындалған сұраныс: stk::q("... where id = ?", [5]) → mysqli_result | true
	public static function q($sql, array $p = []) {
		if (!$p) return mysqli_query(db::$connect, $sql);
		$st = mysqli_prepare(db::$connect, $sql);
		$types = '';
		foreach ($p as $v) $types .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's');
		mysqli_stmt_bind_param($st, $types, ...$p);
		mysqli_stmt_execute($st);
		$r = mysqli_stmt_get_result($st);
		return $r === false ? true : $r;
	}
	public static function row($sql, array $p = []) { $r = self::q($sql, $p); return $r instanceof mysqli_result ? mysqli_fetch_assoc($r) : null; }
	public static function all($sql, array $p = []) { $r = self::q($sql, $p); return $r instanceof mysqli_result ? mysqli_fetch_all($r, MYSQLI_ASSOC) : []; }
	public static function id() { return (int)mysqli_insert_id(db::$connect); }
	public static function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
	public static function num($v) { return (float)str_replace([' ', ','], ['', '.'], (string)$v); }
	// 12.500 → 12.5, 3.000 → 3
	public static function qty($v) { $v = round((float)$v, 3); return rtrim(rtrim(number_format($v, 3, '.', ' '), '0'), '.'); }
	public static function sum($v) { return number_format(round((float)$v), 0, '', ' ').' ₸'; }

	// ---- склад ----
	public static function warehouses($cid, $all = false) {
		return self::all("select * from stock_warehouse where company_id = ?".($all ? '' : ' and archive = 0')." order by archive, is_default desc, name", [(int)$cid]);
	}
	public static function warehouse($id, $cid) {
		return self::row("select * from stock_warehouse where id = ? and company_id = ?", [(int)$id, (int)$cid]);
	}
	// Точканың кассасы сататын склад; жоқ болса құрылады («Негізгі склад»)
	public static function wh_default($cid, $bid = 0) {
		$cid = (int)$cid; $bid = (int)$bid;
		if ($bid) {
			// точкаға таңдалған склад (037, company_branch.warehouse_id): бірнеше точка бір складтан сата алады
			static $bw = null;
			if ($bw === null) { try { $bw = (bool)self::row("SHOW COLUMNS FROM company_branch LIKE 'warehouse_id'"); } catch (Throwable $e) { $bw = false; } }
			if ($bw && ($w = self::row("select w.id from company_branch b join stock_warehouse w on w.id = b.warehouse_id and w.company_id = b.company_id and w.archive = 0 where b.id = ? and b.company_id = ?", [$bid, $cid]))) return (int)$w['id'];
			$w = self::row("select id from stock_warehouse where company_id = ? and branch_id = ? and archive = 0 order by is_default desc, id limit 1", [$cid, $bid]);
			if ($w) return (int)$w['id'];
		}
		$w = self::row("select id from stock_warehouse where company_id = ? and archive = 0 order by is_default desc, id limit 1", [$cid]);
		if ($w) return (int)$w['id'];
		$b = $bid ? self::row("select id from company_branch where id = ? and company_id = ?", [$bid, $cid]) : null;
		self::q("insert into stock_warehouse (company_id, branch_id, name, is_default) values (?, ?, ?, 1)", [$cid, $b ? $bid : null, 'Негізгі склад']);
		return self::id();
	}

	// ---- қозғалыс ----
	// Бір жол журналға + кэш. Кіріс (receive, oprih) орташа сатып алу бағасын жаңартады.
	public static function move($cid, $wh, $pid, $qty, $type, $price = 0, $doc = null, $order = null, $uid = null, $ret = null) {
		$qty = round((float)$qty, 3);
		if (abs($qty) < 0.0005) return;
		$cid = (int)$cid; $wh = (int)$wh; $pid = (int)$pid; $price = round((float)$price, 2);
		if ($ret && self::ret_ok())
			self::q("insert into stock_move (company_id, warehouse_id, product_id, qty, price, type, doc_id, order_id, user_id, ret_id) values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
				[$cid, $wh, $pid, $qty, $price, (string)$type, $doc ? (int)$doc : null, $order ? (int)$order : null, $uid ? (int)$uid : null, (int)$ret]);
		else
			self::q("insert into stock_move (company_id, warehouse_id, product_id, qty, price, type, doc_id, order_id, user_id) values (?, ?, ?, ?, ?, ?, ?, ?, ?)",
				[$cid, $wh, $pid, $qty, $price, (string)$type, $doc ? (int)$doc : null, $order ? (int)$order : null, $uid ? (int)$uid : null]);
		$b = self::row("select qty, cost from stock_balance where warehouse_id = ? and product_id = ?", [$wh, $pid]);
		$cost = $b ? (float)$b['cost'] : 0;
		if (in_array($type, ['receive', 'oprih', 'transfer_in'], true) && $qty > 0 && $price > 0) {
			$old = max(0, $b ? (float)$b['qty'] : 0);
			$cost = $old + $qty > 0 ? round(($old * $cost + $qty * $price) / ($old + $qty), 2) : $price;
		}
		self::q("insert into stock_balance (warehouse_id, product_id, company_id, qty, cost, upd_dt) values (?, ?, ?, ?, ?, now())
			on duplicate key update qty = qty + values(qty), cost = values(cost), upd_dt = now()", [$wh, $pid, $cid, $qty, $cost]);
	}
	// Кэшті журналдан қайта есептеу (тексеру не түзету үшін)
	public static function rebuild($cid) {
		$cid = (int)$cid;
		self::q("update stock_balance b left join (select warehouse_id, product_id, sum(qty) s from stock_move where company_id = ? group by warehouse_id, product_id) m
			on m.warehouse_id = b.warehouse_id and m.product_id = b.product_id set b.qty = ifnull(m.s, 0) where b.company_id = ?", [$cid, $cid]);
	}
	// Складтағы қалдық (бір тауар)
	public static function balance($wh, $pid) {
		$r = self::row("select qty from stock_balance where warehouse_id = ? and product_id = ?", [(int)$wh, (int)$pid]);
		return $r ? (float)$r['qty'] : 0.0;
	}

	// ---- сатылым ----
	// Әмбебап тауар (product.arh = 2, кассада қолмен жазылған) складта есепке алынбайды.
	// Тапсырыс складтан не алу керек: салмақты тауар — кг (weight × саны), жиынтық (is_set) — құрамындағы тауарлар
	public static function order_lines($oid) {
		$r = [];
		foreach (self::all("select op.product_id, op.quantity, ifnull(op.weight, 0) weight, ifnull(p.is_set, 0) is_set
			from retail_orders_products op left join product p on p.id = op.product_id where op.order_id = ? and ifnull(p.arh, 0) <> 2", [(int)$oid]) as $x) {
			$q = (float)$x['weight'] > 0 ? (float)$x['weight'] * max(1, (float)$x['quantity']) : (float)$x['quantity'];
			if ($q <= 0) continue;
			$set = (int)$x['is_set'] ? self::all("select product_id, quantity from product_set_item where set_id = ? and product_id is not null", [(int)$x['product_id']]) : [];
			if ($set) foreach ($set as $s) $r[(int)$s['product_id']] = ($r[(int)$s['product_id']] ?? 0) + $q * max(0, (float)$s['quantity']);
			else $r[(int)$x['product_id']] = ($r[(int)$x['product_id']] ?? 0) + $q;
		}
		return $r;
	}
	// Тапсырыстың қазіргі күйіне сай складты түзейді (тек айырмасы жазылады).
	// Тауар шықты деп саналады: төленген (paid = 1) не аяқталған (4, қарызға), бірақ қайтарылмаған (5, 6, 10).
	public static function order_sync($oid, $uid = null) {
		$oid = (int)$oid;
		if (!$oid || !self::ok()) return;
		$o = self::row("select id, company_id, branch_id, paid, order_status from retail_orders where id = ?", [$oid]);
		$have = []; $wh = 0; $cid = $o ? (int)$o['company_id'] : 0;
		foreach (self::all("select warehouse_id, company_id, product_id, -sum(qty) q from stock_move where order_id = ? group by warehouse_id, company_id, product_id", [$oid]) as $m) {
			$have[(int)$m['product_id']] = ($have[(int)$m['product_id']] ?? 0) + (float)$m['q'];
			$wh = $wh ?: (int)$m['warehouse_id']; $cid = $cid ?: (int)$m['company_id'];
		}
		if (!$cid) return;
		$out = $o && ((int)$o['paid'] == 1 || (int)$o['order_status'] == 4) && !in_array((int)$o['order_status'], self::OUT_STATUS, true);
		$want = $out ? self::order_lines($oid) : [];
		// Қайтару құжаттары (retail_return) қоймаға өздері қайтарған: олар тапсырыс күйінен бөлек, сондықтан қайта қайтарылмайды
		// (have — барлық қозғалыстың таза шығысы, want — тапсырыс жолдары минус құжатпен қайтарылғаны)
		if ($want && self::ret_ok())
			foreach (self::all("select product_id, sum(qty) q from stock_move where order_id = ? and ret_id is not null group by product_id", [$oid]) as $m)
				if (isset($want[(int)$m['product_id']])) $want[(int)$m['product_id']] = max(0, $want[(int)$m['product_id']] - (float)$m['q']);
		if (!$want && !$have) return;
		$wh = $wh ?: self::wh_default($cid, $o ? (int)$o['branch_id'] : 0);
		mysqli_begin_transaction(db::$connect);
		try {
			foreach (array_unique(array_merge(array_keys($want), array_keys($have))) as $pid) {
				$d = round(($want[$pid] ?? 0) - ($have[$pid] ?? 0), 3);
				if (abs($d) >= 0.0005) self::move($cid, $wh, $pid, -$d, $d > 0 ? 'sale' : 'return', 0, null, $oid, $uid);
			}
			mysqli_commit(db::$connect);
		} catch (Throwable $e) { mysqli_rollback(db::$connect); error_log('stk::order_sync '.$oid.': '.$e->getMessage()); }
	}
	// Қауіпсіздік торы: соңғы N күннің тапсырыстарын тексереді (офлайн касса синхроны, ескі беттер т.б.)
	public static function reconcile($cid, $days = 2) {
		if (!self::ok()) return;
		$ids = self::all("select id from retail_orders where company_id = ? and ins_dt >= now() - interval ? day order by id limit 3000", [(int)$cid, (int)$days]);
		foreach ($ids as $x) self::order_sync((int)$x['id']);
	}
	// get.php сұранысынан кейін тапсырысты түзеу (core.php тіркейді): тапсырыс өзгеретін әрекеттер
	public static function hook($get, $post) {
		if (!self::ok()) return;
		$acts = ['cashbox_pay', 'change_status', 'to_debt', 'mark_paid', 'delete', 'return_sn', 'accept_order', 'cart_close', 'kaspi'];
		if (!array_intersect($acts, array_keys((array)$get))) return;
		if (!preg_match('~/(orders|cashbox|kassa)/get\.php$~', str_replace('\\', '/', (string)@$_SERVER['SCRIPT_NAME']))) return;
		$oid = (int)($post['order_id'] ?? $post['id'] ?? 0);
		if ($oid) register_shutdown_function(function () use ($oid) { stk::order_sync($oid, $GLOBALS['user_id'] ?? null); });
	}

	// ---- құжаттар ----
	public static function doc($id, $cid) {
		return self::row("select * from stock_doc where id = ? and company_id = ?", [(int)$id, (int)$cid]);
	}
	public static function doc_items($id) {
		return self::all("select i.*, p.name_kz, p.name_ru, p.unit, p.price sell_price from stock_doc_item i left join product p on p.id = i.product_id where i.doc_id = ? order by i.id", [(int)$id]);
	}
	public static function pname($r) { return trim((string)(@$r['name_kz'] ?: @$r['name_ru'])) ?: '#'.(int)@$r['product_id']; }

	// Өткізу: жолдарды складқа жазады. Түгендеуде айырмасы (санағаны − есептік) жазылады.
	public static function post($id, $cid, $uid) {
		$d = self::doc($id, $cid);
		if (!$d) return 'Құжат табылмады';
		if ((int)$d['status'] === 1) return 'Құжат бұрын өткізілген';
		$items = self::doc_items($id);
		if (!$items) return 'Құжатта тауар жоқ';
		$wh = (int)$d['warehouse_id']; $to = (int)$d['warehouse_to_id']; $t = $d['type'];
		if (!self::warehouse($wh, $cid)) return 'Склад табылмады';
		if ($t == 'transfer' && (!$to || $to == $wh || !self::warehouse($to, $cid))) return 'Қай складқа ауыстыратынын таңдаңыз';
		mysqli_begin_transaction(db::$connect);
		try {
			foreach ($items as $i) {
				$pid = (int)$i['product_id']; $q = (float)$i['qty']; $pr = (float)$i['price'];
				if ($t == 'receive' || $t == 'oprih') {
					self::move($cid, $wh, $pid, $q, $t, $pr, $id, null, $uid);
					if ($t == 'receive' && $pr > 0) self::q("update product set cost_price = ? where id = ? and company_id = ?", [$pr, $pid, (int)$cid]);
				} elseif ($t == 'writeoff' || $t == 'supplier_return') {
					self::move($cid, $wh, $pid, -$q, $t, $pr, $id, null, $uid);
				} elseif ($t == 'transfer') {
					$cost = self::row("select cost from stock_balance where warehouse_id = ? and product_id = ?", [$wh, $pid]);
					$c = $cost ? (float)$cost['cost'] : 0;
					self::move($cid, $wh, $pid, -$q, 'transfer_out', $c, $id, null, $uid);
					self::move($cid, $to, $pid, $q, 'transfer_in', $c, $id, null, $uid);
				} elseif ($t == 'count') {
					$exp = self::balance($wh, $pid); $diff = round($q - $exp, 3);
					self::q("update stock_doc_item set expected = ?, diff = ? where id = ?", [$exp, $diff, (int)$i['id']]);
					self::move($cid, $wh, $pid, $diff, 'count', $pr, $id, null, $uid);
				}
			}
			self::q("update stock_doc set status = 1, posted_dt = now(), upd_dt = now() where id = ?", [(int)$id]);
			mysqli_commit(db::$connect);
		} catch (Throwable $e) { mysqli_rollback(db::$connect); error_log('stk::post '.$id.': '.$e->getMessage()); return 'Қате: құжат өткізілмеді'; }
		return '';
	}
	// Өткізуді болдырмау: құжаттың барлық қозғалысын кері жазады (журналда екеуі де қалады), құжат жобаға қайтады
	public static function unpost($id, $cid, $uid) {
		$d = self::doc($id, $cid);
		if (!$d || (int)$d['status'] !== 1) return 'Құжат өткізілмеген';
		mysqli_begin_transaction(db::$connect);
		try {
			foreach (self::all("select warehouse_id, product_id, type, price, sum(qty) q from stock_move where doc_id = ? and company_id = ? group by warehouse_id, product_id, type, price", [(int)$id, (int)$cid]) as $m)
				self::move($cid, (int)$m['warehouse_id'], (int)$m['product_id'], -(float)$m['q'], $m['type'], 0, $id, null, $uid);
			self::q("update stock_doc set status = 0, posted_dt = null, upd_dt = now() where id = ?", [(int)$id]);
			mysqli_commit(db::$connect);
		} catch (Throwable $e) { mysqli_rollback(db::$connect); error_log('stk::unpost '.$id.': '.$e->getMessage()); return 'Қате'; }
		return '';
	}
}

}
