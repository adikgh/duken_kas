<?
// Баға жапсырмасы (этикетка): өлшемдер, баптау, бір жапсырманың HTML-і мен CSS-і (2026-12-09).
// Админдегі products/labels.php, кассадағы labels/ және екеуіндегі printers/ осыны қолданады.
// Бұл файл adm.duken.c/config мен pos.duken.c/config ішінде БІРДЕЙ болуы керек. config/barcode.php (bc) керек.

class lbl {
	const MAX = 2000; // бір беттегі жапсырма шегі
	// өлшем => [ені, биіктігі, атау қарпі, баға қарпі, штрихкод биіктігі, ұсақ қаріп, жиек] (мм)
	const SIZES = [
		'58x40' => [58, 40, 3.2, 6.4, 13, 2.4, 1.5],
		'58x30' => [58, 30, 2.9, 5.2, 9.5, 2.2, 1.2],
		'43x25' => [43, 25, 2.5, 4.4, 8, 2, 1],
		'40x30' => [40, 30, 2.6, 4.8, 10.5, 2, 1],
		'30x20' => [30, 20, 2, 3.4, 6.5, 1.7, .7],
	];
	const A4 = [64, 35, 3.2, 6.2, 10.5, 2.3, 2.5]; // A4 парақтағы ценник (3×8)
	const DEF = ['t' => '58x40', 'shop' => 1, 'art' => 0, 'date' => 0, 'bc' => 1, 'old' => 0, 'opt' => 0];

	public static function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
	public static function money($v) { return number_format(round((float)$v), 0, '', ' '); }
	public static function dims($t) { return $t === 'a4' ? self::A4 : self::SIZES[$t]; }

	// Баптау: формадан (set = 1), әйтпесе cookie-ден, әйтпесе әдепкі. Cookie осы құрылғыда (браузерде) сақталады
	public static function opts($R, $opt_ok = true) {
		$ck = []; parse_str((string)@$_COOKIE['lb_set'], $ck);
		$o = [];
		foreach (self::DEF as $k => $d) {
			if ($k === 't') $o[$k] = (string)(@$R['t'] ?: @$ck['t'] ?: $d);
			else $o[$k] = isset($R['set']) ? (int)!empty($R['f_'.$k]) : (isset($ck[$k]) ? (int)$ck[$k] : $d);
		}
		if ($o['t'] === '58') $o['t'] = '58x40'; // ескі сілтеме
		if ($o['t'] !== 'a4' && !isset(self::SIZES[$o['t']])) $o['t'] = self::DEF['t'];
		if (!$opt_ok) $o['opt'] = 0;
		if (!headers_sent()) setcookie('lb_set', http_build_query($o), ['expires' => time() + 31536000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
		return $o;
	}

	// Тест жапсырмасының тауары (принтерді тексеру үшін)
	public static function sample() {
		$c = '200000000001'; $c .= bc::check13($c);
		return ['id' => 0, 'n' => 1, 'name' => 'Алма шырыны 1 л', 'price' => 1250, 'opt' => null, 'kg' => false, 'ul' => '', 'code' => $c, 'art' => 'TEST-001', 'old' => 0];
	}

	// Штрихкод: [svg, ені мм] не null. Модуль ені жапсырмаға сыйғанша, бірақ 0.40 мм-ден аспайды; 0.19 мм-ден жіңішке болса сызылмайды (сканер оқымайды)
	public static function bars($code, $bw, $bh, $q) {
		$m = bc::ean13($code) !== '' ? 95 : strlen(bc::code128($code));
		if (!$m) return null;
		$mod = min($bw / ($m + 2 * $q), .40);
		if ($mod < .19) return null;
		return [bc::svg_any($code, max(8, (int)floor($bh / $mod) - 10), $q), round(($m + 2 * $q) * $mod, 2)];
	}

	// Бір жапсырма. $r: name, price, opt, kg, ul, code, art, old. $o: opts(). $cname: дүкен атауы
	// Биіктік есебі (мм): атауға қанша жол сыятыны; орын жетпесе штрихкод аласарады (4 мм-ден кем емес)
	public static function html($r, $o, $cname) {
		list($W, $H, $fn, $fp, $hb, $fs, $pad) = self::dims($o['t']);
		$today = date('d.m.Y');
		$has_top = $o['date'] || ($o['art'] && $r['art'] !== ''); $has_shop = $o['shop'] && $cname !== '';
		$has_old = $o['old'] && $r['old'] > $r['price']; $has_opt = $o['opt'] && (int)$r['opt']; $has_bc = $o['bc'] && $r['code'] !== '';
		// штрихкод жоқ болса орын көп: атау мен баға ірілейді (бос жапсырма болып қалмасын)
		$k = $has_bc ? 1 : 1.35; $fn = round($fn * $k, 2); $fp = round($fp * $k, 2);
		// штрихкодтың ең аз биіктігі: 8 модуль сызық + 10 модуль цифр (одан аласа болса сканер оқымайды)
		$q = $W <= 43 ? 7 : 9; $bw = $W - 2 * $pad - 1; $bmin = 0;
		if ($has_bc) {
			$m = bc::ean13($r['code']) !== '' ? 95 : strlen(bc::code128($r['code']));
			$mod = $m ? min($bw / ($m + 2 * $q), .40) : 0;
			$bmin = $mod >= .19 ? 18 * $mod : $fs * 1.2; // сызық сыймаса тек цифры жазылады
		}
		// атаусыз және штрихкодсыз алатын орын (соңғы 1.4 мм — дөңгелектеу қоры). Сыймаса қосымша жолдар кезекпен түседі: дүкен атауы, көтерме, ескі баға
		$ln = $fn * 1.15;
		foreach ([0, 'shop', 'opt', 'old'] as $drop) {
			if ($drop === 'shop') $has_shop = false; elseif ($drop === 'opt') $has_opt = false; elseif ($drop === 'old') $has_old = false;
			$used = 2 * $pad + ($has_top ? $fs * 1.15 : 0) + ($has_shop ? $fs * 1.2 : 0) + ($has_old ? $fs * 1.4 : 0) + $fp * 1.05 + .6 + ($has_opt ? $fs * 1.2 : 0) + 1.4;
			$free = $H - $used;
			if ($free - $bmin >= $ln) break;
		}
		// штрихкод бос орынды алады (атауға 2 жол қалдырып), бірақ биіктіктің 38%-ынан аспайды
		$bh = $has_bc ? max($bmin, min($H * .38, $free - 2 * $ln)) : 0;
		$lines = max(1, min(3, (int)floor(($free - $bh) / $ln)));
		$b = $has_bc ? self::bars($r['code'], $bw, $bh, $q) : null;
		$u = $r['kg'] ? '/'.$r['ul'] : '';
		$top = ($o['date'] ? '<span>'.$today.'</span>' : '<span></span>').($o['art'] && $r['art'] !== '' ? '<span>'.self::h($r['art']).'</span>' : '');
		return '<div class="lb_l"'.($k != 1 ? ' style="--fn:'.$fn.'mm;--fp:'.$fp.'mm"' : '').'>'
			.($has_top ? '<div class="lb_top">'.$top.'</div>' : '')
			.'<div class="lb_mid">'
			.($has_shop ? '<div class="lb_c">'.self::h($cname).'</div>' : '')
			.'<div class="lb_n" style="-webkit-line-clamp:'.$lines.'">'.self::h($r['name']).'</div>'
			.($has_old ? '<div class="lb_old"><s>'.self::money($r['old']).' ₸</s></div>' : '')
			.'<div class="lb_p"><b>'.self::money($r['price']).'</b> ₸'.($u !== '' ? '<small>'.$u.'</small>' : '').'</div>'
			.($has_opt ? '<div class="lb_o">'.self::h(t::w('lb:Wholesale', 'Көтерме')).': '.self::money($r['opt']).' ₸'.$u.'</div>' : '')
			.'</div>'
			.($b ? '<div class="lb_b" style="width:'.$b[1].'mm">'.$b[0].'</div>' : ($o['bc'] && $r['code'] !== '' ? '<div class="lb_t">'.self::h($r['code']).'</div>' : ''))
			.'</div>';
	}

	// Үлкен көрініс: бір жапсырма нақты пропорциясында, ені $px пиксельге (биіктігі $max_h-тан аспай) үлкейтілген. Басылмайды
	public static function one($r, $o, $cname, $px = 360, $max_h = 260, $attr = '') {
		list($W, $H) = self::dims($o['t']); $k = 96 / 25.4;
		$z = round(min($px / ($W * $k), $max_h / ($H * $k)), 3);
		return '<div class="lb_one '.($o['t'] === 'a4' ? 'ta4' : 'lbt').'" style="zoom:'.$z.'"'.$attr.'>'.self::html($r, $o, $cname).'</div>';
	}

	// Барлық жапсырма: <div class="lb_print ..">..</div>. $rows: [html() жолдары, 'n' = саны]
	public static function sheet($rows, $o, $cname, $cls = '') {
		$a4 = $o['t'] === 'a4'; $all = [];
		foreach ($rows as $r) { $l = self::html($r, $o, $cname); for ($i = 0; $i < $r['n']; $i++) $all[] = $l; }
		if ($a4) { $s = ''; foreach (array_chunk($all, 24) as $pg) $s .= '<div class="lb_sheet">'.implode('', $pg).'</div>'; }
		else $s = implode('', $all);
		return '<div class="lb_print '.($a4 ? 'ta4' : 'lbt').($cls !== '' ? ' '.$cls : '').'">'.$s.'</div>';
	}

	// Жапсырма CSS-і (экрандағы көрініс + басу). Басқанда .lb_print body-ге көшеді (print_js), қалғаны жасырылады
	public static function css($t) {
		list($W, $H, $fn, $fp, $hb, $fs, $pad) = self::dims($t);
		return '.lb_one{color:#000;font-family:Arial,Helvetica,sans-serif;--fn:'.$fn.'mm;--fp:'.$fp.'mm;--hb:'.$hb.'mm;--fs:'.$fs.'mm;--pad:'.$pad.'mm}
.lb_one.ta4 .lb_l{width:'.$W.'mm}
@media screen{.lb_print.lb_off{display:none}}
.lb_print{display:flex;flex-wrap:wrap;gap:4mm;color:#000;font-family:Arial,Helvetica,sans-serif;--fn:'.$fn.'mm;--fp:'.$fp.'mm;--hb:'.$hb.'mm;--fs:'.$fs.'mm;--pad:'.$pad.'mm}
.lb_l{box-sizing:border-box;background:#fff;overflow:hidden;display:flex;flex-direction:column;align-items:center;text-align:center;padding:var(--pad) calc(var(--pad) + .5mm)}
.lb_top{display:flex;justify-content:space-between;gap:2mm;width:100%;font-size:var(--fs);line-height:1.15;white-space:nowrap;flex:none}
.lb_top span{overflow:hidden;text-overflow:ellipsis}
.lb_n{font-size:var(--fn);font-weight:700;line-height:1.15;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;word-break:break-word;flex:none}
.lb_p{font-size:var(--fp);line-height:1.05;margin:.3mm 0;white-space:nowrap;flex:none}
.lb_p b{font-weight:800}.lb_p small{font-size:.55em;font-weight:600;margin-left:1px}
.lb_old{font-size:calc(var(--fs) * 1.25);line-height:1.1;flex:none}
.lb_c,.lb_o,.lb_t{font-size:var(--fs);line-height:1.2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%;flex:none}
.lb_mid{flex:1 1 auto;min-height:0;width:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;overflow:hidden}
.lb_b{flex:none;max-width:100%}
.lb_b svg{display:block;width:100%;height:auto}
.lb_t{flex:none}
.lbt .lb_l{width:'.$W.'mm;height:'.$H.'mm;border:1px dashed #c9cec9}
.ta4 .lb_sheet{width:210mm;min-height:297mm;box-sizing:border-box;padding:8mm;background:#fff;display:grid;grid-template-columns:repeat(3,1fr);grid-auto-rows:35mm;align-content:start}
.ta4 .lb_l{height:35mm;border:1px dashed #9aa19b;margin:-.5px 0 0 -.5px}
@media print {
	body > :not(.lb_print){display:none!important}
	html,body{background:#fff!important;margin:0!important;padding:0!important}
	.lb_print{display:block;gap:0}
	.lbt .lb_l{border:0;page-break-after:always;break-after:page;page-break-inside:avoid}
	.ta4 .lb_sheet{padding:0;min-height:0;page-break-after:always;break-after:page}
	.ta4 .lb_sheet:last-child,.lbt .lb_l:last-child{page-break-after:auto;break-after:auto}
}
'.($t === 'a4' ? '@page{size:A4;margin:8mm}' : '@page{size:'.$W.'mm '.$H.'mm;margin:0}');
	}

	// Басу: жапсырмалар body-ге уақытша көшеді, сосын орнына қайтады. $btn — «Басып шығару» батырмасының селекторы
	public static function print_js($btn = '.lb_go', $auto = false) {
		return "(function(){var pr=document.querySelector('.lb_print');if(!pr)return;var home=pr.parentNode;"
			."window.addEventListener('beforeprint',function(){document.body.appendChild(pr)});"
			."window.addEventListener('afterprint',function(){home.appendChild(pr)});"
			."var b=document.querySelector(".json_encode($btn).");if(b)b.addEventListener('click',function(){window.print()});"
			.($auto ? "window.addEventListener('load',function(){setTimeout(function(){window.print()},300)});" : '')
			."})();";
	}
}
