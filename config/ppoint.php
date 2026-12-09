<?
	// Оптом / Розница точкалары (2026-12-09, миграция 035).
	// company_branch.price_type: 0 = бөлшек (product.price), 1 = көтерме (product.opt_price, бос болса — бөлшек).
	// Кассир қай точкада жұмыс істейді: company_staff_branch (бірнеше болуы мүмкін); жолы жоқ болса — company_staff.branch_id,
	// ол да жоқ болса — компанияның барлық точкасы. 2+ точка болса, PIN-нен кейін /point/ бетінде таңдайды ($_SESSION['pt_br']).
	// Кассир баға түрін ауыстыра алмайды: точканың баға түрі бекітулі.
	class ppt {
		public static $on = false, $br = 0, $type = 0, $name = '', $list = [], $allowed = [];

		private static function has_col() {
			static $c = null;
			if ($c === null) $c = @mysqli_num_rows(db::query("SHOW COLUMNS FROM company_branch LIKE 'price_type'")) > 0
				&& @mysqli_num_rows(db::query("SHOW TABLES LIKE 'company_staff_branch'")) > 0;
			return $c;
		}

		// Компанияның точкалары: [id => ['name', 'type']]
		public static function branches($company) {
			$r = [];
			if (!self::has_col()) return $r;
			$q = db::query("select id, name, price_type from company_branch where company_id = '".(int)$company."' order by number asc, id asc");
			while ($q && $b = mysqli_fetch_assoc($q)) $r[(int)$b['id']] = ['name' => (string)$b['name'], 'type' => (int)$b['price_type']];
			return $r;
		}

		// Кассирге рұқсат етілген точкалар (id тізімі)
		public static function allowed($company, $staff, $list) {
			$ids = [];
			$sid = (int)@$staff['id'];
			if ($sid) {
				$q = db::query("select branch_id from company_staff_branch where staff_id = '$sid'");
				while ($q && $r = mysqli_fetch_assoc($q)) if (isset($list[(int)$r['branch_id']])) $ids[] = (int)$r['branch_id'];
			}
			if (!$ids && (int)@$staff['branch_id'] && isset($list[(int)$staff['branch_id']])) $ids = [(int)$staff['branch_id']];
			if (!$ids) $ids = array_keys($list);
			return $ids;
		}

		// core.php: точкасы 2+ компанияда іске қосылады. Таңдалмаған болса $br = 0 (касса /point/ бетіне жібереді)
		public static function load($company, $staff) {
			self::$list = self::branches($company);
			if (count(self::$list) < 2) return;
			self::$on = true;
			self::$allowed = self::allowed($company, $staff, self::$list);
			$sel = (int)@$_SESSION['pt_br'];
			if (count(self::$allowed) == 1) $sel = self::$allowed[0];
			if ($sel && in_array($sel, self::$allowed)) self::set($sel);
		}
		public static function set($bid) {
			self::$br = (int)$bid;
			self::$type = (int)self::$list[$bid]['type'];
			self::$name = self::$list[$bid]['name'];
			$_SESSION['pt_br'] = self::$br;
		}
		public static function need_pick() { return self::$on && !self::$br; }

		// Себеттің (тапсырыстың) точкасы бойынша баға: тағамы бар себет кейін басқа точкаға ауысса да, өз точкасының бағасымен қалады.
		// $o — retail_orders жолы не id. Точкасы тізімде болмаса, кассирдің точкасы қалады.
		public static function use_order($o) {
			if (!self::$on) return;
			if (!is_array($o)) $o = mysqli_fetch_assoc(db::query("select branch_id from retail_orders where id = '".(int)$o."' limit 1"));
			$b = (int)@$o['branch_id'];
			if ($b && isset(self::$list[$b])) { self::$type = (int)self::$list[$b]['type']; self::$name = self::$list[$b]['name']; }
		}
		// Тауар жолдарындағы бағаны точканың бағасына ауыстырады (көрсету үшін)
		public static function fix(&$p) {
			if (self::$on && self::$type == 1 && $p) $p['price'] = self::price($p);
		}

		// Тауардың осы точкадағы бағасы. $fb = true болса, көтерме баға бос болып, бөлшек алынды
		public static function price($p, &$fb = null) {
			$fb = false;
			$retail = (int)@$p['price'];
			if (!self::$on || self::$type != 1) return $retail;
			$opt = @$p['opt_price'];
			if ($opt === null || $opt === '' || (int)$opt <= 0) { $fb = true; return $retail; }
			return (int)$opt;
		}
		public static function type_name($t) {
			return (int)$t == 1 ? t::w('Wholesale', 'Көтерме') : t::w('Retail', 'Бөлшек');
		}
	}
