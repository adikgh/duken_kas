<?php

// Аудармаларды базаға өзі салады: config/words/<нұсқа>.json = { кілт: { kz, ru, en, uz, ky } }.
// Әр файл бір рет жүреді (белгі: site_word-та 'w:_<нұсқа>' kz жолы). Тек қосады:
// жоқ жолды жазады, бос жолды толтырады, бар аударманы өзгертпейді. Лайвқа Git Pull жеткілікті.
class words_seed {

	// ең соңғы файлдың нұсқасы: жаңа json қосқанда осыны да өзгертіңіз
	const VER = '035';

	public static function run($kz) {
		$files = glob(__DIR__.'/words/*.json');
		if (!$files) return;
		foreach ($files as $f) {
			$mark = 'w:_'.basename($f, '.json');
			if (isset($kz[$mark])) continue;
			$d = json_decode((string)file_get_contents($f), true);
			if (!is_array($d)) continue;
			$vals = [];
			foreach ($d as $name => $tr) {
				if (!is_array($tr)) continue;
				foreach (['kz', 'ru', 'en', 'uz', 'ky'] as $l) {
					$t = trim((string)@$tr[$l]);
					if ($t === '') continue;
					$vals[] = "('".self::e($name)."', '$l', '".self::e($t)."')";
				}
			}
			// қате болса бет құламайды: келесі ашылуда қайта көреді
			try {
				$ok = true;
				foreach (array_chunk($vals, 100) as $ch) {
					$ok = db::query("INSERT INTO `site_word` (`name`, `lang`, `txt`) VALUES ".implode(', ', $ch)
						." ON DUPLICATE KEY UPDATE `txt` = IF(`txt` = '' OR `txt` IS NULL, VALUES(`txt`), `txt`)") && $ok;
				}
				if ($ok) db::query("INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('".self::e($mark)."', 'kz', '1')");
			} catch (Throwable $e) {
				error_log('words_seed '.$mark.': '.$e->getMessage());
			}
		}
	}

	private static function e($s) {
		return mysqli_real_escape_string(db::$connect, $s);
	}

}
