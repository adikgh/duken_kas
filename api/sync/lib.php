<?php
	// Офлайн касса (Windows программасы) үшін синхрон API: ортақ функциялар.
	// Сессия/cookie қолданылмайды, кіру тек құрылғы токенімен (company_device.token).

	require __DIR__.'/../../config/db.php';
	require_once __DIR__.'/../../config/paytypes.php'; // төлем түрлері, company.debt (036)
	new db;
	mysqli_set_charset(db::$connect, 'utf8mb4');
	date_default_timezone_set('Asia/Aqtau');
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');

	const SYNC_API_VER = 3; // 2: state.php (соңғы заказдар мен сменалар), клиенттер тартылмайды
	// 3 (2026-12-09, kassa-win): catalog.php, staff.php, stock.php, push.php-те shift_cash/returns/debt_pays, жол uuid-і

	function out($data, $code = 200) {
		http_response_code($code);
		echo json_encode($data, JSON_UNESCAPED_UNICODE);
		exit();
	}
	function fail($msg, $code = 400) { out(['ok' => false, 'error' => $msg], $code); }

	function esc($v) { return mysqli_real_escape_string(db::$connect, (string)$v); }
	function sqlv($v) { return $v === null ? 'NULL' : "'".esc($v)."'"; }

	function rows($sql) {
		$q = db::query($sql); $r = [];
		if ($q) while ($a = mysqli_fetch_assoc($q)) $r[] = $a;
		return $r;
	}
	function row($sql) { $q = db::query($sql); return $q ? mysqli_fetch_assoc($q) : null; }

	// Кестенің бағандары (кэшпен)
	function cols($table) {
		static $c = [];
		if (!isset($c[$table])) {
			$c[$table] = [];
			foreach (rows("SHOW COLUMNS FROM `".esc($table)."`") as $r) $c[$table][$r['Field']] = $r;
		}
		return $c[$table];
	}
	function has_col($table, $col) { return isset(cols($table)[$col]); }
	function table_exists($table) { return (bool)row("SHOW TABLES LIKE '".esc($table)."'"); }

	// Оптом / Розница (035): компанияның точкалары баға түрімен [{id, name, price_type}] (0 бөлшек, 1 көтерме = product.opt_price).
	// 035 жоқ, точка біреу не бөлек мәзір (branch_menu) қосулы болса — бос тізім: касса бұрынғыдай құрылғының точкасында.
	function points($company) {
		static $c = [];
		$company = (int)$company;
		if (isset($c[$company])) return $c[$company];
		$r = [];
		// 037: «әр точкаға бөлек баға» режимінде price_type еленбейді (0), баға — catalog.php branch_prices
		$pm = has_col('company', 'price_mode') && (int)@row("SELECT price_mode FROM company WHERE id = '$company'")['price_mode'] == 1;
		if (has_col('company_branch', 'price_type') && table_exists('company_staff_branch')
			&& !(has_col('company', 'branch_menu') && (int)@row("SELECT branch_menu FROM company WHERE id = '$company'")['branch_menu']))
			foreach (rows("SELECT id, name, price_type FROM company_branch WHERE company_id = '$company' ORDER BY number, id") as $b)
				$r[] = ['id' => (int)$b['id'], 'name' => (string)$b['name'], 'price_type' => !$pm && (int)$b['price_type'] == 1 ? 1 : 0];
		return $c[$company] = count($r) > 1 ? $r : [];
	}
	// Кассаның жіберген точкасы компанияныкі болса — сол, болмаса құрылғының точкасы
	function point_ok($company, $v, $def) {
		$v = (int)$v;
		foreach (points($company) as $p) if ($p['id'] === $v) return $v;
		return (int)$def;
	}
	// Кассирдің точкалары (id тізімі): company_staff_branch, жоқ болса company_staff.branch_id, ол да жоқ болса — барлық точка
	function staff_points($company, $sid, $sbranch) {
		$all = array_column(points($company), 'id');
		if (!$all) return [];
		$ids = [];
		foreach (rows("SELECT branch_id FROM company_staff_branch WHERE staff_id = '".(int)$sid."'") as $r) if (in_array((int)$r['branch_id'], $all, true)) $ids[] = (int)$r['branch_id'];
		if (!$ids && $sbranch !== null && in_array((int)$sbranch, $all, true)) $ids = [(int)$sbranch];
		return $ids ?: $all;
	}

	// JSON денесін оқу
	function body() {
		$raw = file_get_contents('php://input');
		$d = json_decode($raw, true);
		return is_array($d) ? $d : [];
	}

	function uuid_ok($u) { return is_string($u) && preg_match('/^[a-f0-9-]{36}$/', $u); }
	// Уақыт 'Y-m-d H:i:s' болмаса — null
	function dt_ok($v) { return is_string($v) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $v) && strtotime($v) ? $v : null; }

	// Жиілік шегі: $key бойынша $sec секундта $max сұрау, асса 429 too_many (файл temp-те, login.php-дегідей)
	function rate_limit($key, $max, $sec) {
		$f = sys_get_temp_dir().'/berik_rl_'.md5($key);
		$h = @fopen($f, 'c+');
		if (!$h) return;
		flock($h, LOCK_EX);
		$d = json_decode((string)stream_get_contents($h), true);
		$t = time();
		if (!is_array($d) || $t - (int)@$d['t'] >= $sec) $d = ['t' => $t, 'n' => 0];
		$d['n']++;
		ftruncate($h, 0); rewind($h); fwrite($h, json_encode($d));
		flock($h, LOCK_UN); fclose($h);
		if ($d['n'] > $max) out(['ok' => false, 'error' => 'too_many', 'retry_after' => $sec - ($t - $d['t'])], 429);
	}

	// Құрылғы тұзы (PIN хэші үшін): жоқ болса жасалады (007-ге дейін тіркелген құрылғылар)
	function device_salt($d) {
		if (!array_key_exists('salt', $d)) return null;
		if (!empty($d['salt'])) return $d['salt'];
		$s = bin2hex(random_bytes(16));
		db::query("UPDATE company_device SET salt = '$s' WHERE id = '".(int)$d['id']."' AND salt IS NULL");
		return (string)row("SELECT salt FROM company_device WHERE id = '".(int)$d['id']."'")['salt'];
	}

	// Құрылғы токенін тексеру. Қайтарады: company_device жолы
	function device() {
		$tok = '';
		if (!empty($_SERVER['HTTP_X_DEVICE_TOKEN'])) $tok = $_SERVER['HTTP_X_DEVICE_TOKEN'];
		elseif (!empty($_SERVER['HTTP_AUTHORIZATION']) && stripos($_SERVER['HTTP_AUTHORIZATION'], 'Bearer ') === 0) $tok = substr($_SERVER['HTTP_AUTHORIZATION'], 7);
		$tok = preg_replace('/[^a-f0-9]/', '', strtolower($tok));
		if (strlen($tok) != 64) fail('no_token', 401);
		$d = row("SELECT * FROM company_device WHERE token = '$tok' AND arh = 0 LIMIT 1");
		if (!$d) fail('bad_token', 401);
		$b = row("SELECT id FROM company_branch WHERE id = '".(int)$d['branch_id']."' AND company_id = '".(int)$d['company_id']."'");
		if (!$b) fail('branch_not_found', 403);
		$ver = substr(preg_replace('/[^0-9.]/', '', (string)@$_SERVER['HTTP_X_APP_VER']), 0, 20);
		db::query("UPDATE company_device SET last_dt = '".date('Y-m-d H:i:s')."', last_ip = ".sqlv(substr((string)@$_SERVER['REMOTE_ADDR'], 0, 45)).($ver ? ", ver = '$ver'" : '')." WHERE id = '".(int)$d['id']."'");
		return $d;
	}

	// Жолды кестеге қосу/жаңарту: тек серверде бар бағандар алынады, id алынбайды
	function save_row($table, $data, $where_id = null) {
		$c = cols($table); $set = [];
		foreach ($data as $k => $v) {
			if ($k == 'id' || !isset($c[$k])) continue;
			$set[] = "`$k` = ".sqlv($v);
		}
		if (!$set) return $where_id;
		if ($where_id) {
			db::query("UPDATE `$table` SET ".implode(', ', $set)." WHERE id = '".(int)$where_id."'");
			return (int)$where_id;
		}
		// id AUTO_INCREMENT болмаса, max+1 береміз
		if (stripos((string)@$c['id']['Extra'], 'auto_increment') === false) {
			$nid = (int)@row("SELECT max(id) m FROM `$table`")['m'] + 1;
			$set[] = "`id` = '$nid'";
			db::query("INSERT INTO `$table` SET ".implode(', ', $set));
			return $nid;
		}
		db::query("INSERT INTO `$table` SET ".implode(', ', $set));
		return (int)mysqli_insert_id(db::$connect);
	}
