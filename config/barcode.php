<?php
// Berik Duken: артикул мен штрихкод (2026-12-09). Бұл файл adm мен pos-тың config/ ішінде БІРДЕЙ.
// Кестелер: sql/duken/004_barcode.sql (product.article, product_barcode). Кесте жоқ болса (Berik базасы) ештеңе істемейді.
// Штрихкод компания ішінде бірегей, бір тауарда бірнешеуі болады. Сұраныстар дайындалған (stk::q).

require_once __DIR__.'/stock.php';

if (!class_exists('bc', false)) {

class bc {
	private static $ok = null;

	public static function ok() {
		if (self::$ok === null) {
			try { $q = mysqli_query(db::$connect, "SHOW TABLES LIKE 'product_barcode'"); self::$ok = $q && mysqli_num_rows($q) > 0; }
			catch (Throwable $e) { self::$ok = false; }
		}
		return self::$ok;
	}

	private static $art = null;
	public static function has_article() {
		if (self::$art === null) {
			try { $q = mysqli_query(db::$connect, "SHOW COLUMNS FROM `product` LIKE 'article'"); self::$art = $q && mysqli_num_rows($q) > 0; }
			catch (Throwable $e) { self::$art = false; }
		}
		return self::$art;
	}

	// Тазалау: бос орын алынады; әріп/сан/-._ ғана, 1..64 таңба. Жарамсыз болса ''.
	public static function clean($s) {
		$s = trim((string)$s);
		return preg_match('/^[\p{L}\p{N}._-]{1,64}$/u', $s) ? $s : '';
	}
	public static function art($s) { return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$s))), 0, 64); }

	// Штрихкод кімде: ['product_id' => .., 'name' => ..] не null
	public static function owner($cmp, $code) {
		if (!self::ok()) return null;
		$r = stk::row("select b.product_id, p.name_kz, p.name_ru from product_barcode b left join product p on p.id = b.product_id where b.company_id = ? and b.barcode = ? limit 1", [(int)$cmp, (string)$code]);
		return $r ? ['product_id' => (int)$r['product_id'], 'name' => trim(strip_tags((string)($r['name_kz'] ?: $r['name_ru'])))] : null;
	}

	// Дәл штрихкод бойынша (немесе артикул емес, тек штрихкод) тауар жолы: тек осы компания, архивте емес
	public static function find($cmp, $code, $extra_sql = '') {
		$code = self::clean($code);
		if ($code === '' || !self::ok()) return null;
		return stk::row("select p.* from product_barcode b join product p on p.id = b.product_id where b.company_id = ? and p.company_id = ? and b.barcode = ? and ifnull(p.arh, 0) = 0$extra_sql limit 1", [(int)$cmp, (int)$cmp, $code]);
	}

	public static function codes($cmp, $pid) {
		if (!self::ok()) return [];
		return stk::all("select id, barcode from product_barcode where company_id = ? and product_id = ? order by id", [(int)$cmp, (int)$pid]);
	}

	// Қосу: ['ok' => bool, 'msg' => қате мәтіні, 'id' => ..]
	public static function add($cmp, $pid, $code) {
		$code = self::clean($code);
		if ($code === '') return ['ok' => false, 'msg' => 'Штрихкод дұрыс емес: тек әріп пен сан, ең көбі 64 таңба'];
		if (!self::ok()) return ['ok' => false, 'msg' => 'Штрихкод кестесі жоқ'];
		if (!stk::row("select id from product where id = ? and company_id = ?", [(int)$pid, (int)$cmp])) return ['ok' => false, 'msg' => 'Тауар табылмады'];
		$o = self::owner($cmp, $code);
		if ($o) return ['ok' => false, 'msg' => $o['product_id'] == (int)$pid ? 'Бұл штрихкод осы тауарда бар' : 'Бұл штрихкод «'.$o['name'].'» тауарында бар'];
		try { stk::q("insert into product_barcode (company_id, product_id, barcode) values (?, ?, ?)", [(int)$cmp, (int)$pid, $code]); }
		catch (Throwable $e) { return ['ok' => false, 'msg' => 'Бұл штрихкод бұрыннан бар']; } // бір мезгілде қосылса, UNIQUE ұстайды
		$id = stk::id();
		self::touch($pid);
		return ['ok' => true, 'id' => $id, 'barcode' => $code];
	}
	// Штрихкод өзгерсе тауардың upd_dt-і жаңарады: офлайн касса (api/sync/catalog.php since) сол тауардың штрихкодтарын қайта алады
	public static function touch($pid) {
		stk::q("update product set upd_dt = now() where id = ?", [(int)$pid]);
	}

	// EAN-13 бақылау саны (12 цифрдан)
	public static function check13($d12) {
		$s = 0;
		for ($i = 0; $i < 12; $i++) $s += (int)$d12[$i] * ($i % 2 ? 3 : 1);
		return (10 - $s % 10) % 10;
	}
	// Ішкі EAN-13: «2» дүкен ішіндегі диапазон, бірегей
	public static function gen($cmp) {
		for ($n = 0; $n < 30; $n++) {
			$d = '2'.str_pad((string)random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
			$c = $d.self::check13($d);
			if (!self::owner($cmp, $c)) return $c;
		}
		return '';
	}
}

}
