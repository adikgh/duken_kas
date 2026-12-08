<?
// Бизнес түрі шаблондары (2026-12-05). Бұл файл adm, dev, pos, dlv сайттарының config/ ішінде БІРДЕЙ.
// bt::types()  — 11 түр (id өзгермейді). bt::preset($id) — баптау мәндері. bt::feats($id) — сайттардағы мүмкіндіктер.
// bt::load($cid) — company.biz_type оқиды. bt_has('tables') — мүмкіндік қосулы ма. biz_type NULL болса — бәрі қосулы (бұрынғыдай).
// bt::diff($cid, $id) — не өзгереді (ескі → жаңа). bt::apply($cid, $id) — тек баптау бағандары (базада бар болса).
// Кэшбэк, сыйлық, тариф, граммовка — тек кеңес, apply оларды қоспайды. Өнім, тапсырыс, қызметкер, клиент деректеріне тимейді. Сөздер site_word-қа 5 тілде өзі жазылады (bt::VER).

if (!class_exists('bt', false)) {

class bt {
	const VER = 'bt:_v10'; // v10 (2026-12-08): 12 Дүкен
	public static $cid = 0;
	public static $bid = 0;      // 2026-12-07: точка (company_branch.id), белгілі болса — сол точканың түрі
	public static $type = null;
	public static $types = [];   // точка белгісіз болса: компания мен барлық точкалардың түрлері (has() — кез келгенінде бар болса true)
	private static $seeded = false;
	private static $cols = [];

	// [id => [key, emoji, тариф, граммовка]]
	public static function types() {
		return [
			1 => ['sushi', '🍣', 'Pro', 'std'],
			2 => ['cafe', '☕', 'Start', 'eco'],
			3 => ['restaurant', '🍽️', 'Max', 'prem'],
			4 => ['lavash', '🌯', 'Start', 'eco'],
			5 => ['burger', '🍔', 'Start', 'eco'],
			6 => ['pizza', '🍕', 'Pro', 'std'],
			7 => ['express', '🍦', 'Start', 'eco'],
			8 => ['foodcourt', '🛎️', 'Start', 'eco'],
			9 => ['pastry', '🎂', 'Start', 'eco'],
			10 => ['catering', '🥂', 'Pro', 'eco'],
			11 => ['wholesale', '📦', 'Pro', 'eco'],
			12 => ['shop', '🛒', 'Pro', 'eco'], // Berik Duken: бөлшек дүкен
		];
	}

	// Сайттардағы мүмкіндіктер. Тізімде жоқ мүмкіндік — қосулы.
	public static function feats($id) {
		$all = ['delivery', 'pickup', 'tables', 'kitchen', 'dist', 'qr', 'qr_order', 'order_number_call', 'preorder_date', 'guests', 'weight_kg', 'debt', 'prepay', 'multi_cart',
			'recipes', 'stop_list', 'menu_ai', 'rnp']; // 2026-12-08: техкарта/шикізат, стоп-лист, AI мәзір импорты, РНП — тек Дүкенде өшік
		$on = [
			1 => ['delivery', 'pickup', 'kitchen', 'dist', 'qr', 'qr_order', 'prepay'],
			2 => ['delivery', 'pickup', 'tables', 'kitchen', 'qr', 'qr_order', 'multi_cart'],
			3 => ['delivery', 'pickup', 'tables', 'kitchen', 'qr', 'multi_cart'],
			4 => ['delivery', 'pickup', 'kitchen', 'dist', 'qr', 'qr_order', 'multi_cart'],
			5 => ['delivery', 'pickup', 'tables', 'kitchen', 'dist', 'qr', 'qr_order', 'multi_cart'],
			6 => ['delivery', 'pickup', 'tables', 'kitchen', 'dist', 'qr', 'qr_order', 'multi_cart'],
			7 => ['pickup', 'qr', 'qr_order'],
			8 => ['pickup', 'kitchen', 'qr', 'qr_order', 'order_number_call'],
			9 => ['delivery', 'pickup', 'kitchen', 'dist', 'qr', 'qr_order', 'preorder_date', 'prepay'],
			10 => ['delivery', 'pickup', 'tables', 'kitchen', 'dist', 'qr', 'preorder_date', 'guests', 'prepay'],
			11 => ['delivery', 'pickup', 'dist', 'weight_kg', 'debt'],
			12 => ['pickup', 'weight_kg', 'debt', 'multi_cart'],
		];
		$rest = ['recipes', 'stop_list', 'menu_ai', 'rnp']; // 1..11 түрлерде бұрынғыдай қосулы
		if ($id != 12 && isset($on[$id])) $on[$id] = array_merge($on[$id], $rest);
		$r = array_fill_keys($all, false);
		foreach (isset($on[$id]) ? $on[$id] : $all as $f) $r[$f] = true;
		return $r;
	}

	// Баптау мәндері: type_def (1 Жеткізу, 2 Өзімен, 4 Залда), чек ені, касса қатарлары, кэшбэк, QR
	public static function preset($id) {
		$f = self::feats($id);
		$p = [
			'type_def' => [1 => 1, 2 => 4, 3 => 4, 4 => 2, 5 => 2, 6 => 1, 7 => 2, 8 => 2, 9 => 2, 10 => 1, 11 => 1, 12 => 2][$id],
			'width' => [1 => 80, 2 => 58, 3 => 80, 4 => 58, 5 => 58, 6 => 80, 7 => 58, 8 => 58, 9 => 58, 10 => 80, 11 => 80, 12 => 80][$id],
			'multi_cart_max' => [2 => 3, 3 => 10, 4 => 2, 5 => 2, 6 => 2, 12 => 5][$id] ?? 0,
			'cashback' => in_array($id, [1, 3, 5, 6, 9]), // кеңес қана: apply кэшбэкті қоспайды
			'gift' => [2 => 10, 6 => 5, 7 => 6][$id] ?? 0, // кеңес қана: сыйлық тағамын адам өзі таңдайды
			'big_number' => $f['order_number_call'] ? 1 : 0,
			'table_mode' => in_array($id, [3, 10]) ? 1 : 0, // «Залда»: үстел нөмірімен (Ресторан, Кейтеринг); Кафе, Бургер, Пиццада ауыстыруға болады
		];
		$p['delivery'] = $f['delivery'] ? 1 : 0;
		$p['yourself'] = $f['pickup'] ? 1 : 0;
		$p['coffee'] = $f['tables'] ? 1 : 0;
		$p['qr_on'] = $f['qr'] ? null : 0;     // null = өзгермейді (мәзірді адам өзі ашады)
		$p['order_on'] = $f['qr_order'] ? 1 : 0;
		return $p;
	}

	// Компания бетіндегі тапсырыс түрлері (adm /company/): tid (1 Жеткізу, 2 Өзімен, 4 Залда, 3 Сервис) =>
	// use — әрқашан true (тапсырыс түрін бизнес түрі ЕШҚАШАН бұғаттамайды, адам өзі қосады), rare — бұл түрде сирек («қосымша» деген сұр жазу),
	// fit — шаблонда бар («түрге сай»), w — атау сөзі (null = бұрынғы атауы)
	public static function order_types($id) {
		$id = (int)$id;
		if (!isset(self::types()[$id])) return [];
		$f = self::feats($id);
		$sv = !in_array($id, [10, 11]); // Яндекс/Глово: кейтеринг пен оптта жоқ
		return [
			1 => ['use' => true, 'rare' => !$f['delivery'], 'fit' => $f['delivery'], 'w' => [10 => 'bt:ot Delivery catering', 11 => 'bt:ot Delivery wholesale'][$id] ?? 'bt:Delivery'],
			2 => ['use' => true, 'rare' => !$f['pickup'], 'fit' => $f['pickup'], 'w' => [8 => 'bt:ot Takeaway number', 11 => 'bt:ot Takeaway wholesale'][$id] ?? 'bt:Takeaway'],
			4 => ['use' => true, 'rare' => !$f['tables'], 'fit' => $f['tables'], 'w' => [10 => 'bt:ot Hall banquet'][$id] ?? 'bt:Hall'],
			3 => ['use' => true, 'rare' => !$sv, 'fit' => false, 'w' => null],
		];
	}
	// Компания бетіндегі бөлімдер: true — көрінеді. multi_cart бұрыннан қосулы болса бет оны бәрібір көрсетеді.
	public static function page($id) {
		$f = self::feats($id);
		return [
			'delivery' => $f['delivery'],   // «Жеткізу» табы, «Жеткізу аймақтары» сілтемесі
			'multi_cart' => $f['multi_cart'],
			'qr' => $f['qr'],               // «QR мәзір» сілтемесі
			'tables' => true,               // «Залда» түрі, үстел нөмірі режимі, «Үстелдер» беті: кез келген түрде қосуға болады (Сушиде де зал болады)
			'prepay' => $f['prepay'],       // «Онлайн төлем» табында предоплата кеңесі
		];
	}

	// ---- база ----
	private static function q($sql) { try { return db::query($sql); } catch (Throwable $e) { return false; } }
	private static function esc($v) { return mysqli_real_escape_string(db::$connect, (string)$v); }
	private static function row($sql) { $q = self::q($sql); return $q && $q !== true ? mysqli_fetch_assoc($q) : null; }
	public static function tb($t) {
		$k = '#'.$t;
		if (!isset(self::$cols[$k])) { $q = self::q("SHOW TABLES LIKE '$t'"); self::$cols[$k] = $q && mysqli_num_rows($q) > 0; }
		return self::$cols[$k];
	}
	public static function col($t, $c) {
		if (!isset(self::$cols[$t])) {
			self::$cols[$t] = [];
			if (self::tb($t)) { $q = self::q("SHOW COLUMNS FROM `$t`"); while ($q && $x = mysqli_fetch_assoc($q)) self::$cols[$t][$x['Field']] = 1; }
		}
		return isset(self::$cols[$t][$c]);
	}

	// ---- компания түрі ----
	// 2026-12-07: әр точканың өз түрі (company_branch.biz_type, NULL = компаниядан). load($cid, $bid): точка белгілі болса — сол точканың түрі;
	// $bid = 0 (иесі, точкасы жоқ адам) — компания түрі, ал has() компания мен барлық точкалардың кез келгенінде бар болса true (ештеңе жасырылмайды)
	public static function load($cid, $bid = 0) {
		self::$cid = (int)$cid; self::$bid = 0; self::$type = null; self::$types = [];
		if (!self::$cid) return null;
		$ct = self::company_type(self::$cid);
		$t = $ct;
		if ((int)$bid && ($b = self::branch_row(self::$cid, (int)$bid))) { self::$bid = (int)$b['id']; if ($b['own']) $t = $b['own']; }
		self::$type = $t ?: null;
		if (!self::$bid && self::$type) {
			self::$types = [self::$type];
			foreach (self::branches(self::$cid) as $x) if ($x['type'] && !in_array($x['type'], self::$types)) self::$types[] = $x['type'];
		}
		return self::$type;
	}
	public static function company_type($cid) {
		if (!self::col('company', 'biz_type')) return 0;
		$r = self::row("select biz_type from company where id = '".(int)$cid."'");
		$t = $r ? (int)$r['biz_type'] : 0;
		return isset(self::types()[$t]) ? $t : 0;
	}
	// точканың өз түрі (own, 0 = компаниядан) — тек осы компанияның точкасы болса
	private static function branch_row($cid, $bid) {
		$has = self::col('company_branch', 'biz_type');
		$r = self::row("select id".($has ? ", biz_type" : "")." from company_branch where id = '".(int)$bid."' and company_id = '".(int)$cid."'");
		if (!$r) return null;
		$o = (int)@$r['biz_type'];
		$r['own'] = isset(self::types()[$o]) && self::multi($cid) ? $o : 0; // бір точка: түр компанияда
		return $r;
	}
	// Точканың нақты түрі: өз түрі ?? компания түрі (0 = таңдалмаған)
	public static function branch($cid, $bid) {
		$b = self::branch_row($cid, $bid);
		return $b && $b['own'] ? $b['own'] : self::company_type($cid);
	}
	// [bid => ['id', 'name', 'own' (0 = компаниядан), 'type' (нақты)]]
	private static $brs = [];
	public static function branches($cid) {
		$cid = (int)$cid;
		if (isset(self::$brs[$cid])) return self::$brs[$cid];
		$r = []; $ct = self::company_type($cid); $has = self::col('company_branch', 'biz_type');
		$q = self::q("select id, name".($has ? ", biz_type" : "")." from company_branch where company_id = '$cid' order by number is null, number, id");
		while ($q && $x = mysqli_fetch_assoc($q)) {
			$o = (int)@$x['biz_type']; $o = isset(self::types()[$o]) ? $o : 0;
			$r[(int)$x['id']] = ['id' => (int)$x['id'], 'name' => $x['name'], 'own' => $o, 'type' => $o ?: $ct];
		}
		if (count($r) < 2) foreach ($r as $k => $x) { $r[$k]['own'] = 0; $r[$k]['type'] = $ct; } // бір точка: бәрі компанияда
		return self::$brs[$cid] = $r;
	}
	// 2+ точка бар ма (бір точкалы компанияда точканың өз мәндері қолданылмайды — бәрі компания баптауы)
	public static function multi($cid) { return count(self::branches($cid)) > 1; }
	// Нақты баптау басым: жеткізу / өзімен / зал компанияда қосулы болса, түрге қарамай бар (Сушиде зал, Экспресте жеткізу т.б.)
	private static $on = [];
	public static function has($f) {
		if (!self::$type) return true;
		$col = ['delivery' => 'delivery', 'pickup' => 'yourself', 'tables' => 'coffee'][$f] ?? '';
		if ($col && self::$cid && self::col('company', $col)) {
			$ok = self::$cid.'.'.self::$bid; // точка белгілі болса — точканың мәні (NULL = компанияныкі)
			if (!isset(self::$on[$ok])) self::$on[$ok] = self::ot(self::$cid, self::$bid, self::row("select * from company where id = '".self::$cid."'") ?: []);
			if ((int)@self::$on[$ok][$col]) return true;
		}
		foreach (self::$types ?: [self::$type] as $t) { $fl = self::feats($t); if (!isset($fl[$f]) || $fl[$f]) return true; }
		return false;
	}

	// ---- сөздер ----
	public static function w($k) {
		$W = self::words();
		if (!self::$seeded) { self::$seeded = true; self::seed($W); }
		$def = isset($W[$k]) ? $W[$k][0] : $k;
		return class_exists('t', false) ? t::w($k, $def) : $def;
	}
	public static function name($id) { $t = self::types(); return isset($t[$id]) ? self::w('bt:'.$t[$id][0]) : ''; }
	public static function desc($id) { $t = self::types(); return isset($t[$id]) ? self::w('bt:'.$t[$id][0].' d') : ''; }
	private static function seed($W) {
		if (!self::tb('site_word') || self::row("select id from site_word where name = '".self::VER."' and lang = 'kz'")) return;
		$vals = []; $lg = ['kz', 'en', 'ru', 'uz', 'ky'];
		foreach ($W as $k => $tr) foreach ($lg as $i => $l) if (isset($tr[$i]) && $tr[$i] !== '')
			$vals[] = "('".mysqli_real_escape_string(db::$connect, $k)."', '$l', '".mysqli_real_escape_string(db::$connect, $tr[$i])."')";
		$vals[] = "('".self::VER."', 'kz', '1')";
		foreach (array_chunk($vals, 100) as $ch) self::q("INSERT IGNORE INTO site_word (`name`, `lang`, `txt`) VALUES ".implode(', ', $ch));
		if (class_exists('t', false) && property_exists('t', 'words')) t::$words = null;
	}

	// ---- не өзгереді ----
	// Режимдер: 'type' — тек company.biz_type (бар компания үшін «Түрді сақтау»);
	// 'add' — түрге керегін ҚОСАДЫ ғана: өшіктерді қосады, бос мәнді толтырады, ештеңе өшірмейді, азайтпайды (бар компания);
	// 'full' — толық шаблон, өшіруімен (тек жаңа компания: әлі төленген тапсырысы жоқ).
	public static function is_new($cid) {
		if (!self::tb('retail_orders')) return true;
		return !self::row("select id from retail_orders where company_id = '".(int)$cid."' and paid = 1 limit 1");
	}
	public static function mode($cid, $mode) {
		if (!in_array($mode, ['type', 'add', 'full'], true)) $mode = 'type';
		if ($mode == 'full' && !self::is_new($cid)) $mode = 'add'; // бар компанияда толық шаблон жоқ
		return $mode;
	}

	// [[атауы, ескі, жаңа, қолдану], ...] — тек өзгеретіндері ($mode бойынша)
	// $bid (2026-12-07): точканың түрі — company_branch.biz_type жазылады (негізгі точка не жалғыз точка болса company.biz_type-қа да,
	// ескі код компания түрін оқиды). Толықтыру тек ҚОСАДЫ: точка бағандары сол точкаға, компания бағандары өшік не бос болса ғана.
	// 2+ точкалы компанияда толық шаблон (өшіру) жоқ — басқа точкаға тиер еді.
	public static function main_branch($cid) { $b = self::branches($cid); return $b ? (int)key($b) : 0; }
	private static function plan($cid, $id, $mode, $bid = 0) {
		$cid = (int)$cid; $id = (int)$id; $bid = (int)$bid; $r = [];
		if (!$cid || !isset(self::types()[$id])) return $r;
		$mode = self::mode($cid, $mode);
		if ($bid) {
			$brs = self::branches($cid);
			if (!isset($brs[$bid])) return $r;
			if ($mode == 'full' && count($brs) > 1) $mode = 'add';
		}
		$full = $mode == 'full'; $add_m = $mode != 'type';
		$p = self::preset($id);
		$c = self::row("select * from company where id = '$cid'") ?: [];
		$on = function ($v) { return $v ? self::w('bt:On') : self::w('bt:Off'); };
		$tn = function ($v) { return self::w([1 => 'bt:Delivery', 2 => 'bt:Takeaway', 3 => 'bt:Service', 4 => 'bt:Hall'][(int)$v] ?? 'bt:Delivery'); };
		// $up — өсу (қосу / бос мәнді толтыру): 'add' режимінде тек осылар
		$add = function ($l, $o, $n, $up, $run) use (&$r, $full, $add_m) {
			if ((string)$o === (string)$n || !$add_m || (!$full && !$up)) return;
			$r[] = [$l, $o, $n, $run];
		};
		$cq = function ($sql) use ($cid) { return function () use ($sql, $cid) { self::q("update company set $sql where id = '$cid'"); }; };

		if ($bid && self::col('company_branch', 'biz_type')) {
			$own = $brs[$bid]['own']; $sync = $bid == self::main_branch($cid) && self::col('company', 'biz_type') && (int)@$c['biz_type'] !== $id;
			if ($own !== $id || $sync) $r[] = [self::w('bt:Business type'), $own ? self::name($own) : ($brs[$bid]['type'] ? self::w('bt:From company').': '.self::name($brs[$bid]['type']) : '—'), self::name($id),
				function () use ($cid, $bid, $id, $sync) {
					self::q("update company_branch set biz_type = '$id' where id = '$bid' and company_id = '$cid'");
					if ($sync) self::q("update company set biz_type = '$id' where id = '$cid'");
					unset(self::$brs[$cid]);
				}];
		} elseif (self::col('company', 'biz_type') && (int)@$c['biz_type'] !== $id)
			$r[] = [self::w('bt:Business type'), (int)@$c['biz_type'] ? self::name((int)$c['biz_type']) : '—', self::name($id), $cq("biz_type = '$id'")];
		// тапсырыс түрлері: точка белгілі болса — сол точканың мәні (NULL = компанияныкі) және сол точкаға жазылады
		$oq = $cq; $co = $c;
		if ($bid && self::ot_ok()) {
			$co = self::ot($cid, $bid, $c);
			$oq = function ($sql) use ($cid, $bid) { return function () use ($sql, $cid, $bid) { self::ot_freeze($cid); self::q("update company_branch set $sql where id = '$bid' and company_id = '$cid'"); }; };
		}
		foreach (['delivery' => 'bt:Delivery', 'yourself' => 'bt:Takeaway', 'coffee' => 'bt:Hall'] as $k => $l)
			if (self::col('company', $k)) { $o = (int)@$co[$k]; $add(self::w($l), $on($o), $on($p[$k]), !$o && $p[$k], $oq("`$k` = '".(int)$p[$k]."'")); }
		// type_def бос ('') болса '—' (бұрын «Жеткізу» деп көрініп, 1-ге тең деп өткізіліп кететін)
		if (self::col('company', 'type_def')) $add(self::w('bt:Default type'), (int)@$co['type_def'] ? $tn($co['type_def']) : '—', $tn($p['type_def']), !(int)@$co['type_def'], $oq("type_def = '".(int)$p['type_def']."'"));
		// Сервис (Яндекс/Глово): кейтеринг пен оптта жоқ — тек толық шаблонда (жаңа компания) өшеді
		if (in_array($id, [10, 11]) && self::col('company', 'service') && (int)@$co['service']) $add(self::w('bt:Service'), $on(1), $on(0), false, $oq("service = '0'"));
		if (self::col('company', 'table_mode')) { $o = (int)@$co['table_mode']; $add(self::w('bt:Table mode'), $on($o), $on($p['table_mode']), !$o && $p['table_mode'], $oq("table_mode = '".(int)$p['table_mode']."'")); }
		if (self::col('company', 'multi_cart')) {
			$o = (int)@$c['multi_cart']; $pm = (int)$p['multi_cart_max'];
			$sql = "multi_cart = '".($pm ? 1 : 0)."'".($pm && self::col('company', 'multi_cart_max') ? ", multi_cart_max = '$pm'" : '');
			$add(self::w('bt:Multi cart'), $o ? (int)@$c['multi_cart_max'] : $on(0), $pm ?: $on(0), !$o && $pm, $cq($sql)); // қосулы тұрса — тимейді
		}
		// чек ені: әр точка (бар компанияда тек «Автомат» тұрғанын толтырады)
		if (self::col('company_branch', 'print_width')) {
			$q = self::q("select id, name, print_width from company_branch where company_id = '$cid'".($bid ? " and id = '$bid'" : ''));
			while ($q && $b = mysqli_fetch_assoc($q)) {
				$set = in_array((int)$b['print_width'], [58, 80]); $pb = (int)$b['id']; $pw = (int)$p['width'];
				$add(self::w('bt:Receipt width').' · '.$b['name'], $set ? (int)$b['print_width'].' мм' : self::w('bt:Auto'), $pw.' мм', !$set,
					function () use ($pb, $pw) { self::q("update company_branch set print_width = '$pw' where id = '$pb'"); });
			}
		}
		if (self::tb('company_receipt')) {
			$rc = self::row("select cfg from company_receipt where company_id = '$cid'");
			$j = $rc ? json_decode((string)$rc['cfg'], true) : [];
			if (!is_array($j)) $j = [];
			// 2026-12-07: 2+ точкада точканың чегі (company_branch.receipt_cfg — компаниядан өзгеше кілттер ғана)
			$rb = $bid && self::multi($cid) && self::col('company_branch', 'receipt_cfg') ? $bid : 0;
			$own = function () use ($rb) { $x = self::row("select receipt_cfg from company_branch where id = '$rb'"); $o = $x ? json_decode((string)$x['receipt_cfg'], true) : []; return is_array($o) ? $o : []; };
			if ($rb) $j = array_merge($j, $own());
			$rset = function ($k, $v) use ($cid, $rb, $own) {
				if ($rb) return function () use ($k, $v, $cid, $rb, $own) {
					$x = self::row("select cfg from company_receipt where company_id = '$cid'");
					$cj = $x ? json_decode((string)$x['cfg'], true) : []; if (!is_array($cj)) $cj = [];
					$o = $own(); if ((int)@$cj[$k] === (int)$v) unset($o[$k]); else $o[$k] = (int)$v;
					self::q("update company_branch set receipt_cfg = ".($o ? "'".self::esc(json_encode($o, JSON_UNESCAPED_UNICODE))."'" : 'NULL')." where id = '$rb'");
				};
				return function () use ($k, $v, $cid) {
					$x = self::row("select cfg from company_receipt where company_id = '$cid'");
					$j = $x ? json_decode((string)$x['cfg'], true) : []; if (!is_array($j)) $j = [];
					$j[$k] = (int)$v;
					$js = mysqli_real_escape_string(db::$connect, json_encode($j, JSON_UNESCAPED_UNICODE));
					if ($x) self::q("update company_receipt set cfg = '$js', upd_dt = now() where company_id = '$cid'");
					else self::q("insert into company_receipt (company_id, cfg, upd_dt) values ('$cid', '$js', now())");
				};
			};
			if (!empty($j['width']) && (int)$j['width'] != $p['width']) $add(self::w('bt:Receipt width'), (int)$j['width'].' мм', $p['width'].' мм', false, $rset('width', $p['width']));
			$o = !empty($j['big_number']);
			$add(self::w('bt:Big number'), $on($o), $on($p['big_number']), !$o && $p['big_number'], $rset('big_number', $p['big_number']));
		}
		// QR мәзір (мәзірдің өзін қоспаймыз; өшіру тек толық шаблонда)
		if (self::tb('company_menu')) {
			$m = self::row("select * from company_menu where company_id = '$cid'");
			$cur = $m ?: ['is_on' => 0, 'order_on' => 1, 'delivery_on' => 1, 'pickup_on' => 1, 'table_on' => 1];
			$mset = function ($k, $v) use ($cid) {
				return function () use ($k, $v, $cid) {
					if (!self::col('company_menu', $k)) return;
					if (self::row("select company_id from company_menu where company_id = '$cid'")) self::q("update company_menu set `$k` = '".(int)$v."' where company_id = '$cid'");
					else self::q("insert into company_menu (company_id, is_on, `$k`) values ('$cid', 0, '".(int)$v."')");
				};
			};
			if ($p['qr_on'] === 0 && $m) $add(self::w('bt:QR menu'), $on((int)$cur['is_on']), $on(0), false, $mset('is_on', 0));
			$add(self::w('bt:QR ordering'), (int)$cur['order_on'] ? self::w('bt:Ordering') : self::w('bt:View only'), $p['order_on'] ? self::w('bt:Ordering') : self::w('bt:View only'), !(int)$cur['order_on'] && $p['order_on'], $mset('order_on', $p['order_on']));
			foreach (['delivery_on' => 'delivery', 'pickup_on' => 'yourself', 'table_on' => 'coffee'] as $k => $pk) {
				$o = (int)$cur[$k];
				$add(self::w('bt:QR').' · '.self::w(['delivery_on' => 'bt:Delivery', 'pickup_on' => 'bt:Takeaway', 'table_on' => 'bt:Tables'][$k]), $on($o), $on($p[$pk]), !$o && $p[$pk], $mset($k, $p[$pk]));
			}
		}
		// Kaspi предоплата (сомасы бар болса, тек қосылады)
		if (self::feats($id)['prepay'] && self::tb('company_xpay')) {
			$x = self::row("select allow_prepay, prepay_sum from company_xpay where company_id = '$cid'");
			if ($x && (int)$x['prepay_sum'] > 0) $add(self::w('bt:Online prepay'), $on((int)$x['allow_prepay']), $on(1), !(int)$x['allow_prepay'],
				function () use ($cid) { self::q("update company_xpay set allow_prepay = 1, upd_dt = now() where company_id = '$cid' and prepay_sum > 0"); });
		}
		return $r;
	}

	public static function diff($cid, $id, $mode = 'add', $bid = 0) {
		return array_map(function ($x) { return [$x[0], $x[1], $x[2]]; }, self::plan($cid, $id, $mode, $bid));
	}

	// ---- қолдану ----
	// кэшбэк, сыйлық, тариф, граммовка мұнда ҚОСЫЛМАЙДЫ — тек кеңес
	public static function apply($cid, $id, $mode = 'type', $bid = 0) {
		$cid = (int)$cid; $id = (int)$id; $bid = (int)$bid;
		if (!$cid || !isset(self::types()[$id]) || !self::row("select id from company where id = '$cid'")) return false;
		if ($bid && !isset(self::branches($cid)[$bid])) return false;
		foreach (self::plan($cid, $id, $mode, $bid) as $x) call_user_func($x[3]);
		if ($bid) self::ot_union($cid);
		unset(self::$brs[$cid]); self::$on = [];
		if (self::$cid == $cid && (!$bid || $bid == self::$bid)) self::$type = $id;
		return true;
	}
	// ---- точканың тапсырыс түрлері (2026-12-07) ----
	// company_branch.delivery/yourself/coffee/service/table_mode/type_def: NULL = компанияныкі. Компания бағандары — барлық точканың бірігуі
	// (бір точкада бар болса 1), ескі код (меню, аймақтар, кесте) ештеңені жасырмасын; type_def — негізгі точканыкі.
	const OT = ['delivery', 'yourself', 'coffee', 'service', 'table_mode', 'type_def'];
	public static function ot_ok() { foreach (self::OT as $k) if (!self::col('company_branch', $k)) return false; return true; }
	// $c (company жолы) үстіне точканың мәндері
	// 2026-12-07: точканың касса/жеткізу/Telegram баптаулары (NULL = компанияныкі). Бір точкалы компанияда қолданылмайды.
	const BS = ['print', 'red', 'multi_cart', 'multi_cart_max', 'kv', 'delivery_price', 'chat_id', 'chat_send', 'tg_title', 'menu_min_sum', 'menu_order_on'];
	public static function bs_ok($k = 'print') { return self::col('company_branch', $k); }
	public static function ot($cid, $bid, $c) {
		if (!(int)$bid || !self::multi($cid)) return $c;
		$b = self::row("select * from company_branch where id = '".(int)$bid."' and company_id = '".(int)$cid."'");
		if ($b) foreach (array_merge(self::OT, self::BS) as $k) if (isset($b[$k])) $c[$k] = $b[$k];
		if ($b) foreach (['menu_min_sum' => 'min_sum', 'menu_order_on' => 'order_on'] as $k => $mk) if (!isset($c[$k])) { // QR мәзір: точкада жоқ болса компанияныкі
			static $mc = []; if (!isset($mc[(int)$cid])) $mc[(int)$cid] = self::tb('company_menu') ? (self::row("select min_sum, order_on from company_menu where company_id = '".(int)$cid."'") ?: []) : [];
			$c[$k] = $mc[(int)$cid][$mk] ?? ($k == 'menu_order_on' ? 1 : 0);
		}
		return $c;
	}
	// Точкаға жазу: компанияның мәнімен бірдей болса NULL (компания өзгерсе, точка да соған ереді)
	public static function bs_save($cid, $bid, array $v) {
		$cid = (int)$cid; $bid = (int)$bid; if (!$cid || !$bid) return;
		$c = self::row("select * from company where id = '$cid'") ?: []; $set = [];
		$m = self::tb('company_menu') ? self::row("select min_sum, order_on from company_menu where company_id = '$cid'") : null; // QR мәзір: company_menu
		$c['menu_min_sum'] = $m ? $m['min_sum'] : 0; $c['menu_order_on'] = $m ? $m['order_on'] : 1;
		foreach ($v as $k => $x) {
			if (!in_array($k, self::BS, true) || !self::col('company_branch', $k)) continue;
			$same = array_key_exists($k, $c) && (string)$c[$k] === (string)$x;
			$set[] = "`$k` = ".($same || $x === null ? 'NULL' : "'".self::esc((string)$x)."'");
		}
		if ($set) self::q("update company_branch set ".implode(', ', $set)." where id = '$bid' and company_id = '$cid'");
	}
	// бір точканы өзгертпес бұрын: NULL тұрған точкалар компанияның қазіргі мәнін алады (одан кейін компания бағаны бірігу болады)
	public static function ot_freeze($cid) {
		$cid = (int)$cid; if (!self::ot_ok()) return;
		foreach (self::OT as $k) if (self::col('company', $k)) self::q("update company_branch b join company c on c.id = b.company_id set b.`$k` = ".($k == 'type_def' ? "cast(c.`$k` as unsigned)" : "c.`$k`")." where b.company_id = '$cid' and b.`$k` is null");
	}
	public static function ot_union($cid) {
		$cid = (int)$cid; if (!self::ot_ok()) return;
		$r = self::row("select ".implode(', ', array_map(function ($k) { return "max(`$k`) `$k`"; }, self::OT))." from company_branch where company_id = '$cid'");
		if (!$r || $r['delivery'] === null) return;
		$set = [];
		foreach (['delivery', 'yourself', 'coffee', 'service', 'table_mode'] as $k) if (self::col('company', $k) && $r[$k] !== null) $set[] = "`$k` = '".(int)$r[$k]."'";
		$m = self::main_branch($cid);
		$td = $m ? self::row("select type_def from company_branch where id = '$m'") : null;
		if ($td && $td['type_def'] !== null && self::col('company', 'type_def')) $set[] = "type_def = '".(int)$td['type_def']."'";
		if ($set) self::q("update company set ".implode(', ', $set)." where id = '$cid'");
		self::$on = [];
	}

	// Точканы компания түріне қайтару (biz_type = NULL). Негізгі точка компания түрін өзі ұстайды, оны қайтаруға болмайды.
	public static function reset_branch($cid, $bid) {
		$cid = (int)$cid; $bid = (int)$bid;
		if (!self::col('company_branch', 'biz_type') || !isset(self::branches($cid)[$bid]) || $bid == self::main_branch($cid)) return false;
		self::q("update company_branch set biz_type = NULL where id = '$bid' and company_id = '$cid'");
		unset(self::$brs[$cid]);
		return true;
	}

	// [kz, en, ru, uz, ky]
	public static function words() {
		return [
			'bt:Kind' => ['Точка түрі', 'Location kind', 'Вид точки', 'Nuqta turi', 'Точканын түрү'],
			'bt:Kind brand' => ['Бренд (бір ғимарат)', 'Brand (same building)', 'Бренд (одно здание)', 'Brend (bitta bino)', 'Бренд (бир имарат)'],
			'bt:Kind place' => ['Бөлек орын', 'Separate place', 'Отдельное место', 'Alohida joy', 'Өзүнчө жер'],
			'bt:kind_note' => ['Бренд — ас үй, қойма, накладной ортақ, тек мәзірі мен түрі бөлек. Бөлек орын — шынымен басқа жерде: өз баптауы, накладнойы мен қалдығы.', 'Brand: kitchen, stock and waybills are shared, only the menu and type differ. Separate place: really elsewhere, with its own settings, waybills and stock.', 'Бренд — кухня, склад и накладные общие, отдельные только меню и тип. Отдельное место — действительно в другом месте: свои настройки, накладные и остатки.', 'Brend — oshxona, ombor va nakladnoy umumiy, faqat menyu va turi alohida. Alohida joy — haqiqatan boshqa joyda: o‘z sozlamalari, nakladnoyi va qoldig‘i.', 'Бренд — ашкана, кампа жана накладной жалпы, менюсу жана түрү гана өзүнчө. Өзүнчө жер — чындап башка жерде: өз жөндөөлөрү, накладнойу жана калдыгы.'],
			'bt:Point' => ['Точка', 'Location', 'Точка', 'Nuqta', 'Точка'],
			'bt:From company' => ['Компаниядан', 'From company', 'От компании', 'Kompaniyadan', 'Компаниядан'],
			'bt:Main point' => ['Негізгі точка', 'Main location', 'Основная точка', 'Asosiy nuqta', 'Негизги точка'],
			'bt:main_note' => ['Негізгі точканың түрі — компанияның әдепкі түрі: түрі таңдалмаған жаңа точка осыны алады.', 'The main location type is the company default: a new location with no type of its own gets it.', 'Тип основной точки — тип компании по умолчанию: его получает новая точка без своего типа.', 'Asosiy nuqta turi — kompaniyaning standart turi: o‘z turi tanlanmagan yangi nuqta shuni oladi.', 'Негизги точканын түрү — компаниянын демейки түрү: өз түрү тандалбаган жаңы точка ушуну алат.'],
			'bt:Reset to company' => ['Компания түріне қайтару', 'Use the company type', 'Вернуть тип компании', 'Kompaniya turiga qaytarish', 'Компаниянын түрүнө кайтаруу'],
			'bt:Reset done' => ['Точка компания түріне қайтарылды', 'The location now uses the company type', 'Точка снова использует тип компании', 'Nuqta kompaniya turiga qaytarildi', 'Точка компаниянын түрүнө кайтарылды'],
			'bt:Pay and receipt' => ['Төлем және чек', 'Payment and receipt', 'Оплата и чек', 'To‘lov va chek', 'Төлөм жана чек'],
			'bt:Place name' => ['Мекеме атауы (чекте)', 'Place name (on receipt)', 'Название заведения (в чеке)', 'Muassasa nomi (chekda)', 'Мекеменин аталышы (чекте)'],
			'bt:Like main' => ['Негізгі точкадай', 'Same as main location', 'Как основная точка', 'Asosiy nuqtadek', 'Негизги точкадай'],
			'bt:Change' => ['Өзгерту', 'Change', 'Изменить', 'O‘zgartirish', 'Өзгөртүү'],
			'bt:point_note' => ['Әр точканың өз түрі болады: касса, QR мәзір мен чек сол точкаға сай. Толықтыру тек қосады, ештеңе өшірмейді.', 'Each location has its own type: cashbox, QR menu and receipt follow it. Fill in only adds, it turns nothing off.', 'У каждой точки свой тип: касса, QR-меню и чек подстраиваются под него. «Дополнить» только добавляет и ничего не выключает.', 'Har bir nuqtaning o‘z turi bor: kassa, QR menyu va chek shunga moslanadi. To‘ldirish faqat qo‘shadi, hech narsani o‘chirmaydi.', 'Ар бир точканын өз түрү болот: касса, QR меню жана чек ошого ылайык. Толуктоо гана кошот, эч нерсени өчүрбөйт.'],
			'bt:Business type' => ['Бизнес түрі', 'Business type', 'Тип бизнеса', 'Biznes turi', 'Бизнес түрү'],
			'bt:Choose type' => ['Бизнес түрін таңдау', 'Choose business type', 'Выбор типа бизнеса', 'Biznes turini tanlash', 'Бизнес түрүн тандоо'],
			'bt:type_note' => ['Түрді таңдасаңыз, касса, QR мәзір, чек және басқа баптаулар соған сай қойылады. Өнімдер, тапсырыстар, қызметкерлер мен клиенттер өзгермейді.', 'Pick a type and the cashbox, QR menu, receipt and other settings are set to match. Products, orders, staff and clients do not change.', 'Выберите тип, и касса, QR-меню, чек и другие настройки подстроятся под него. Товары, заказы, сотрудники и клиенты не меняются.', 'Turni tanlasangiz, kassa, QR menyu, chek va boshqa sozlamalar shunga moslanadi. Mahsulotlar, buyurtmalar, xodimlar va mijozlar o‘zgarmaydi.', 'Түрүн тандасаңыз, касса, QR меню, чек жана башка жөндөөлөр ага ылайык коюлат. Товарлар, буйрутмалар, кызматкерлер жана кардарлар өзгөрбөйт.'],
			'bt:Current' => ['Қазіргі', 'Current', 'Текущий', 'Hozirgi', 'Азыркы'],
			'bt:Not set' => ['Таңдалмаған', 'Not chosen', 'Не выбран', 'Tanlanmagan', 'Тандалган эмес'],
			'bt:Changes' => ['Не өзгереді', 'What will change', 'Что изменится', 'Nima o‘zgaradi', 'Эмне өзгөрөт'],
			'bt:No changes' => ['Баптаулар осы түрге сай тұр, өзгеріс жоқ.', 'Settings already match this type.', 'Настройки уже подходят под этот тип.', 'Sozlamalar allaqachon shu turga mos.', 'Жөндөөлөр бул түргө ылайык турат.'],
			'bt:Apply' => ['Қолдану', 'Apply', 'Применить', 'Qo‘llash', 'Колдонуу'],
			'bt:Applied' => ['Бизнес түрі қолданылды', 'Business type applied', 'Тип бизнеса применён', 'Biznes turi qo‘llandi', 'Бизнес түрү колдонулду'],
			'bt:Pick first' => ['Алдымен түрді таңдаңыз', 'Pick a type first', 'Сначала выберите тип', 'Avval turni tanlang', 'Адегенде түрүн тандаңыз'],
			'bt:Suggested plan' => ['Ұсынылатын тариф', 'Suggested plan', 'Рекомендуемый тариф', 'Tavsiya etilgan tarif', 'Сунушталган тариф'],
			'bt:Suggested grammovka' => ['Граммовка шаблоны', 'Portion template', 'Шаблон граммовки', 'Grammovka shabloni', 'Граммовка үлгүсү'],
			'bt:Suggested gift' => ['Сыйлық ұсынысы: әр {n}-ші тапсырыс тегін. Сыйлық тағамын «Сыйлық» бетінде таңдаңыз.', 'Gift idea: every {n}th order free. Pick the gift dish on the Gift page.', 'Идея подарка: каждый {n}-й заказ бесплатно. Блюдо-подарок выберите на странице «Подарок».', 'Sovg‘a g‘oyasi: har {n}-buyurtma bepul. Sovg‘a taomini «Sovg‘a» sahifasida tanlang.', 'Белек сунушу: ар {n}-буйрутма акысыз. Белек тамакты «Белек» барагында тандаңыз.'],
			'bt:hint_note' => ['Тариф пен граммовка тек кеңес, өзі өзгермейді.', 'Plan and portion template are only hints and do not change.', 'Тариф и граммовка только подсказка, сами не меняются.', 'Tarif va grammovka faqat maslahat, o‘zi o‘zgarmaydi.', 'Тариф жана граммовка кеңеш гана, өзү өзгөрбөйт.'],
			'bt:std' => ['Стандарт', 'Standard', 'Стандарт', 'Standart', 'Стандарт'],
			'bt:eco' => ['Эконом', 'Economy', 'Эконом', 'Ekonom', 'Эконом'],
			'bt:prem' => ['Премиум', 'Premium', 'Премиум', 'Premium', 'Премиум'],
			'bt:On' => ['Қосулы', 'On', 'Вкл.', 'Yoqilgan', 'Күйүк'],
			'bt:Off' => ['Өшірулі', 'Off', 'Выкл.', 'O‘chirilgan', 'Өчүк'],
			'bt:Auto' => ['Автомат', 'Auto', 'Авто', 'Avto', 'Автомат'],
			'bt:Delivery' => ['Жеткізу', 'Delivery', 'Доставка', 'Yetkazib berish', 'Жеткирүү'],
			'bt:Takeaway' => ['Өзімен алып кету', 'Takeaway', 'С собой', 'Olib ketish', 'Алып кетүү'],
			'bt:Hall' => ['Залда (үстел)', 'Dine-in (tables)', 'В зале (столы)', 'Zalda (stol)', 'Залда (үстөл)'],
			'bt:Service' => ['Сервис', 'Service', 'Сервис', 'Servis', 'Сервис'],
			'bt:Tables' => ['Үстелге', 'To the table', 'К столу', 'Stolga', 'Үстөлгө'],
			'bt:Default type' => ['Кассада бірінші түр', 'First type at the cashbox', 'Первый тип в кассе', 'Kassada birinchi tur', 'Кассада биринчи түр'],
			'bt:Multi cart' => ['Бірнеше касса қатары', 'Several carts', 'Несколько корзин', 'Bir nechta savat', 'Бир нече себет'],
			'bt:Cashback' => ['Кэшбэк', 'Cashback', 'Кэшбэк', 'Keshbek', 'Кэшбэк'],
			'bt:Receipt width' => ['Чек ені', 'Receipt width', 'Ширина чека', 'Chek kengligi', 'Чектин туурасы'],
			'bt:Big number' => ['Чекте үлкен нөмір', 'Big number on the receipt', 'Крупный номер в чеке', 'Chekda katta raqam', 'Чекте чоң номер'],
			'bt:QR' => ['QR', 'QR', 'QR', 'QR', 'QR'],
			'bt:QR menu' => ['QR мәзір', 'QR menu', 'QR-меню', 'QR menyu', 'QR меню'],
			'bt:QR ordering' => ['QR мәзірден тапсырыс', 'Ordering from the QR menu', 'Заказ из QR-меню', 'QR menyudan buyurtma', 'QR менюдан буйрутма'],
			'bt:Ordering' => ['Тапсырыс беріледі', 'Ordering', 'Можно заказать', 'Buyurtma beriladi', 'Буйрутма берилет'],
			'bt:View only' => ['Тек көру', 'View only', 'Только просмотр', 'Faqat ko‘rish', 'Көрүү гана'],
			'bt:Online prepay' => ['Kaspi предоплата', 'Kaspi prepayment', 'Предоплата Kaspi', 'Kaspi oldindan to‘lov', 'Kaspi алдын ала төлөм'],
			'bt:Off for type' => ['Бұл бизнес түрінде бұл бөлім өшірулі', 'This section is off for your business type', 'Этот раздел выключен для вашего типа бизнеса', 'Bu bo‘lim biznes turingiz uchun o‘chirilgan', 'Бул бөлүм бизнес түрүңүз үчүн өчүк'],
			'bt:Change type' => ['Түрін «Компания баптаулары» → «Бизнес түрі» бетінде өзгертуге болады.', 'You can change the type in Company settings → Business type.', 'Тип можно изменить в «Настройки компании» → «Тип бизнеса».', 'Turini «Kompaniya sozlamalari» → «Biznes turi» bo‘limida o‘zgartirish mumkin.', 'Түрүн «Компаниянын жөндөөлөрү» → «Бизнес түрү» бөлүмүндө өзгөртсө болот.'],
			'bt:Guests' => ['Қонақ саны', 'Guests', 'Гостей', 'Mehmonlar soni', 'Конок саны'],
			'bt:Event date' => ['Іс-шара күні', 'Event date', 'Дата мероприятия', 'Tadbir sanasi', 'Иш-чара күнү'],
			'bt:Order ready' => ['Дайын — шақыру', 'Ready — call', 'Готов — позвать', 'Tayyor — chaqirish', 'Даяр — чакыруу'],
			'bt:Order number' => ['Тапсырыс нөмірі', 'Order number', 'Номер заказа', 'Buyurtma raqami', 'Буйрутма номери'],
			'bt:Table mode' => ['Залда: үстел нөмірімен', 'Dine-in: with table number', 'В зале: с номером стола', 'Zalda: stol raqami bilan', 'Залда: үстөл номери менен'],
			'bt:Debt' => ['Қарызға', 'On credit', 'В долг', 'Qarzga', 'Карызга'],
			'rc:Big number' => ['Нөмір өте ірі (нөмірмен шақыру үшін)', 'Extra large number (to call by number)', 'Очень крупный номер (вызов по номеру)', 'Juda katta raqam (raqam bilan chaqirish uchun)', 'Өтө чоң номер (номер менен чакыруу үчүн)'],
			'bt:ob d' => ['Түрін таңдасаңыз, баптаулар соған сай өзі қойылады', 'Pick your type and settings are set to match', 'Выберите тип, и настройки подстроятся сами', 'Turni tanlang, sozlamalar o‘zi moslanadi', 'Түрүн тандаңыз, жөндөөлөр өзү коюлат'],
			// bt:_v2 (2026-12-05): компания беті түрге сай
			'bt:ot Delivery catering' => ['Жеткізу / іс-шараға шығу', 'Delivery / on-site event', 'Доставка / выезд на мероприятие', 'Yetkazish / tadbirga chiqish', 'Жеткирүү / иш-чарага чыгуу'],
			'bt:ot Delivery wholesale' => ['Жеткізу (накладноймен)', 'Delivery (with waybill)', 'Доставка (с накладной)', 'Yetkazish (yuk xati bilan)', 'Жеткирүү (накладной менен)'],
			'bt:ot Takeaway number' => ['Өзі алады (нөмірмен шақыру)', 'Pick-up (called by number)', 'Самовывоз (вызов по номеру)', 'O‘zi oladi (raqam bilan chaqirish)', 'Өзү алат (номер менен чакыруу)'],
			'bt:ot Takeaway wholesale' => ['Қоймадан алып кету', 'Pick-up from warehouse', 'Самовывоз со склада', 'Ombordan olib ketish', 'Кампадан алып кетүү'],
			'bt:ot Hall banquet' => ['Банкет залы (үстел)', 'Banquet hall (tables)', 'Банкетный зал (столы)', 'Banket zali (stol)', 'Банкет залы (үстөл)'],
			'bt:Fits type' => ['түрге сай', 'fits type', 'по типу', 'turga mos', 'түргө ылайык'],
			'bt:Not for type' => ['Бұл бизнес түрінде қолданылмайды', 'Not used in this business type', 'Не используется в этом типе бизнеса', 'Bu biznes turida ishlatilmaydi', 'Бул бизнес түрүндө колдонулбайт'],
			'bt:prepay_hint' => ['Бұл бизнес түрінде предоплата ұсынылады: тапсырыс расталуы үшін клиент алдын ала бір бөлігін төлейді.', 'Prepayment is recommended for this business type: the client pays part upfront to confirm the order.', 'Для этого типа бизнеса рекомендуется предоплата: клиент заранее платит часть, чтобы подтвердить заказ.', 'Bu biznes turida oldindan to‘lov tavsiya etiladi: buyurtmani tasdiqlash uchun mijoz bir qismini oldindan to‘laydi.', 'Бул бизнес түрүндө алдын ала төлөм сунушталат: буйрутманы ырастоо үчүн кардар бир бөлүгүн алдын ала төлөйт.'],
			'bt:prepay_hint catering' => ['Кейтерингте әдетте 50% предоплата алынады.', 'Catering usually takes a 50% prepayment.', 'В кейтеринге обычно берут предоплату 50%.', 'Keteringda odatda 50% oldindan to‘lov olinadi.', 'Кейтерингде адатта 50% алдын ала төлөм алынат.'],
			'bt:Suggested cashback' => ['Кеңес: кэшбэк 5% — «Кэшбэк» бетінде өзіңіз қосасыз', 'Hint: 5% cashback — turn it on yourself on the Cashback page', 'Совет: кэшбэк 5% — включите сами на странице «Кэшбэк»', 'Maslahat: 5% keshbek — «Keshbek» sahifasida o‘zingiz yoqasiz', 'Кеңеш: 5% кэшбэк — «Кэшбэк» барагында өзүңүз күйгүзөсүз'],
			'bt:Save type' => ['Түрді сақтау', 'Save type', 'Сохранить тип', 'Turni saqlash', 'Түрүн сактоо'],
			'bt:Fill' => ['Баптауларды түрге сай толықтыру', 'Add what the type needs', 'Дополнить настройки под тип', 'Sozlamalarni turga moslab to‘ldirish', 'Жөндөөлөрдү түргө ылайык толуктоо'],
			'bt:Full' => ['Толық шаблонды қолдану', 'Apply the full template', 'Применить шаблон полностью', 'To‘liq shablonni qo‘llash', 'Толук үлгүнү колдонуу'],
			'bt:save_note' => ['«Түрді сақтау» тек бизнес түрін белгілейді, баптаулар өзгермейді.', '«Save type» only marks the business type; settings do not change.', '«Сохранить тип» только отмечает тип бизнеса, настройки не меняются.', '«Turni saqlash» faqat biznes turini belgilaydi, sozlamalar o‘zgarmaydi.', '«Түрүн сактоо» бизнес түрүн гана белгилейт, жөндөөлөр өзгөрбөйт.'],
			'bt:fill_note' => ['«Толықтыру» тек өшік тұрған керек баптауларды қосады. Қосулы тұрғанына (бірнеше касса қатары, QR, жеткізу т.б.) тимейді, ештеңе өшпейді.', '«Add» only switches on needed settings that are off. Settings already on (several carts, QR, delivery etc.) stay; nothing is switched off.', '«Дополнить» только включает нужные выключенные настройки. Включённые (несколько корзин, QR, доставка и т.д.) не трогает, ничего не выключает.', '«To‘ldirish» faqat o‘chiq turgan kerakli sozlamalarni yoqadi. Yoqilganlariga (bir nechta savat, QR, yetkazish va h.k.) tegmaydi, hech narsa o‘chmaydi.', '«Толуктоо» өчүк турган керектүү жөндөөлөрдү гана күйгүзөт. Күйүк тургандарына (бир нече себет, QR, жеткирүү ж.б.) тийбейт, эч нерсе өчпөйт.'],
			'bt:full_note' => ['Жаңа компания (әлі тапсырыс жоқ): шаблон толық қойылады, түрге керек емесі өшіріледі.', 'New company (no orders yet): the full template is set, what the type does not need is switched off.', 'Новая компания (ещё нет заказов): шаблон ставится полностью, ненужное для типа выключается.', 'Yangi kompaniya (hali buyurtma yo‘q): shablon to‘liq qo‘yiladi, turga keraksizi o‘chiriladi.', 'Жаңы компания (азырынча буйрутма жок): үлгү толук коюлат, түргө кереги жогу өчүрүлөт.'],
			'bt:Saved type' => ['Бизнес түрі сақталды', 'Business type saved', 'Тип бизнеса сохранён', 'Biznes turi saqlandi', 'Бизнес түрү сакталды'],
			'bt:Rare' => ['Қосымша: бұл түрде сирек қолданылады, керек болса қосыңыз', 'Optional: rare for this type, turn it on if you need it', 'Дополнительно: в этом типе редко, включите при необходимости', 'Qo‘shimcha: bu turda kam ishlatiladi, kerak bo‘lsa yoqing', 'Кошумча: бул түрдө сейрек колдонулат, керек болсо күйгүзүңүз'],
			'bt:Not for type on' => ['Бұл бизнес түрінде әдетте қолданылмайды, бірақ сізде қосулы — өзіңіз шешесіз', 'Not usual for this business type, but it is on for you — your choice', 'Обычно не используется в этом типе бизнеса, но у вас включено — решайте сами', 'Bu biznes turida odatda ishlatilmaydi, lekin sizda yoqilgan — o‘zingiz hal qilasiz', 'Бул бизнес түрүндө адатта колдонулбайт, бирок сизде күйүк — өзүңүз чечесиз'],
			'bt:hint_note2' => ['Тариф, граммовка, кэшбэк пен сыйлық — тек кеңес, өзі қосылмайды.', 'Plan, portion template, cashback and gift are only hints and are not switched on.', 'Тариф, граммовка, кэшбэк и подарок — только подсказка, сами не включаются.', 'Tarif, grammovka, keshbek va sovg‘a — faqat maslahat, o‘zi yoqilmaydi.', 'Тариф, граммовка, кэшбэк жана белек — кеңеш гана, өзү күйбөйт.'],

			'bt:sushi' => ['Суши', 'Sushi', 'Суши', 'Sushi', 'Суши'],
			'bt:sushi d' => ['Суши мен роллдар: негізі жеткізу, курьер мен раздача, предоплата, кэшбэк.', 'Sushi and rolls: mostly delivery, couriers and dispatch, prepayment, cashback.', 'Суши и роллы: в основном доставка, курьеры и раздача, предоплата, кэшбэк.', 'Sushi va rollar: asosan yetkazib berish, kuryer va tarqatish, oldindan to‘lov, keshbek.', 'Суши жана роллдор: негизинен жеткирүү, курьер жана раздача, алдын ала төлөм, кэшбэк.'],
			'bt:cafe' => ['Кафе', 'Cafe', 'Кафе', 'Kafe', 'Кафе'],
			'bt:cafe d' => ['Кофейня, асхана, шайхана, ұлттық тағамдар, шашлычная: зал, үстелдер, бірнеше қатар.', 'Coffee shop, canteen, tea house, national food, grill: hall, tables, several carts.', 'Кофейня, столовая, чайхана, национальная кухня, шашлычная: зал, столы, несколько корзин.', 'Qahvaxona, oshxona, choyxona, milliy taomlar, kabobxona: zal, stollar, bir nechta savat.', 'Кофейня, ашкана, чайкана, улуттук тамактар, шашлычная: зал, үстөлдөр, бир нече себет.'],
			'bt:restaurant' => ['Ресторан', 'Restaurant', 'Ресторан', 'Restoran', 'Ресторан'],
			'bt:restaurant d' => ['Үлкен ресторан: зал мен үстелдер, 10 қатарға дейін, QR мәзір тек көру үшін.', 'Large restaurant: hall and tables, up to 10 carts, QR menu for viewing.', 'Большой ресторан: зал и столы, до 10 корзин, QR-меню только для просмотра.', 'Katta restoran: zal va stollar, 10 tagacha savat, QR menyu faqat ko‘rish uchun.', 'Чоң ресторан: зал жана үстөлдөр, 10 себетке чейин, QR меню көрүү үчүн гана.'],
			'bt:lavash' => ['Лаваш / донер', 'Lavash / doner', 'Лаваш / донер', 'Lavash / doner', 'Лаваш / донер'],
			'bt:lavash d' => ['Тез дайындалады: негізі өзімен алып кету, жеткізу бар, үстел таңдау жоқ.', 'Fast food: mostly takeaway, delivery too, no table choice.', 'Быстро: в основном с собой, есть доставка, без выбора стола.', 'Tez tayyorlanadi: asosan olib ketish, yetkazish ham bor, stol tanlash yo‘q.', 'Тез даярдалат: негизинен алып кетүү, жеткирүү бар, үстөл тандоо жок.'],
			'bt:burger' => ['Бургерная', 'Burger place', 'Бургерная', 'Burgerxona', 'Бургерная'],
			'bt:burger d' => ['Бургер: өзімен алып кету, зал мен жеткізу, кэшбэк.', 'Burgers: takeaway, hall and delivery, cashback.', 'Бургеры: с собой, зал и доставка, кэшбэк.', 'Burger: olib ketish, zal va yetkazish, keshbek.', 'Бургер: алып кетүү, зал жана жеткирүү, кэшбэк.'],
			'bt:pizza' => ['Пиццерия', 'Pizzeria', 'Пиццерия', 'Pitsseriya', 'Пиццерия'],
			'bt:pizza d' => ['Пицца: негізі жеткізу, зал, курьер, кэшбэк және әр 5-ші пицца сыйлық.', 'Pizza: mostly delivery, hall, couriers, cashback and every 5th pizza free.', 'Пицца: в основном доставка, зал, курьеры, кэшбэк и каждая 5-я пицца в подарок.', 'Pitsa: asosan yetkazish, zal, kuryer, keshbek va har 5-pitsa sovg‘a.', 'Пицца: негизинен жеткирүү, зал, курьер, кэшбэк жана ар 5-пицца белек.'],
			'bt:express' => ['Экспресс-точка', 'Express point', 'Экспресс-точка', 'Ekspress nuqta', 'Экспресс-точка'],
			'bt:express d' => ['Балмұздақ, дайын сусын, кофе: отыратын орын жоқ, үстел таңдалмайды, жеткізу жоқ.', 'Ice cream, ready drinks, coffee: no seating, no table choice, no delivery.', 'Мороженое, готовые напитки, кофе: без посадки, без выбора стола, без доставки.', 'Muzqaymoq, tayyor ichimlik, qahva: o‘tirish joyi yo‘q, stol tanlanmaydi, yetkazish yo‘q.', 'Балмуздак, даяр суусундук, кофе: отуруучу орун жок, үстөл тандалбайт, жеткирүү жок.'],
			'bt:foodcourt' => ['Фудкорт точкасы', 'Food court point', 'Точка на фудкорте', 'Fudkort nuqtasi', 'Фудкорт точкасы'],
			'bt:foodcourt d' => ['Ортақ зал, үстел таңдалмайды: тапсырыс дайын болғанда нөмірімен шақырылады.', 'Shared hall, no table choice: the order is called by number when ready.', 'Общий зал, без выбора стола: заказ вызывают по номеру, когда готов.', 'Umumiy zal, stol tanlanmaydi: buyurtma tayyor bo‘lganda raqami bilan chaqiriladi.', 'Жалпы зал, үстөл тандалбайт: буйрутма даяр болгондо номери менен чакырылат.'],
			'bt:pastry' => ['Кондитерская', 'Pastry shop', 'Кондитерская', 'Qandolatxona', 'Кондитердик'],
			'bt:pastry d' => ['Торт пен десерт: күні белгіленген алдын ала тапсырыс, предоплата, кэшбэк.', 'Cakes and desserts: preorders with a date, prepayment, cashback.', 'Торты и десерты: предзаказы с датой, предоплата, кэшбэк.', 'Tort va desertlar: sanasi bilan oldindan buyurtma, oldindan to‘lov, keshbek.', 'Торт жана десерттер: күнү белгиленген алдын ала буйрутма, алдын ала төлөм, кэшбэк.'],
			'bt:catering' => ['Кейтеринг / банкет', 'Catering / banquet', 'Кейтеринг / банкет', 'Ketering / banket', 'Кейтеринг / банкет'],
			'bt:catering d' => ['Іс-шара күні, қонақ саны, 50% предоплата, негізі жеткізу не шығу.', 'Event date, guest count, 50% prepayment, mostly delivery or on-site.', 'Дата мероприятия, число гостей, предоплата 50%, в основном доставка или выезд.', 'Tadbir sanasi, mehmonlar soni, 50% oldindan to‘lov, asosan yetkazish yoki chiqish.', 'Иш-чара күнү, конок саны, 50% алдын ала төлөм, негизинен жеткирүү же чыгуу.'],
			'bt:wholesale' => ['Опт / қойма', 'Wholesale / warehouse', 'Опт / склад', 'Ulgurji / ombor', 'Дүң / кампа'],
			'bt:wholesale d' => ['Азық-түлік көтерме саудасы: кг мен дана, қарызға сату, жеткізу, накладной мен қалдық. QR мен кухня жоқ.', 'Wholesale food: kg and pieces, sales on credit, delivery, waybills and stock. No QR, no kitchen.', 'Оптовая торговля продуктами: кг и штуки, продажа в долг, доставка, накладные и остатки. Без QR и кухни.', 'Oziq-ovqat ulgurji savdosi: kg va dona, qarzga sotish, yetkazish, yuk xati va qoldiq. QR va oshxona yo‘q.', 'Азык-түлүк дүң соодасы: кг жана даана, карызга сатуу, жеткирүү, накладной жана калдык. QR жана ашкана жок.'],
			'bt:shop' => ['Дүкен', 'Shop', 'Магазин', 'Do‘kon', 'Дүкөн'],
			'bt:shop d' => ['Бөлшек сауда: штрихкод, склад пен қалдық, приемка, қайтару, қарызға сату, кг мен дана. Зал, кухня, QR, жеткізу жоқ.', 'Retail: barcodes, warehouse and stock, receiving, returns, sales on credit, kg and pieces. No hall, kitchen, QR or delivery.', 'Розница: штрихкоды, склад и остатки, приёмка, возвраты, продажа в долг, кг и штуки. Без зала, кухни, QR и доставки.', 'Chakana savdo: shtrix-kod, ombor va qoldiq, qabul, qaytarish, qarzga sotish, kg va dona. Zal, oshxona, QR va yetkazish yo‘q.', 'Чекене соода: штрих-код, кампа жана калдык, кабыл алуу, кайтаруу, карызга сатуу, кг жана даана. Зал, ашкана, QR жана жеткирүү жок.'],
		];
	}
}

function bt_has($f) { return bt::has($f); }

// 2026-12-08 (Duken): URL бөлімі => мүмкіндік. Бизнес түрінде өшік болса бет ашылмайды (код орнында, тек жасырылады).
function bt_path_feat($path) {
	$map = ['/orders/kitchen/' => 'kitchen', '/orders/dist/' => 'dist', '/delivery/' => 'delivery', '/qr/' => 'qr', '/tables/' => 'tables', '/hall/' => 'tables',
		'/call/' => 'order_number_call', '/products/raw/' => 'recipes', '/products/cost/' => 'recipes', '/products/cost2/' => 'recipes', '/products/comp/' => 'recipes',
		'/products/tpl/' => 'recipes', '/products/stop/' => 'stop_list', '/products/import/' => 'menu_ai', '/rnp/' => 'rnp'];
	$path = '/'.ltrim(str_replace('\\', '/', (string)$path), '/');
	foreach ($map as $p => $f) if (strpos($path, $p) === 0) return $f;
	return '';
}
function bt_off_page() {
	$self = basename((string)@$_SERVER['SCRIPT_NAME']);
	http_response_code(403);
	if (!empty($_POST) || preg_match('~(^|_)get\.php$~', $self)) exit('none');
	exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.htmlspecialchars(bt::w('bt:Off for type'), ENT_QUOTES).'</title></head>'
		.'<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f7f8f6;font-family:Nunito,system-ui,sans-serif;color:#1c1f1d">'
		.'<div style="max-width:420px;margin:16px;padding:28px;background:#fff;border:1px solid #e6e8e4;border-radius:16px;text-align:center">'
		.'<div style="font-size:18px;font-weight:700;margin-bottom:8px">'.htmlspecialchars(bt::w('bt:Off for type'), ENT_QUOTES).'</div>'
		.'<div style="font-size:14px;color:#767c78;margin-bottom:18px">'.htmlspecialchars(bt::name(bt::$type).' · '.bt::w('bt:Change type'), ENT_QUOTES).'</div>'
		.'<a href="/" style="color:#08794b;font-weight:600">'.htmlspecialchars(class_exists('t', false) ? t::w('Home', 'Басты бет') : 'OK', ENT_QUOTES).'</a></div></body></html>');
}

}
