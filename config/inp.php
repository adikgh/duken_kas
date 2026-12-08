<?
	// Сан мәндерін серверде тексеру (касса мен админде бірдей файл). Әріп не басқа таңба болса — null (қате), «12а3» → 123 болып кетпейді.
	// Бос орын, ₸ және мыңдық бөлгіш рұқсат; бөлшек «,» не «.».
	if (!class_exists('inp')) {
		class inp {
			private static function s($v) { return str_replace([' ', "\xc2\xa0", '₸'], '', trim((string)$v)); }
			// бүтін сан (сома, дана): 0..max, әйтпесе null
			public static function int($v, $max = 100000000) { $v = self::s($v); if ($v === '' || !ctype_digit($v) || strlen($v) > 12) return null; $n = (int)$v; return $n > $max ? null : $n; }
			// бөлшек сан (кг, %, баға): ең көбі $dp таңба, 0..max, әйтпесе null
			public static function dec($v, $dp = 2, $max = 100000000) { $v = str_replace(',', '.', self::s($v)); if (!preg_match('/^\d{1,12}(\.\d{1,'.(int)$dp.'})?$/', $v)) return null; $n = (float)$v; return $n > $max ? null : $n; }
			// PIN: дәл 4 сан
			public static function pin($v) { $v = trim((string)$v); return preg_match('/^\d{4}$/', $v) ? $v : null; }
		}
	}
