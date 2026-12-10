<?php
	// Windows касса архивтері (BerikDuken-x.y.z.zip) қай папкада: api/sync/app.php (автожаңарту) үшін. 2026-12-09.
	// Әдепкі: adm.duken.c/kassa/app/dist (серверде — adm-ның poswin::latest() осы папканы оқиды) және жергілікті kassa-win/installer/out.
	// Серверде папкалар басқа жерде болса: config/appdist.local.php жасап, папкалар тізімін қайтарыңыз:
	//   <?php return ['/home/site/adm.duken.c/kassa/app/dist'];
	// Жаңа нұсқа шығару = zip-ті сол папкаға салу. Қасында BerikDuken-x.y.z.txt болса — «notes».

	class appdist {
		const RX = '/^\d{1,4}\.\d{1,4}\.\d{1,4}$/'; // тек осы үлгі: файл аты тек осыдан құралады (жол бойымен шығу жоқ)

		public static function dirs() {
			$l = __DIR__.'/appdist.local.php';
			if (is_file($l)) { $d = require $l; if (is_array($d) && $d) return $d; }
			return [__DIR__.'/../../adm.duken.c/kassa/app/dist', __DIR__.'/../../kassa-win/installer/out'];
		}

		// Нақты нұсқаның zip-і: толық жол не null
		public static function file($ver) {
			if (!is_string($ver) || !preg_match(self::RX, $ver)) return null;
			foreach (self::dirs() as $d) {
				$f = rtrim($d, '/\\').'/BerikDuken-'.$ver.'.zip';
				if (is_file($f)) return $f;
			}
			return null;
		}

		// Ең жаңа нұсқа: ['ver', 'file', 'size'] не null. Нұсқа сан бойынша салыстырылады (0.6.10 > 0.6.9)
		public static function latest() {
			// Касса жаңартуды сұрағанда adm GitHub-тағы соңғы релизді өзі тартады (10 минутта бір рет, жауаптан кейін)
			$pw = rtrim(self::dirs()[0], '/').'/../../../config/poswin.php';
			if (is_file($pw)) { require_once $pw; if (method_exists('poswin', 'auto')) poswin::auto(); }
			$best = null;
			foreach (self::dirs() as $d)
				foreach ((array)@glob(rtrim($d, '/\\').'/BerikDuken-*.zip') as $f) {
					if (!preg_match('~BerikDuken-(\d{1,4}\.\d{1,4}\.\d{1,4})\.zip$~', $f, $m)) continue;
					if (!$best || version_compare($m[1], $best['ver'], '>')) $best = ['ver' => $m[1], 'file' => $f, 'size' => (int)filesize($f)];
				}
			return $best;
		}

		// sha256 (hex): <zip>.sha256 кэші, zip одан жаңа болса қайта есептеледі
		public static function sha($f) {
			// кэш zip қасында; kassa-win/ (жергілікті жинау папкасы) ішіне жазбаймыз — temp-ке
			$c = strpos(strtr($f, chr(92), '/'), '/kassa-win/') !== false ? sys_get_temp_dir().'/berik_app_'.md5($f).'.sha256' : $f.'.sha256';
			if (is_file($c) && filemtime($c) >= filemtime($f)) { $h = trim((string)file_get_contents($c)); if (preg_match('/^[a-f0-9]{64}$/', $h)) return $h; }
			$h = hash_file('sha256', $f);
			@file_put_contents($c, $h);
			return $h;
		}

		public static function notes($f) {
			$t = substr($f, 0, -4).'.txt';
			return is_file($t) ? mb_substr(trim((string)file_get_contents($t)), 0, 2000) : null;
		}
	}
