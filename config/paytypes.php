<?
	// Төлем түрлері (2026-12-09, иесі): Перевод, Kaspi QR, Карта, Қолма-қол, Аралас (+ Қарызға, компанияда қосулы болса).
	// transfer / pay_transfer = КАРТА (Berik-тен келген атау, ескі кассалар үшін өзгермейді). bank / pay_bank = Перевод (036).
	// Бұл файл adm.duken.c/config/paytypes.php-пен БІРДЕЙ. Келісім: API_payments.md.
	class paytp {
		// Сомасы бөлек бағанда жазылатын түрлер: [код => баған]
		const COLS = ['bank' => 'pay_bank', 'qr' => 'pay_qr', 'transfer' => 'pay_transfer', 'cash' => 'pay_cash'];
		const ORDER = ['bank', 'qr', 'transfer', 'cash', 'mixed'];
		const ALL = ['bank', 'qr', 'transfer', 'cash', 'mixed', 'debt', 'unpaid'];

		// pay_bank бағаны бар ма (036 миграциясы)
		public static function bank_ok() {
			static $c = null;
			if ($c === null) $c = @mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'pay_bank'")) > 0;
			return $c;
		}
		// Компанияда «Қарызға сату» қосулы ма. debt_on бағаны жоқ (ескі база) — қосулы деп саналады
		// Қарыз барлық жерден алынды (иесі, 2026-12-09): әрқашан false. Деректер (debt_sum, client_debt_pay) базада қалады
		public static function debt_on($company) {
			return false;
			static $m = [];
			$company = (int)$company;
			if (isset($m[$company])) return $m[$company];
			if (!@mysqli_num_rows(db::query("SHOW COLUMNS FROM `company` LIKE 'debt_on'"))) return $m[$company] = true;
			$r = mysqli_fetch_assoc(db::query("select debt_on from company where id = '$company'"));
			return $m[$company] = $r ? (int)$r['debt_on'] === 1 : false;
		}
		// Админде өшірілген түрлер (company.pay_off, 036): bank,qr,transfer,cash,mixed ішінен үтірмен. Бос — бәрі қосулы
		public static function off($company) {
			static $m = [];
			$company = (int)$company;
			if (isset($m[$company])) return $m[$company];
			if (!@mysqli_num_rows(db::query("SHOW COLUMNS FROM `company` LIKE 'pay_off'"))) return $m[$company] = [];
			$r = mysqli_fetch_assoc(db::query("select pay_off from company where id = '$company'"));
			return $m[$company] = array_values(array_intersect(self::ORDER, array_map('trim', explode(',', (string)@$r['pay_off']))));
		}
		// Точка баптауы (company_branch.pay_types / pay_default, админдегі точка карточкасы): [түрлер|null, әдепкі|'']
		private static function br($branch) {
			static $m = [];
			$branch = (int)$branch;
			if (!$branch) return [null, ''];
			if (isset($m[$branch])) return $m[$branch];
			$c = [];
			foreach (['pay_types', 'pay_default'] as $x) $c[$x] = @mysqli_num_rows(db::query("SHOW COLUMNS FROM `company_branch` LIKE '$x'")) > 0;
			if (!$c['pay_types']) return $m[$branch] = [null, ''];
			$r = mysqli_fetch_assoc(db::query("select pay_types".($c['pay_default'] ? ', pay_default' : '')." from company_branch where id = '$branch'"));
			$fix = function ($k) { return trim($k) === 'mix' ? 'mixed' : trim($k); };
			$t = trim((string)@$r['pay_types']);
			return $m[$branch] = [$t === '' ? null : array_map($fix, explode(',', $t)), $fix((string)@$r['pay_default'])];
		}
		// Кассадағы батырмалар реті (API: company.pay_types): тек қосулылары. Аралас — кемі 2 негізгі түр қосулы болса.
		// $branch берілсе — точкада белгіленгендері ғана (компанияда өшірілген түр точкада қосылмайды)
		public static function list($company, $branch = 0) {
			$off = self::off($company);
			if (!self::bank_ok()) $off[] = 'bank';
			$l = array_values(array_diff(self::ORDER, $off));
			[$bt] = self::br($branch);
			if ($bt !== null && array_intersect($l, $bt)) $l = array_values(array_intersect($l, $bt));
			if (count(array_diff($l, ['mixed'])) < 2) $l = array_values(array_diff($l, ['mixed']));
			if (self::debt_on($company)) $l[] = 'debt';
			return $l;
		}
		public static function on($company, $k) { return in_array($k, self::list($company), true); }
		// Әдепкі таңдалатын түр: точкада таңдалғаны → Қолма-қол → бірінші қосулысы
		public static function def($company, $branch = 0) {
			$l = array_values(array_diff(self::list($company, $branch), ['debt']));
			[, $bd] = self::br($branch);
			if ($bd !== '' && in_array($bd, $l, true)) return $bd;
			return in_array('cash', $l, true) ? 'cash' : ($l[0] ?? 'cash');
		}
		// Төлем бөліктері рұқсат па: әр > 0 бөліктің түрі қосулы, бірнеше бөлік болса — Аралас қосулы. Қате болса 'pay_off'
		public static function check($company, $parts, $debt = false) {
			$k = array_keys(array_filter($parts, function ($v) { return (int)$v > 0; }));
			foreach ($k as $x) if (!self::on($company, $x)) return 'pay_off';
			if (count($k) > 1 && !$debt && !self::on($company, 'mixed')) return 'pay_off';
			return '';
		}
		public static function name($k) {
			switch ($k) {
				case 'bank': return t::w('Bank transfer', 'Аударым');
				case 'qr': return 'Kaspi QR';
				case 'transfer': return t::w('Card', 'Карта');
				case 'cash': return t::w('Cash', 'Қолма-қол');
				case 'mixed': return t::w('Mixed', 'Аралас');
				case 'debt': return t::w('On credit', 'Қарызға');
				case 'unpaid': return t::w('Unpaid', 'Төленбеген');
			}
			return (string)$k;
		}
		public static function icon($k) {
			return ['bank' => 'fa-exchange', 'qr' => 'fa-qrcode', 'transfer' => 'fa-credit-card', 'cash' => 'fa-money-bill-wave', 'mixed' => 'fa-random', 'debt' => 'fa-hand-holding-usd'][$k] ?? 'fa-wallet';
		}
		// Бөліктерден төлем түрі: бір бөлік → сол түр, бірнеше → mixed, бос → cash
		public static function kind($parts) {
			$k = array_keys(array_filter($parts, function ($v) { return (int)$v > 0; }));
			return count($k) > 1 ? 'mixed' : ($k ? $k[0] : 'cash');
		}
	}
