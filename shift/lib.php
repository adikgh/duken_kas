<?
	// Смена: ашу (бастапқы ақша), ақша енгізу/алу, кассадағы ақша есебі.
	// Кестелер: adm.duken.c/sql/duken/005_shift_cash.sql. Бағандар/кесте жоқ болса (ескі база, офлайн касса) shl::ok() = false
	// де, барлығы бұрынғыдай (смена жасырын: соңғы жабудан «Сменді жабу»-ға дейін) жұмыс істейді.
	require_once __DIR__.'/calc.php';

	class shl {
		const CATS = ['Инкассация', 'Шығын', 'Жалақы', 'Басқа'];
		// Санат базада қазақша сақталады (CATS), экранда — интерфейс тілімен
		public static function cat_name($c) { $k = ['Инкассация' => 'Cash category: collection', 'Шығын' => 'Cash category: expense', 'Жалақы' => 'Cash category: salary', 'Басқа' => 'Cash category: other']; return isset($k[$c]) ? t::w($k[$c], $c) : $c; }
		const DENOMS = [20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50, 20, 10, 5, 2, 1];

		private static $ok = null;

		public static function ok() {
			if (self::$ok === null) {
				try {
					self::$ok = mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_shifts` LIKE 'status'")) > 0
						&& mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_shifts` LIKE 'company_id'")) > 0
						&& mysqli_num_rows(db::query("SHOW TABLES LIKE 'retail_shift_cash'")) > 0;
				} catch (Throwable $e) { self::$ok = false; }
			}
			return self::$ok;
		}

		public static function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
		public static function money($n) { return number_format((int)$n, 0, '', ' ').' ₸'; }
		public static function signed($n) { $n = (int)$n; return ($n > 0 ? '+' : ($n < 0 ? '−' : '')).number_format(abs($n), 0, '', ' ').' ₸'; }

		// CSRF (сессияда): беттегі data-csrf → POST csrf
		public static function csrf() {
			if (empty($_SESSION['sh_csrf'])) $_SESSION['sh_csrf'] = bin2hex(random_bytes(16));
			return $_SESSION['sh_csrf'];
		}
		public static function csrf_ok() { return !empty($_SESSION['sh_csrf']) && hash_equals($_SESSION['sh_csrf'], (string)@$_POST['csrf']); }

		// Осы кассирдің осы точкадағы ашық сменасы
		public static function cur($company, $branch, $user) {
			if (!self::ok()) return null;
			return stk::row("select * from retail_shifts where company_id = ? and branch_id = ? and user_id = ? and status = 'open' order by id desc limit 1", [(int)$company, (int)$branch, (int)$user]);
		}

		// Әдепкі бастапқы ақша: соңғы жабылған сменада санап тапсырылған (кассада қалған) сома
		public static function default_open($company, $branch) {
			$r = stk::row("select counted_cash from retail_shifts where company_id = ? and branch_id = ? and status = 'closed' and counted_cash is not null order by close_dt desc, id desc limit 1", [(int)$company, (int)$branch]);
			return (int)@$r['counted_cash'];
		}

		// Енгізу/алу жолдары және қосындылары
		public static function moves($shift_id) {
			return stk::all("select * from retail_shift_cash where shift_id = ? order by id", [(int)$shift_id]);
		}
		public static function sums($shift_id) {
			$r = stk::row("select ifnull(sum(case when type = 'in' then amount end), 0) i, ifnull(sum(case when type = 'out' then amount end), 0) o from retail_shift_cash where shift_id = ?", [(int)$shift_id]);
			return ['in' => (int)$r['i'], 'out' => (int)$r['o']];
		}

		// QR / аударыммен қайтарылғаны (кассадан шықпайды, тек көрсетіледі): Z-есепте сақталмаған, құжаттардан қайта есептеледі (shift_calc-тағы сұраныс)
		public static function ret_other($sh, $end) {
			$r = ['ret_qr' => 0, 'ret_transfer' => 0];
			if (mysqli_num_rows(db::query("SHOW TABLES LIKE 'retail_return'")) < 1) return $r;
			foreach (stk::all("select method, sum(refund_sum) a from retail_return where company_id = ? and branch_id = ? and user_id = ? and ins_dt >= ? and ins_dt <= ? and method in ('qr', 'transfer') group by method",
				[(int)$sh['company_id'], (int)$sh['branch_id'], (int)$sh['user_id'], $sh['ins_dt'], $end]) as $x) $r['ret_'.$x['method']] = (int)$x['a'];
			return $r;
		}

		// Смена есебі: сатылым (shift_calc) + бастапқы ақша + енгізу/алу → кассада болуы тиіс қолма-қол
		// $end — ашық смена үшін қазір, жабылғанда жабу уақыты
		public static function snap($sh, $end) {
			$s = shift_calc($sh['company_id'], $sh['branch_id'], $sh['user_id'], $sh['ins_dt'], $end);
			$m = self::sums($sh['id']);
			$s['opening'] = (int)$sh['opening_cash'];
			$s['in'] = $m['in']; $s['out'] = $m['out'];
			$s['expected'] = $s['opening'] + $s['cash'] - $s['cash_ret'] + $m['in'] - $m['out'];
			return $s;
		}
	}
