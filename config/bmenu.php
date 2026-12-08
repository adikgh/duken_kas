<?
	// Точка бойынша бөлек мәзір (company.branch_menu = 1, 2026-12-05). Мысалы біріктірілген екі бренд: әр точканың өз тағамы мен бағасы.
	// product.branch_id / product_catalog.branch_id: NULL = барлық точка, N = тек сол точка.
	// Точка: оператордың company_staff.branch_id-і (бекітулі, ауыстырмайды); точкасы жоқ адам (иесі, директор) кассаның
	// үстінен таңдайды — ?mb=id, cookie pos_mb-да есте қалады. Жаңа тапсырыс сол точкамен сақталады.
	class bmenu {
		public static $on = false, $br = 0, $lock = false, $list = [];

		public static function load($company, $user_right, $user_id) {
			$company = (int)$company;
			$q = db::query("SHOW COLUMNS FROM company LIKE 'branch_menu'");
			if (!$q || !mysqli_num_rows($q)) return;
			$c = mysqli_fetch_assoc(db::query("select branch_menu from company where id = '$company'"));
			if (!$c || !(int)$c['branch_menu']) return;
			$q = db::query("select id, name from company_branch where company_id = '$company' order by number asc, id asc");
			while ($q && $r = mysqli_fetch_assoc($q)) self::$list[(int)$r['id']] = $r['name'];
			if (!self::$list) return;
			self::$on = true;
			$own = (int)@$user_right['branch_id'];
			if ($own && isset(self::$list[$own])) { self::$br = $own; self::$lock = true; return; }
			// ауыстыру: ?mb=id → cookie (жаңа касса қай точкамен ашылатыны). Ашық себеттердің точкасын мұнда өзгертпейміз:
			// бір тапсырыс = бір точка (2026-12-05). Себеттің точкасын тек cashbox/index.php ауыстырады — себет бос болса ғана.
			if (isset($_GET['mb']) && isset(self::$list[(int)$_GET['mb']])) {
				self::remember((int)$_GET['mb']);
				unset($_SESSION['catalog_id']);
			}
			$ck = (int)@$_COOKIE['pos_mb'];
			self::$br = isset(self::$list[$ck]) ? $ck : (int)key(self::$list);
		}
		public static function remember($mb) {
			if (!isset($_COOKIE['pos_mb']) || (int)$_COOKIE['pos_mb'] != $mb) setcookie('pos_mb', (string)$mb, time() + 3600 * 24 * 365, '/');
			$_COOKIE['pos_mb'] = $mb;
		}

		// Бір тапсырыс = бір точка: тапсырыстағы тағамдардың точкалары (product.branch_id, NULL — барлық точка, есептелмейді)
		public static function order_branches($oid) {
			static $col = null;
			if ($col === null) $col = @mysqli_num_rows(db::query("SHOW COLUMNS FROM product LIKE 'branch_id'")) > 0;
			$list = [];
			if (!$col) return $list;
			$q = db::query("select distinct p.branch_id from retail_orders_products op join product p on p.id = op.product_id where op.order_id = '".(int)$oid."' and p.branch_id is not null");
			while ($q && $r = mysqli_fetch_assoc($q)) $list[] = (int)$r['branch_id'];
			return $list;
		}
		// Тағамның точкасы (0 = барлық точка не баған жоқ)
		public static function product_branch($pid) {
			if (!@mysqli_num_rows(db::query("SHOW COLUMNS FROM product LIKE 'branch_id'"))) return 0;
			return (int)@mysqli_fetch_assoc(db::query("select branch_id from product where id = '".(int)$pid."' limit 1"))['branch_id'];
		}
		// Себетке тағам қосуға бола ма: тағамның точкасы тапсырыстың точкасымен бірдей болуы керек.
		// Себетте точкаға байланған тағам жоқ болса, тапсырыс тағамның точкасына көшеді (араласу мүмкін емес). '' = болады, 'branch' = болмайды.
		public static function guard_add($oid, $pid) {
			$pb = self::product_branch($pid);
			if (!$pb) return '';
			$o = mysqli_fetch_assoc(db::query("select branch_id from retail_orders where id = '".(int)$oid."' limit 1"));
			if (!$o || (int)$o['branch_id'] == $pb) return '';
			$has = self::order_branches($oid);
			if (!$has) { // точкаға байланған тағам әлі жоқ
				db::query("update retail_orders set branch_id = '$pb' where id = '".(int)$oid."' and paid = 0");
				return mysqli_affected_rows(db::$connect) > 0 ? '' : 'branch';
			}
			return 'branch';
		}

		// Санат реті (2026-12-05): әр точканың өз реті — алдымен точканың өз санаттары, соңынан «Барлық точка» (NULL) санаттары
		public static function cat_order() {
			return self::$on ? "branch_id is null asc, number asc, id asc" : "number asc";
		}
		// SQL сүзгі: " and (p.branch_id is null or p.branch_id = N)"
		public static function sql($a = '') {
			if (!self::$on) return '';
			return " and ({$a}branch_id is null or {$a}branch_id = '".(int)self::$br."')";
		}
	}
