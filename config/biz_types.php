<?
// Berik Duken: тек дүкен. Бизнес түрлері мен мүмкіндік белгілері жоқ (2026-12-09): бұл класс тек
//   1) точка баптауларын береді (company_branch, NULL = компанияның мәні): bt::ot(), bt::bs_save(), bt::branches(),
//   2) «bt:» сөздерін site_word-қа 5 тілде жазады (bt::w).
// Бұл файл adm және pos сайттарының config/ ішінде БІРДЕЙ. company.biz_type / company_branch.biz_type бағандары оқылмайды.

if (!class_exists('bt', false)) {

class bt {
	const VER = 'bt:_v10';
	private static $seeded = false;
	private static $cols = [];

	// ---- база ----
	private static function q($sql) { try { return db::query($sql); } catch (Throwable $e) { return false; } }
	private static function esc($v) { return mysqli_real_escape_string(db::$connect, (string)$v); }
	private static function row($sql) { $q = self::q($sql); return $q && $q !== true ? mysqli_fetch_assoc($q) : null; }
	public static function tb($t) {
		$k = '#'.$t;
		if (!isset(self::$cols[$k])) { $q = self::q("SHOW TABLES LIKE '$t'"); self::$cols[$k] = $q && mysqli_num_rows($q) > 0; }
		return self::$cols[$k];
	}
	public static function col($t, $c) {
		if (!isset(self::$cols[$t])) {
			self::$cols[$t] = [];
			if (self::tb($t)) { $q = self::q("SHOW COLUMNS FROM `$t`"); while ($q && $x = mysqli_fetch_assoc($q)) self::$cols[$t][$x['Field']] = 1; }
		}
		return isset(self::$cols[$t][$c]);
	}

	// ---- точкалар ----
	// [bid => ['id', 'name']] — тәртібі: number, id. Негізгі точка — біріншісі.
	private static $brs = [];
	public static function branches($cid) {
		$cid = (int)$cid;
		if (isset(self::$brs[$cid])) return self::$brs[$cid];
		$r = [];
		$q = self::q("select id, name from company_branch where company_id = '$cid' order by number is null, number, id");
		while ($q && $x = mysqli_fetch_assoc($q)) $r[(int)$x['id']] = ['id' => (int)$x['id'], 'name' => $x['name']];
		return self::$brs[$cid] = $r;
	}
	// 2+ точка бар ма (бір точкалы компанияда точканың өз мәндері қолданылмайды — бәрі компания баптауы)
	public static function multi($cid) { return count(self::branches($cid)) > 1; }
	public static function main_branch($cid) { $b = self::branches($cid); return $b ? (int)key($b) : 0; }

	// ---- сөздер ----
	public static function w($k) {
		$W = self::words();
		if (!self::$seeded) { self::$seeded = true; self::seed($W); }
		$def = isset($W[$k]) ? $W[$k][0] : $k;
		return class_exists('t', false) ? t::w($k, $def) : $def;
	}
	private static function seed($W) {
		if (!self::tb('site_word') || self::row("select id from site_word where name = '".self::VER."' and lang = 'kz'")) return;
		$vals = []; $lg = ['kz', 'en', 'ru', 'uz', 'ky'];
		foreach ($W as $k => $tr) foreach ($lg as $i => $l) if (isset($tr[$i]) && $tr[$i] !== '')
			$vals[] = "('".mysqli_real_escape_string(db::$connect, $k)."', '$l', '".mysqli_real_escape_string(db::$connect, $tr[$i])."')";
		$vals[] = "('".self::VER."', 'kz', '1')";
		foreach (array_chunk($vals, 100) as $ch) self::q("INSERT IGNORE INTO site_word (`name`, `lang`, `txt`) VALUES ".implode(', ', $ch));
		if (class_exists('t', false) && property_exists('t', 'words')) t::$words = null;
	}

	// ---- точканың касса/Telegram баптаулары ----
	// company_branch бағандары: NULL = компанияныкі. Бір точкалы компанияда қолданылмайды.
	const BS = ['print', 'red', 'multi_cart', 'multi_cart_max', 'chat_id', 'chat_send', 'tg_title'];
	public static function bs_ok($k = 'print') { return self::col('company_branch', $k); }
	// $c (company жолы) үстіне точканың мәндері
	public static function ot($cid, $bid, $c) {
		if (!(int)$bid || !self::multi($cid)) return $c;
		$b = self::row("select * from company_branch where id = '".(int)$bid."' and company_id = '".(int)$cid."'");
		if ($b) foreach (self::BS as $k) if (isset($b[$k])) $c[$k] = $b[$k];
		return $c;
	}
	// Точкаға жазу: компанияның мәнімен бірдей болса NULL (компания өзгерсе, точка да соған ереді)
	public static function bs_save($cid, $bid, array $v) {
		$cid = (int)$cid; $bid = (int)$bid; if (!$cid || !$bid) return;
		$c = self::row("select * from company where id = '$cid'") ?: []; $set = [];
		foreach ($v as $k => $x) {
			if (!in_array($k, self::BS, true) || !self::col('company_branch', $k)) continue;
			$same = array_key_exists($k, $c) && (string)$c[$k] === (string)$x;
			$set[] = "`$k` = ".($same || $x === null ? 'NULL' : "'".self::esc((string)$x)."'");
		}
		if ($set) self::q("update company_branch set ".implode(', ', $set)." where id = '$bid' and company_id = '$cid'");
	}

	// [kz, en, ru, uz, ky]
	public static function words() {
		return [
			'bt:Kind' => ['Точка түрі', 'Location kind', 'Вид точки', 'Nuqta turi', 'Точканын түрү'],
			'bt:Kind brand' => ['Бренд (бір ғимарат)', 'Brand (same building)', 'Бренд (одно здание)', 'Brend (bitta bino)', 'Бренд (бир имарат)'],
			'bt:Kind place' => ['Бөлек орын', 'Separate place', 'Отдельное место', 'Alohida joy', 'Өзүнчө жер'],
			'bt:kind_note' => ['Бренд — ас үй, қойма, накладной ортақ, тек мәзірі мен түрі бөлек. Бөлек орын — шынымен басқа жерде: өз баптауы, накладнойы мен қалдығы.', 'Brand: kitchen, stock and waybills are shared, only the menu and type differ. Separate place: really elsewhere, with its own settings, waybills and stock.', 'Бренд — кухня, склад и накладные общие, отдельные только меню и тип. Отдельное место — действительно в другом месте: свои настройки, накладные и остатки.', 'Brend — oshxona, ombor va nakladnoy umumiy, faqat menyu va turi alohida. Alohida joy — haqiqatan boshqa joyda: o‘z sozlamalari, nakladnoyi va qoldig‘i.', 'Бренд — ашкана, кампа жана накладной жалпы, менюсу жана түрү гана өзүнчө. Өзүнчө жер — чындап башка жерде: өз жөндөөлөрү, накладнойу жана калдыгы.'],
			'bt:Point' => ['Точка', 'Location', 'Точка', 'Nuqta', 'Точка'],
			'bt:Pay and receipt' => ['Төлем және чек', 'Payment and receipt', 'Оплата и чек', 'To‘lov va chek', 'Төлөм жана чек'],
			'bt:Place name' => ['Мекеме атауы (чекте)', 'Place name (on receipt)', 'Название заведения (в чеке)', 'Muassasa nomi (chekda)', 'Мекеменин аталышы (чекте)'],
		];
	}
}

}
