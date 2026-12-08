<? include "../config/core.php";

	// Зал схемасы (hall/index.php) үшін: үстелдер мен ашық тапсырыстар (JSON), пречек белгісі, үстел ауыстыру.
	// Төлеу мен жабу — бұрынғы orders/get.php (mark_paid, change_status = 4).
	header('Content-Type: application/json; charset=utf-8');
	if (!$user_id) { echo json_encode(['ok' => 0, 'e' => 'auth']); exit(); }
	require_once "../config/tables.php";
	require_once "../orders/log.php";
	mysqli_report(MYSQLI_REPORT_OFF);
	$cmp = (int)$company;
	$own_br = (int)@$user_right['branch_id']; // точкаға бекітілген оператор тек өз точкасын көреді
	$out = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); };
	// Тапсырыс осы компанияныкі, Залда, үстелде, ашық
	$open_order = function ($oid) use ($cmp, $own_br) {
		$o = order_row($oid);
		if (!$o || (int)$o['company_id'] != $cmp || (int)$o['order_type'] != 4 || in_array((int)$o['order_status'], [4, 5, 6, 10])) return null;
		if ($own_br && (int)$o['branch_id'] && (int)$o['branch_id'] != $own_br) return null;
		return $o;
	};

	// Үстелдер мен олардағы ашық тапсырыстар
	if (isset($_GET['list'])) {
		$tables = [];
		foreach (tbl::all($cmp, $own_br) as $t) $tables[] = ['id' => (int)$t['id'], 'name' => (string)$t['name'], 'zone' => trim((string)$t['zone']), 'seats' => (int)$t['seats'], 'branch' => (int)$t['branch_id']];
		$orders = [];
		$svc = mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'pay_service'")) ? 'pay_service' : '0'; // ресторан сервис %
		$q = db::query("select $svc svc, id, number, branch_id, total, table_id, order_status, payment_method, ins_dt, upd_dt, user_id from retail_orders
			where company_id = '$cmp' and table_id is not null and order_type = 4 and paid = 1 and (order_status is null or order_status not in (4, 5, 6, 10))
			and ins_dt >= now() - interval 18 hour".($own_br ? " and (branch_id is null or branch_id = '$own_br')" : '')." order by id");
		$ids = [];
		while ($q && $o = mysqli_fetch_assoc($q)) {
			$id = (int)$o['id']; $ids[] = $id;
			$orders[$id] = ['id' => $id, 'table' => (int)$o['table_id'], 'num' => fun::onum($o), 'total' => (int)$o['total'], 'st' => (int)$o['order_status'],
				'unpaid' => $o['payment_method'] == 'unpaid' ? 1 : 0, 'min' => 0, 'bill' => 0, 'items' => [], 'waiter' => '', 'svc' => (int)$o['svc']];
			if ((int)$o['user_id'] && ($u = fun::user($o['user_id']))) $orders[$id]['waiter'] = trim((string)@$u['name']);
		}
		if ($ids) {
			$in = implode(',', $ids);
			// Үстелде қанша отыр: бірінші тағам қосылған уақыттан (ins_dt — бос касса ашылған уақыт, ертерек болуы мүмкін)
			$tq = db::query("select order_id, min(ins_dt) t from retail_orders_products where order_id in ($in) group by order_id");
			while ($tq && $t = mysqli_fetch_assoc($tq)) $orders[(int)$t['order_id']]['min'] = max(0, (int)floor((time() - strtotime($t['t'])) / 60));
			if (order_log_on()) { $lq = db::query("select distinct order_id from retail_orders_log where field = 'precheck' and order_id in ($in)"); while ($lq && $l = mysqli_fetch_row($lq)) $orders[(int)$l[0]]['bill'] = 1; }
			$pq = db::query("select p.order_id, p.quantity, p.price, coalesce(nullif(pr.name_".($lang == 'ru' ? 'ru' : 'kz').", ''), pr.name_ru) name
				from retail_orders_products p left join product pr on pr.id = p.product_id where p.order_id in ($in) order by p.id");
			while ($pq && $p = mysqli_fetch_assoc($pq)) $orders[(int)$p['order_id']]['items'][] = [trim(html_entity_decode(strip_tags((string)$p['name']))), (int)$p['quantity'], (int)$p['price']];
		}
		$out(['ok' => 1, 'tables' => $tables, 'orders' => array_values($orders), 'red' => (int)@fun::company($cmp)['red']]);
	}

	// Пречек басылды: үстел «Есеп берілді» (қызыл) болып белгіленеді
	if (isset($_GET['bill'])) {
		$o = $open_order((int)@$_POST['id']);
		if (!$o) $out(['ok' => 0]);
		order_log($o['id'], 'precheck', '', date('H:i'));
		$out(['ok' => 1]);
	}

	// Үстелді ауыстыру: бос үстелге ғана
	if (isset($_GET['move'])) {
		$o = $open_order((int)@$_POST['id']);
		$t = tbl::get($cmp, (int)@$_POST['table']);
		if (!$o || !$t || (int)$t['arh']) $out(['ok' => 0]);
		$busy = tbl::busy($cmp, (int)$o['id']);
		if (isset($busy[(int)$t['id']])) $out(['ok' => 0, 'e' => 'busy']);
		$st = mysqli_prepare(db::$connect, "update retail_orders set table_id = ?, table_name = ?, upd_dt = ? where id = ?");
		$tid = (int)$t['id']; $tn = (string)$t['name']; $oid = (int)$o['id'];
		mysqli_stmt_bind_param($st, 'issi', $tid, $tn, $datetime, $oid);
		if (!mysqli_stmt_execute($st)) $out(['ok' => 0]);
		order_log($oid, 'table', (string)$o['table_name'], $tn);
		$out(['ok' => 1]);
	}

	$out(['ok' => 0]);
