<?
	// Касса рұқсаттары (2026-12-09): company_staff_perm (компания + лауазым). Жол жоқ болса — рұқсат бар (api/sync/staff.php сияқты).
	// Рұқсаты жоқ кассир үшін рұқсаты бар қызметкердің PIN-і (company_staff.code) серверде тексеріледі, қатесі шектеледі.
	class perm {
		const FLAGS = ['discount', 'price', 'delete', 'return', 'cash_out', 'z_report'];
		const FAIL_MAX = 5, FAIL_MIN = 10; // 10 минутта 5 қате

		private static function tbl($t) { return (bool)@mysqli_num_rows(db::query("SHOW TABLES LIKE '$t'")); }

		// Лауазымның рұқсаты (жол жоқ не кесте жоқ — 1)
		public static function pos_has($company, $pos_id, $flag) {
			if (!in_array($flag, self::FLAGS, true) || !self::tbl('company_staff_perm') || $pos_id === null) return true;
			$r = stk::row("select `$flag` f from company_staff_perm where company_id = ? and position_id = ?", [(int)$company, (int)$pos_id]);
			return !$r || (int)$r['f'] === 1;
		}

		// Кірген қызметкердің рұқсаты
		public static function has($company, $user_id, $flag) {
			$s = stk::row("select positions_id from company_staff where company_id = ? and user_id = ? and archive = 0 order by id limit 1", [(int)$company, (int)$user_id]);
			if (!$s) return false;
			return self::pos_has($company, $s['positions_id'] === null ? null : (int)$s['positions_id'], $flag);
		}

		// Қате PIN шегі асты ма
		public static function locked($company, $user_id) {
			if (!self::tbl('pos_pin_fail')) return false;
			$r = stk::row("select count(*) c from pos_pin_fail where company_id = ? and user_id = ? and ins_dt > ?", [(int)$company, (int)$user_id, date('Y-m-d H:i:s', time() - self::FAIL_MIN * 60)]);
			return (int)@$r['c'] >= self::FAIL_MAX;
		}

		// PIN тексеру: дұрыс болса ['user_id', 'name'], әйтпесе 'pin_bad' | 'pin_lock'
		public static function pin($company, $user_id, $pin, $flag) {
			if (self::locked($company, $user_id)) return 'pin_lock';
			$pin = preg_replace('/\D/', '', (string)$pin);
			if ($pin !== '' && strlen($pin) <= 6 && (int)$pin > 0)
				foreach (stk::all("select s.user_id, s.positions_id, u.name, u.surname from company_staff s left join user u on u.id = s.user_id
					where s.company_id = ? and s.code = ? and s.archive = 0 order by s.id", [(int)$company, (int)$pin]) as $s)
					if (self::pos_has($company, $s['positions_id'] === null ? null : (int)$s['positions_id'], $flag))
						return ['user_id' => (int)$s['user_id'], 'name' => trim($s['name'].' '.$s['surname'])];
			if (self::tbl('pos_pin_fail')) stk::q("insert into pos_pin_fail (company_id, user_id, ip, ins_dt) values (?, ?, ?, ?)", [(int)$company, (int)$user_id, substr((string)@$_SERVER['REMOTE_ADDR'], 0, 45), date('Y-m-d H:i:s')]);
			return self::locked($company, $user_id) ? 'pin_lock' : 'pin_bad';
		}

		// Әрекетке рұқсат: өзінде бар болса true, PIN арқылы болса ['user_id','name'], болмаса 'perm' | 'pin_bad' | 'pin_lock'
		public static function check($company, $user_id, $flag, $pin) {
			if (self::has($company, $user_id, $flag)) return true;
			if ((string)$pin === '') return 'perm';
			return self::pin($company, $user_id, $pin, $flag);
		}
	}
