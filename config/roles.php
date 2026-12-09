<?
	// Лауазымдардың тұрақты рұқсаттары (2026-12-09). Базада кесте жоқ: баптауға болмайды, лауазымның өзімен бірге келеді.
	// Бұл файл adm.duken.c/config/roles.php және pos.duken.c/config/roles.php-те БІРДЕЙ (cmp). Өзгерткенде екеуін де жаңартыңыз.
	// kassa — кассаға кіре ала ма, reports — админдегі есептер мен клиенттер.
	// Белгісіз лауазым (не лауазымсыз) — ештеңеге рұқсат жоқ.
	class roles {
		const FLAGS = ['sell', 'discount', 'price', 'delete', 'return', 'cash_out', 'z_report', 'debts', 'product_add'];
		// product_add (2026-12-09): кассадан жаңа тауар қосу — кассаға кіретін барлық лауазымға, PIN-сіз. Кассадан тауар ӨШІРУ рұқсаты жоқ (ондай әрекет те жоқ)
		// api/sync/staff.php `perm` кілттері (kassa-win оқиды, өзгертпеңіз)
		const SYNC = ['discount', 'price', 'delete', 'return', 'cash_out', 'z_report', 'product_add']; // product_add — жаңа кілт (қосымша)

		private static function all($v) { return array_fill_keys(self::FLAGS, $v); }

		public static function get($pid) {
			$pid = (int)$pid;
			$none = self::all(0) + ['kassa' => 0, 'reports' => 0];
			if (in_array($pid, [1, 2, 3, 4], true)) return self::all(1) + ['kassa' => 1, 'reports' => 1]; // Создатель, Директор, Басқарушы, Менеджер
			if ($pid === 5) return ['delete' => 0, 'price' => 0] + self::all(1) + ['kassa' => 1, 'reports' => 0]; // Кассир: өшіру, қолмен баға — тек менеджердің PIN-імен
			if ($pid === 7) return ['kassa' => 0, 'reports' => 1] + $none; // Маркетолог: кассаға кірмейді, тек админдегі есеп пен клиенттер
			return $none;
		}

		// Лауазымда рұқсат бар ма (flag: FLAGS, 'kassa' не 'reports')
		public static function has($pid, $flag) {
			$r = self::get($pid);
			return !empty($r[$flag]);
		}

		// Кассаға кіре алмайтын лауазымдар (SQL not in үшін): 7 Маркетолог
		public static function no_kassa() { return [7]; }

		// Бір жолдық түсіндірме (админде көрсетіледі)
		public static function summary($pid) {
			$r = self::get($pid);
			if (!$r['kassa']) return $r['reports'] ? t::w('k:Кассаға кірмейді. Админде тек есептер мен клиенттер.', 'Кассаға кірмейді. Админде тек есептер мен клиенттер.') : t::w('k:Рұқсат жоқ.', 'Рұқсат жоқ.');
			if ($r['delete'] && $r['price']) return t::w('k:Бәріне рұқсат: сату, жеңілдік, бағаны өзгерту, өшіру, қайтару, ақша алу, X/Z-есеп, қарыз, кассадан тауар қосу, админ.', 'Бәріне рұқсат: сату, жеңілдік, бағаны өзгерту, өшіру, қайтару, ақша алу, X/Z-есеп, қарыз, кассадан тауар қосу, админ.');
			return t::w('k:Сату, жеңілдік, қайтару, ақша салу/алу, X және Z-есеп, қарыз, кассадан тауар қосу. Төленген чекті өшіру мен бағаны қолме~aeae08', 'Сату, жеңілдік, қайтару, ақша салу/алу, X және Z-есеп, қарыз, кассадан тауар қосу. Төленген чекті өшіру мен бағаны қолмен өзгерту — тек Директор/Басқарушы/Менеджердің PIN-імен.');
		}
	}
