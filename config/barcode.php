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
		if ($code === '') return ['ok' => false, 'msg' => t::w('k:Штрихкод дұрыс емес: тек әріп пен сан, ең көбі 64 таңба', 'Штрихкод дұрыс емес: тек әріп пен сан, ең көбі 64 таңба')];
		if (!self::ok()) return ['ok' => false, 'msg' => t::w('k:Штрихкод кестесі жоқ', 'Штрихкод кестесі жоқ')];
		if (!stk::row("select id from product where id = ? and company_id = ?", [(int)$pid, (int)$cmp])) return ['ok' => false, 'msg' => t::w('k:Тауар табылмады', 'Тауар табылмады')];
		$o = self::owner($cmp, $code);
		if ($o) return ['ok' => false, 'msg' => $o['product_id'] == (int)$pid ? t::w('k:Бұл штрихкод осы тауарда бар', 'Бұл штрихкод осы тауарда бар') : t::w('k:Бұл штрихкод «', 'Бұл штрихкод «').$o['name'].t::w('k:» тауарында бар', '» тауарында бар')];
		try { stk::q("insert into product_barcode (company_id, product_id, barcode) values (?, ?, ?)", [(int)$cmp, (int)$pid, $code]); }
		catch (Throwable $e) { return ['ok' => false, 'msg' => t::w('k:Бұл штрихкод бұрыннан бар', 'Бұл штрихкод бұрыннан бар')]; } // бір мезгілде қосылса, UNIQUE ұстайды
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

	// ---------- Таразы жапсырмасы (салмақты штрихкод), 012_weight_barcode.sql ----------
	// Компания баптауы: on, prefix ('20-29' не '21,22'), plu (PLU ұзындығы), type (weight = грамм | price = теңге), val (мән цифрлары). Баған жоқ болса null.
	private static $wc = [];
	public static function wcfg($cmp) {
		$cmp = (int)$cmp;
		if (!array_key_exists($cmp, self::$wc)) {
			$r = null;
			try { $q = mysqli_query(db::$connect, "SHOW COLUMNS FROM `company` LIKE 'wb_on'"); if ($q && mysqli_num_rows($q)) $r = stk::row("select wb_on, wb_prefix, wb_plu, wb_type, wb_val from company where id = ?", [$cmp]); }
			catch (Throwable $e) { $r = null; }
			self::$wc[$cmp] = $r ? ['on' => (int)$r['wb_on'] ? 1 : 0, 'prefix' => (string)$r['wb_prefix'], 'plu' => (int)$r['wb_plu'],
				'type' => $r['wb_type'] === 'price' ? 'price' : 'weight', 'val' => (int)$r['wb_val']] : null;
		}
		return self::$wc[$cmp];
	}
	// Префикстер тізімі: '20-29' → ['20', …, '29'], '21, 27' → ['21', '27']. Қате болса null.
	public static function prefixes($s) {
		$out = [];
		foreach (preg_split('/[\s,;]+/', trim((string)$s)) as $p) {
			if ($p === '') continue;
			if (preg_match('/^(\d{1,3})-(\d{1,3})$/', $p, $m) && strlen($m[1]) == strlen($m[2]) && (int)$m[1] <= (int)$m[2]) {
				for ($i = (int)$m[1]; $i <= (int)$m[2]; $i++) $out[] = str_pad((string)$i, strlen($m[1]), '0', STR_PAD_LEFT);
			} elseif (preg_match('/^\d{1,3}$/', $p)) $out[] = $p;
			else return null;
		}
		return $out ? array_values(array_unique($out)) : null;
	}
	// Баптау дұрыс па: префикс + PLU + мән ≤ 12 (13-і бақылау саны). Қате мәтіні не ''.
	public static function wcheck($prefix, $plu, $val) {
		$ps = self::prefixes($prefix);
		if (!$ps) return t::w('k:Префикс дұрыс емес: мысалы 20-29 не 21,22', 'Префикс дұрыс емес: мысалы 20-29 не 21,22');
		if ($plu < 1 || $plu > 6 || $val < 1 || $val > 6) return t::w('k:PLU мен мән ұзындығы 1–6 цифр', 'PLU мен мән ұзындығы 1–6 цифр');
		foreach ($ps as $p) if (strlen($p) + $plu + $val > 12) return t::w('k:Префикс + PLU + мән 12 цифрдан аспауы керек', 'Префикс + PLU + мән 12 цифрдан аспауы керек');
		return '';
	}
	// Таразы жапсырмасын оқу: ['plu', 'value', 'type', 'kg' (weight), 'sum' (price)] не null (баптау өшірулі, префикс не бақылау саны сәйкес емес)
	public static function parse_weight($cmp, $code) {
		$code = trim((string)$code);
		if (!preg_match('/^\d{13}$/', $code)) return null;
		$c = self::wcfg($cmp);
		if (!$c || !$c['on'] || (int)$code[12] !== self::check13(substr($code, 0, 12))) return null;
		foreach (self::prefixes($c['prefix']) ?: [] as $p) {
			$l = strlen($p);
			if (strncmp($code, $p, $l) !== 0 || $l + $c['plu'] + $c['val'] > 12) continue;
			$plu = (int)substr($code, $l, $c['plu']); $v = (int)substr($code, $l + $c['plu'], $c['val']);
			if ($plu <= 0 || $v <= 0) return null;
			return ['plu' => $plu, 'value' => $v, 'type' => $c['type'], 'kg' => $c['type'] == 'weight' ? round($v / 1000, 3) : null, 'sum' => $c['type'] == 'price' ? $v : null];
		}
		return null;
	}
	private static $plu = null;
	public static function has_plu() {
		if (self::$plu === null) {
			try { $q = mysqli_query(db::$connect, "SHOW COLUMNS FROM `product` LIKE 'plu'"); self::$plu = $q && mysqli_num_rows($q) > 0; }
			catch (Throwable $e) { self::$plu = false; }
		}
		return self::$plu;
	}
	// PLU бойынша тауар: тек осы компания, архивте емес
	public static function plu_find($cmp, $plu, $extra_sql = '') {
		if (!self::has_plu() || (int)$plu <= 0) return null;
		return stk::row("select p.* from product p where p.company_id = ? and p.plu = ? and ifnull(p.arh, 0) = 0$extra_sql limit 1", [(int)$cmp, (int)$plu]);
	}

	// ---------- EAN-13 сызығы ----------
	// 95 модуль ('1' қара, '0' ақ) не '' (EAN-13 емес). 12 цифр болса UPC-A деп алдына 0 қосылады.
	public static function ean13($code) {
		$code = trim((string)$code);
		if (preg_match('/^\d{12}$/', $code)) $code = '0'.$code;
		if (!preg_match('/^\d{13}$/', $code) || (int)$code[12] !== self::check13(substr($code, 0, 12))) return '';
		$L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
		$par = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLL', 'LGLGGL', 'LGGLGL'][(int)$code[0]];
		$s = '101';
		for ($i = 1; $i <= 6; $i++) { $l = $L[(int)$code[$i]]; $s .= $par[$i - 1] == 'L' ? $l : strrev(strtr($l, '01', '10')); } // G = R-дің айнасы
		$s .= '01010';
		for ($i = 7; $i <= 12; $i++) $s .= strtr($L[(int)$code[$i]], '01', '10'); // R = L-дің керісі
		return $s.'101';
	}
	// SVG: модуль ені 1, биіктігі $h (күзет сызықтары 5 модуль ұзын), сандар астында. Ені 95 + 2×$q бос орын.
	public static function svg($code, $h = 50, $q = 9) {
		$b = self::ean13($code);
		if ($b === '') return '';
		$code = strlen(trim($code)) == 12 ? '0'.trim($code) : trim($code);
		$w = 95 + 2 * $q; $fs = 9; $H = $h + $fs + 1;
		$r = '';
		for ($i = 0, $n = strlen($b); $i < $n; $i++) {
			if ($b[$i] !== '1') continue;
			$j = $i; while ($j + 1 < $n && $b[$j + 1] === '1') $j++;
			$long = $i < 3 || ($i >= 45 && $i < 50) || $i >= 92;
			$r .= '<rect x="'.($q + $i).'" y="0" width="'.($j - $i + 1).'" height="'.($long ? $h + 5 : $h).'"/>';
			$i = $j;
		}
		$t = '<text x="'.($q - 2).'" y="'.($h + $fs).'" text-anchor="end">'.$code[0].'</text>'
			.'<text x="'.($q + 3 + 21).'" y="'.($h + $fs).'" text-anchor="middle" textLength="40">'.substr($code, 1, 6).'</text>'
			.'<text x="'.($q + 50 + 21).'" y="'.($h + $fs).'" text-anchor="middle" textLength="40">'.substr($code, 7, 6).'</text>';
		return '<svg class="bc_svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$H.'" shape-rendering="crispEdges" role="img" aria-label="'.$code.'" data-code="'.$code.'">'
			.'<rect width="'.$w.'" height="'.$H.'" fill="#fff"/><g fill="#000">'.$r.'</g><g font-family="Arial,sans-serif" font-size="'.$fs.'" fill="#000">'.$t.'</g></svg>';
	}

	// ---------- Code 128 сызығы (EAN-13 емес кодтарға: артикул, ішкі код) ----------
	// Модульдер ('1' қара) не '' (ASCII 32..126 емес таңба бар не тым ұзын). Тек цифр болса C жиыны (екі цифр = бір таңба), әйтпесе B.
	public static function code128($code) {
		$code = (string)$code; $n = strlen($code);
		if ($n < 1 || $n > 32 || !preg_match('/^[\x20-\x7E]+$/', $code)) return '';
		static $P = null;
		if ($P === null) $P = explode(' ', '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112');
		$v = [];
		if (ctype_digit($code) && $n >= 4) {
			$v[] = 105; // Start C
			for ($i = 0; $i + 1 < $n; $i += 2) $v[] = (int)substr($code, $i, 2);
			if ($n % 2) { $v[] = 100; $v[] = ord($code[$n - 1]) - 32; } // соңғы тақ цифр B жиынымен
		} else {
			$v[] = 104; // Start B
			for ($i = 0; $i < $n; $i++) $v[] = ord($code[$i]) - 32;
		}
		$s = $v[0]; for ($i = 1, $c = count($v); $i < $c; $i++) $s += $v[$i] * $i;
		$v[] = $s % 103; $v[] = 106;
		$out = '';
		foreach ($v as $x) foreach (str_split($P[$x]) as $k => $w) $out .= str_repeat($k % 2 ? '0' : '1', (int)$w);
		return $out;
	}
	// Кез келген штрихкодтың SVG-і: EAN-13 болса соның өзі, болмаса Code 128. Сызуға келмесе ''.
	public static function svg_any($code, $h = 50, $q = 9) {
		$code = trim((string)$code);
		if (self::ean13($code) !== '') return self::svg($code, $h, $q);
		$b = self::code128($code);
		if ($b === '') return '';
		$n = strlen($b); $w = $n + 2 * $q; $fs = 9; $H = $h + $fs + 1; $r = '';
		for ($i = 0; $i < $n; $i++) {
			if ($b[$i] !== '1') continue;
			$j = $i; while ($j + 1 < $n && $b[$j + 1] === '1') $j++;
			$r .= '<rect x="'.($q + $i).'" y="0" width="'.($j - $i + 1).'" height="'.$h.'"/>';
			$i = $j;
		}
		$e = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
		return '<svg class="bc_svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$H.'" shape-rendering="crispEdges" role="img" aria-label="'.$e.'" data-code="'.$e.'">'
			.'<rect width="'.$w.'" height="'.$H.'" fill="#fff"/><g fill="#000">'.$r.'</g>'
			.'<text x="'.($w / 2).'" y="'.($h + $fs).'" text-anchor="middle" font-family="Arial,sans-serif" font-size="'.$fs.'" fill="#000">'.$e.'</text></svg>';
	}
}

}
