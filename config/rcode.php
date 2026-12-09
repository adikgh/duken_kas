<?php
	// Чек коды (2026-12-09, 032): тек сандар, 14 таңба — 9 ЖЖААКК КК СССС Б.
	// 9 — басы (таразы коды «2…» және 8/12/13 таңбалы тауар штрихкодымен шатаспайды); ЖЖААКК — жұмыс күні (06:00–06:00, onum::day);
	// КК — компаниядағы касса нөмірі 01..99 (веб-касса — точка бойынша company_branch.web_kassa_no, Windows касса — company_device.kassa_no);
	// СССС — сол кассаның сол күнгі реті 0001..9999; Б — Luhn бақылау саны. Қысқа түрі: «07-0042».
	// Windows касса кодты интернетсіз өзі береді (касса нөмірі login/staff/catalog жауабында), сервер push-та тексереді.
	// adm.duken.c/config/rcode.php мен pos.duken.c/config/rcode.php БІРДЕЙ.
	class rcode {
		// Luhn бақылау саны (13 цифрға)
		public static function luhn($d) {
			$s = 0; $n = strlen($d);
			for ($i = 0; $i < $n; $i++) { $x = (int)$d[$n - 1 - $i]; if ($i % 2 == 0) { $x *= 2; if ($x > 9) $x -= 9; } $s += $x; }
			return (10 - $s % 10) % 10;
		}
		public static function ok($c) {
			$c = (string)$c;
			return (bool)preg_match('/^9\d{13}$/', $c) && checkdate((int)substr($c, 3, 2), (int)substr($c, 5, 2), 2000 + (int)substr($c, 1, 2))
				&& (int)substr($c, 7, 2) > 0 && (int)substr($c, 9, 4) > 0 && self::luhn(substr($c, 0, 13)) === (int)$c[13];
		}
		public static function make($ymd, $k, $seq) { $d = '9'.$ymd.sprintf('%02d', $k).sprintf('%04d', $seq); return $d.self::luhn($d); }
		// Жұмыс күнінің ЖЖААКК-ы ($dt уақыты бойынша)
		public static function ymd($dt = null) { $t = $dt ? strtotime((string)$dt) : false; return date('ymd', ($t ?: time()) - 6 * 3600); } // onum::day-пен бірдей
		public static function short($c) { return self::ok($c) ? substr($c, 7, 2).'-'.substr($c, 9, 4) : ''; }
		public static function kassa($c) { return (int)substr((string)$c, 7, 2); }

		// Компанияда бос касса нөмірі (веб-кассалар мен құрылғылар бір қатарда)
		private static function free_no($cmp) {
			$used = [];
			foreach (stk::all("select web_kassa_no n from company_branch where company_id = ? and web_kassa_no is not null union all select kassa_no from company_device where company_id = ? and kassa_no is not null", [(int)$cmp, (int)$cmp]) as $r) $used[(int)$r['n']] = 1;
			for ($i = 1; $i <= 99; $i++) if (!isset($used[$i])) return $i;
			return 0;
		}
		// Веб-касса нөмірі (точка бойынша, жоқ болса беріледі)
		public static function web_no($cmp, $branch) {
			$r = stk::row("select web_kassa_no n from company_branch where id = ? and company_id = ?", [(int)$branch, (int)$cmp]);
			if (!$r) return 0;
			if ($r['n'] !== null) return (int)$r['n'];
			$n = self::free_no($cmp);
			if ($n) stk::q("update company_branch set web_kassa_no = ? where id = ? and web_kassa_no is null", [$n, (int)$branch]);
			return (int)stk::row("select web_kassa_no n from company_branch where id = ?", [(int)$branch])['n'];
		}
		// Windows касса нөмірі (құрылғы бойынша)
		public static function dev_no($cmp, $did) {
			$r = stk::row("select kassa_no n from company_device where id = ? and company_id = ?", [(int)$did, (int)$cmp]);
			if (!$r) return 0;
			if ($r['n'] !== null) return (int)$r['n'];
			$n = self::free_no($cmp);
			if ($n) stk::q("update company_device set kassa_no = ? where id = ? and kassa_no is null", [$n, (int)$did]);
			return (int)stk::row("select kassa_no n from company_device where id = ?", [(int)$did])['n'];
		}
		// Келесі код: осы кассаның осы күнгі ең үлкен реті + 1 (onum құлпының ішінде шақырылады)
		public static function next($cmp, $k, $dt = null) {
			if (!$k) return null;
			$pre = '9'.self::ymd($dt).sprintf('%02d', $k);
			$r = stk::row("select max(substr(rcode, 10, 4)) m from retail_orders where company_id = ? and rcode like ?", [(int)$cmp, $pre.'%']);
			$seq = (int)@$r['m'] + 1;
			return $seq > 9999 ? null : self::make(substr($pre, 1, 6), $k, $seq);
		}
		// Код бойынша сатылым (осы компанияда)
		public static function find($cmp, $c) {
			if (!self::ok($c)) return null;
			return stk::row("select * from retail_orders where company_id = ? and rcode = ? limit 1", [(int)$cmp, (string)$c]);
		}
	}
