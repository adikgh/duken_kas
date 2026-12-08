<?
// Үстелдер (2026-12-05). Бұл файл adm мен pos сайттарының config/ ішінде БІРДЕЙ (өзгертсең екеуіне де көшір).
// company_table: үстелдер (точка, аймақ, орын саны, архив). retail_orders.table_id + table_name: тапсырыс қай үстелде.
// tbl::ok() — кесте мен баған бар ма (офлайн кассада болмауы мүмкін). tbl::on($cid) — кассада үстел таңдау шығады ма:
// бизнес түрінде зал бар (bt_has('tables'), түр таңдалмаса — бар) және белсенді үстел бар.
// tbl::busy($cid) — ашық тапсырысы бар үстелдер (Кафе түрі, жабылмаған, соңғы 18 сағат).

if (!class_exists('tbl', false)) {

class tbl {
	const VER = 'tb:_v2';
	private static $ok = null;
	private static $seeded = false;

	private static function q($sql) { try { return db::query($sql); } catch (Throwable $e) { return false; } }

	public static function ok() {
		if (self::$ok === null) {
			$a = self::q("SHOW TABLES LIKE 'company_table'");
			$b = self::q("SHOW COLUMNS FROM `retail_orders` LIKE 'table_id'");
			self::$ok = $a && mysqli_num_rows($a) > 0 && $b && mysqli_num_rows($b) > 0;
		}
		return self::$ok;
	}

	// Бизнес түрінде зал бар ма (Кафе, Ресторан, Бургер, Пицца, Кейтеринг; түр таңдалмаса — бар)
	public static function type_ok() { return true; } // бизнес түріне қарамайды: «Залда» қосулы + table_mode = 1 болса жеткілікті

	// Үстелдер: точкасы бос (NULL) үстел барлық точкада көрінеді
	public static function all($cid, $branch = 0, $arh = false) {
		$r = [];
		if (!self::ok()) return $r;
		$cid = (int)$cid; $branch = (int)$branch;
		$w = "company_id = '$cid'".($arh ? '' : " and arh = 0").($branch ? " and (branch_id is null or branch_id = '$branch')" : '');
		$q = self::q("select * from company_table where $w order by arh, sort, cast(name as unsigned), name, id");
		while ($q && $x = mysqli_fetch_assoc($q)) $r[(int)$x['id']] = $x;
		return $r;
	}
	public static function get($cid, $id) {
		if (!self::ok() || !(int)$id) return null;
		$q = self::q("select * from company_table where id = '".(int)$id."' and company_id = '".(int)$cid."' limit 1");
		return $q ? mysqli_fetch_assoc($q) : null;
	}
	// Кассада үстел таңдау: «Залда» түрі қосулы, режимі «үстел нөмірімен» (company.table_mode = 1), түрге сай, үстел бар
	public static function on($cid, $branch = 0) {
		if (!self::ok() || !self::type_ok()) return false;
		$c = self::q("select * from company where id = '".(int)$cid."' limit 1");
		$c = $c ? mysqli_fetch_assoc($c) : null;
		if (!$c || !(int)@$c['coffee'] || !(int)@$c['table_mode']) return false;
		return count(self::all($cid, $branch)) > 0;
	}

	// Аймақ бойынша топтау: ['Зал' => [..], '' => [..]] (тізім реті сақталады)
	public static function zones($list) {
		$z = [];
		foreach ($list as $t) $z[trim((string)$t['zone'])][] = $t;
		return $z;
	}

	// Ашық тапсырысы бар үстелдер: [table_id => [id, number, total]]
	public static function busy($cid, $except = 0) {
		$r = [];
		if (!self::ok()) return $r;
		$q = self::q("select id, number, branch_id, total, table_id from retail_orders where company_id = '".(int)$cid."' and table_id is not null and order_type = 4 and paid = 1
			and (order_status is null or order_status not in (4, 5, 6, 10)) and ins_dt >= now() - interval 18 hour and id != '".(int)$except."' order by id desc");
		while ($q && $x = mysqli_fetch_assoc($q)) if (!isset($r[(int)$x['table_id']])) $r[(int)$x['table_id']] = $x;
		return $r;
	}

	// «Үстел 5» (тапсырыс жолынан)
	public static function label($o) {
		$n = trim((string)@$o['table_name']);
		return $n === '' ? '' : self::w('tb:Table').' '.$n;
	}

	// ---- сөздер ----
	public static function w($k) {
		$W = self::words();
		if (!self::$seeded) { self::$seeded = true; self::seed($W); }
		$def = isset($W[$k]) ? $W[$k][0] : $k;
		return class_exists('t', false) ? t::w($k, $def) : $def;
	}
	private static function seed($W) {
		$a = self::q("SHOW TABLES LIKE 'site_word'");
		if (!$a || !mysqli_num_rows($a)) return;
		$b = self::q("select id from site_word where name = '".self::VER."' and lang = 'kz'");
		if ($b && mysqli_num_rows($b)) return;
		$vals = []; $lg = ['kz', 'en', 'ru', 'uz', 'ky'];
		foreach ($W as $k => $tr) foreach ($lg as $i => $l) if (isset($tr[$i]) && $tr[$i] !== '')
			$vals[] = "('".mysqli_real_escape_string(db::$connect, $k)."', '$l', '".mysqli_real_escape_string(db::$connect, $tr[$i])."')";
		$vals[] = "('".self::VER."', 'kz', '1')";
		foreach (array_chunk($vals, 100) as $ch) self::q("INSERT IGNORE INTO site_word (`name`, `lang`, `txt`) VALUES ".implode(', ', $ch));
		if (class_exists('t', false) && property_exists('t', 'words')) t::$words = null;
	}

	// [kz, en, ru, uz, ky]
	public static function words() {
		return [
			'tb:Tables' => ['Үстелдер', 'Tables', 'Столы', 'Stollar', 'Үстөлдөр'],
			'tb:Table' => ['Үстел', 'Table', 'Стол', 'Stol', 'Үстөл'],
			'tb:No table' => ['Үстелсіз', 'No table', 'Без стола', 'Stolsiz', 'Үстөлсүз'],
			'tb:Choose table' => ['Үстелді таңдаңыз', 'Choose a table', 'Выберите стол', 'Stolni tanlang', 'Үстөлдү тандаңыз'],
			'tb:Busy' => ['Бос емес', 'Busy', 'Занят', 'Band', 'Бош эмес'],
			'tb:Free' => ['Бос', 'Free', 'Свободен', 'Bo‘sh', 'Бош'],
			'tb:Busy open' => ['{t} үстелде ашық тапсырыс бар (#{n}, {s} тг). Соны ашайын ба?', 'Table {t} has an open order (#{n}, {s} tg). Open it?', 'За столом {t} есть открытый заказ (#{n}, {s} тг). Открыть его?', '{t}-stolda ochiq buyurtma bor (#{n}, {s} tg). Uni ochaymi?', '{t} үстөлдө ачык буйрутма бар (#{n}, {s} тг). Аны ачайынбы?'],
			'tb:Add tables' => ['Үстел қосу', 'Add tables', 'Добавить столы', 'Stol qo‘shish', 'Үстөл кошуу'],
			'tb:From' => ['Нөмірінен', 'From no.', 'С номера', 'Raqamdan', 'Номерден'],
			'tb:To' => ['Нөміріне дейін', 'To no.', 'По номер', 'Raqamgacha', 'Номерге чейин'],
			'tb:Name' => ['Атауы', 'Name', 'Название', 'Nomi', 'Аталышы'],
			'tb:Zone' => ['Аймақ', 'Area', 'Зона', 'Hudud', 'Аймак'],
			'tb:Zone ph' => ['Мысалы: Зал, Терраса', 'E.g. Hall, Terrace', 'Например: Зал, Терраса', 'Masalan: Zal, Terrasa', 'Мисалы: Зал, Терраса'],
			'tb:Seats' => ['Орын', 'Seats', 'Мест', 'O‘rin', 'Орун'],
			'tb:Sort' => ['Реті', 'Order', 'Порядок', 'Tartibi', 'Ирети'],
			'tb:Branch' => ['Точка', 'Branch', 'Точка', 'Filial', 'Точка'],
			'tb:All branches' => ['Барлық точка', 'All branches', 'Все точки', 'Barcha filiallar', 'Бардык точка'],
			'tb:Archive' => ['Архивке', 'Archive', 'В архив', 'Arxivga', 'Архивге'],
			'tb:Restore' => ['Қайтару', 'Restore', 'Вернуть', 'Qaytarish', 'Кайтаруу'],
			'tb:Archived' => ['Архивтегі үстелдер', 'Archived tables', 'Столы в архиве', 'Arxivdagi stollar', 'Архивдеги үстөлдөр'],
			'tb:Save' => ['Сақтау', 'Save', 'Сохранить', 'Saqlash', 'Сактоо'],
			'tb:Saved' => ['Сақталды', 'Saved', 'Сохранено', 'Saqlandi', 'Сакталды'],
			'tb:Added' => ['Қосылды: {n}', 'Added: {n}', 'Добавлено: {n}', 'Qo‘shildi: {n}', 'Кошулду: {n}'],
			'tb:Exists' => ['Бұл атаулы үстел бар', 'A table with this name exists', 'Стол с таким названием уже есть', 'Bu nomli stol bor', 'Бул аталыштагы үстөл бар'],
			'tb:Bad range' => ['Нөмірлерді тексеріңіз: 1-ден 500-ге дейін, бір ретте 200-ден көп емес', 'Check the numbers: 1 to 500, at most 200 at once', 'Проверьте номера: от 1 до 500, не больше 200 за раз', 'Raqamlarni tekshiring: 1 dan 500 gacha, bir martada 200 dan ko‘p emas', 'Номерлерди текшериңиз: 1ден 500гө чейин, бир жолу 200дөн ашпайт'],
			'tb:note' => ['Кассада «Залда» түрі таңдалса, осы үстелдер шығады. Ашық тапсырысы бар үстел «бос емес» деп белгіленеді, басса сол тапсырыс ашылады.', 'When the dine-in type is chosen at the cashbox, these tables appear. A table with an open order is marked busy; tapping it opens that order.', 'При выборе типа «В зале» в кассе появляются эти столы. Стол с открытым заказом отмечен «занят», нажатие открывает этот заказ.', 'Kassada «Zalda» turi tanlansa, shu stollar chiqadi. Ochiq buyurtmali stol «band» deb belgilanadi, bosilsa o‘sha buyurtma ochiladi.', 'Кассада «Залда» түрү тандалса, ушул үстөлдөр чыгат. Ачык буйрутмасы бар үстөл «бош эмес» деп белгиленет, басса ошол буйрутма ачылат.'],
			'tb:Empty' => ['Үстел әлі жоқ. Мысалы 1-ден 10-ға дейін қосыңыз.', 'No tables yet. Add, for example, 1 to 10.', 'Столов пока нет. Добавьте, например, с 1 по 10.', 'Hali stol yo‘q. Masalan, 1 dan 10 gacha qo‘shing.', 'Үстөл азырынча жок. Мисалы, 1ден 10го чейин кошуңуз.'],
			'tb:Off for type' => ['Бұл бизнес түрінде зал жоқ, кассада үстел таңдалмайды.', 'This business type has no dine-in, tables are not chosen at the cashbox.', 'В этом типе бизнеса нет зала, столы в кассе не выбираются.', 'Bu biznes turida zal yo‘q, kassada stol tanlanmaydi.', 'Бул бизнес түрүндө зал жок, кассада үстөл тандалбайт.'],
			'tb:Hall off' => ['«Залда» тапсырыс түрі өшірулі. Үстелдер кассада көріну үшін оны «Тапсырыс түрлері» картасында қосыңыз.', 'The dine-in order type is off. Turn it on in Order types so tables appear at the cashbox.', 'Тип заказа «В зале» выключен. Включите его в «Типы заказов», чтобы столы появились в кассе.', '«Zalda» buyurtma turi o‘chirilgan. Stollar kassada chiqishi uchun uni «Buyurtma turlari»da yoqing.', '«Залда» буйрутма түрү өчүк. Үстөлдөр кассада чыгышы үчүн аны «Буйрутма түрлөрү» бөлүмүндө күйгүзүңүз.'],
			'tb:Print QR' => ['Үстелдердің QR кодтары', 'Table QR codes', 'QR-коды столов', 'Stollar QR kodlari', 'Үстөлдөрдүн QR коддору'],
			'tb:qr_note' => ['QR мәзір қосулы болса, әр үстелдің QR коды «QR мәзір» бетінде шығады: клиент сканерлесе, тапсырыс сол үстелге түседі.', 'If the QR menu is on, each table gets a QR code on the QR menu page: a scan sends the order to that table.', 'Если QR-меню включено, QR-код каждого стола есть на странице «QR-меню»: заказ после сканирования приходит на этот стол.', 'QR menyu yoqilgan bo‘lsa, har bir stolning QR kodi «QR menyu» sahifasida chiqadi: skanerlansa, buyurtma o‘sha stolga tushadi.', 'QR меню күйүк болсо, ар бир үстөлдүн QR коду «QR меню» барагында чыгат: сканерлесе, буйрутма ошол үстөлгө түшөт.'],
			'tb:Count' => ['{n} үстел', '{n} tables', 'Столов: {n}', '{n} ta stol', '{n} үстөл'],
			'tb:Manage' => ['Үстелдерді баптау', 'Manage tables', 'Настроить столы', 'Stollarni sozlash', 'Үстөлдөрдү жөндөө'],
			'tb:range_note' => ['Бірнеше үстелді бірден қосу. Бар нөмірлер қайталанбайды.', 'Add several tables at once. Existing numbers are skipped.', 'Добавить сразу несколько столов. Существующие номера пропускаются.', 'Bir nechta stolni birdan qo‘shish. Bor raqamlar takrorlanmaydi.', 'Бир нече үстөлдү бирден кошуу. Бар номерлер кайталанбайт.'],
			'tb:Add one' => ['Бір үстел (атауымен)', 'One table (by name)', 'Один стол (по названию)', 'Bitta stol (nomi bilan)', 'Бир үстөл (аталышы менен)'],
			'tb:Name ph' => ['Мысалы: VIP-1', 'E.g. VIP-1', 'Например: VIP-1', 'Masalan: VIP-1', 'Мисалы: VIP-1'],
			'tb:Add' => ['Қосу', 'Add', 'Добавить', 'Qo‘shish', 'Кошуу'],
			'tb:mode_note' => ['Қосулы: кассада «Залда» таңдалса үстелдер схемасы шығады (iiko сияқты). Өшік: залда, бірақ үстел нөмірісіз.', 'On: choosing dine-in at the cashbox shows the table plan (like iiko). Off: dine-in without a table number.', 'Включено: при выборе «В зале» в кассе появляется схема столов (как в iiko). Выключено: в зале, но без номера стола.', 'Yoqilgan: kassada «Zalda» tanlansa, stollar sxemasi chiqadi (iiko kabi). O‘chiq: zalda, lekin stol raqamisiz.', 'Күйүк: кассада «Залда» тандалса, үстөлдөр схемасы чыгат (iiko сыяктуу). Өчүк: залда, бирок үстөл номерисиз.'],
			'tb:Change' => ['Үстелді ауыстыру', 'Change table', 'Сменить стол', 'Stolni almashtirish', 'Үстөлдү алмаштыруу'],
		];
	}
}

}
