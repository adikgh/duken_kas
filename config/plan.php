<?
// Тариф бойынша рұқсат (2026-11-18, жабу 2026-12-08). Бұл файл pos, adm, dlv сайттарында бірдей, тек PLAN_SITE өзгеше
// (ktc мен dist — adm алиасы, PLAN_SITE-ті config/alias.php қояды; dlv-да core.php хостқа қарай dlv/dst қояды).
// plan::load($company) — company_sub + тариф + модульдер. plan::state(): active / warn (≤5 күн) / grace (өткеніне ≤3 күн) / expired / none.
// plan::can('stock') — модуль тарифте бар ма. plan::lim('dish') — лимит, 0 = шексіз.
//
// Жабу (plan::on()): dev ▸ Тарифтер ▸ «Төлемесе жабу» қосқышы (company_plan_conf.enforce = 1) не PLAN_ENFORCE = true.
// Өшік тұрса — бұрынғыдай тек жолақ. Қосулы болса:
//   - мерзімі өтіп, 3 күн grace біткен соң (expired) — сайт жабық, тек «Төлеу» беті мен Шығу ашық;
//   - сайттың модулі тарифте жоқ (мысалы Start-та Кухня) — сайт жабық;
//   - бөлім модулі жоқ (Закуп/Себес — stock, ОПиУ/РНП — fin, Клиенттер/Акция — mkt, QR/Kaspi — online, ЖИ — ai) — сол бөлім жабық;
//   - лимит: тағам саны (plan::lim_full('dish', $n)), точка саны (company беті). Айлық тапсырыс лимиті тек ескертеді, сатуды тоқтатпайды.
// Жазылымы жоқ компания ('none', company_sub.paid_until бос) ешқашан жабылмайды — ескі клиенттер бұрынғыдай.
// Курьер (dlv) ешқашан жабылмайды.

if (!class_exists('plan', false)) {

if (!defined('PLAN_SITE')) define('PLAN_SITE', 'pos');       // осы сайттың модулі
if (!defined('PLAN_ENFORCE')) define('PLAN_ENFORCE', false);  // true болса — базадағы қосқышқа қарамай әрқашан жабады
if (!defined('PLAN_PAY_URL')) define('PLAN_PAY_URL', '/pay/'); // төлем беті: әр сайттың өз /pay/ беті (adm, pos, dist, ktc)

class plan {
	public static $cid = 0;
	public static $sub = null;     // company_sub жолы
	public static $tariff = null;  // company_tariff жолы
	public static $trial = false;  // соңғы төлем — тегін сынақ
	public static $mods = [];      // [code => 1]
	public static $lims = ['kassa' => 0, 'branch' => 0, 'dish' => 0, 'order_month' => 0];
	public static $days = null;    // paid_until-ге дейін қалған күн (бүгін соңғы күн болса 0)
	public static $enf = null;     // базадағы «Төлемесе жабу» қосқышы

	// Бөлім → модуль (adm хосты). Ұзынырақ жол бірінші тексеріледі.
	public static $pages = [
		'/waybill/ai.php' => 'ai',
		'/products/import/' => 'ai',
		'/waybill/' => 'stock',
		'/products/raw/' => 'stock',
		'/products/cost/' => 'stock',
		'/products/cost2/' => 'stock',
		'/opiu/' => 'fin',
		'/rnp/' => 'fin',
		'/clients/' => 'mkt',
		'/promo/' => 'mkt',
		'/qr/' => 'online',
		'/kaspi/' => 'online',
		'/kassa/app/' => 'offline',
	];
	// Жабық сайтта да ашылатын беттер
	public static $open = ['/pay/index.php', '/exit.php', '/index.php', '/get.php', '/acc/index.php', '/acc/get.php'];

	private static function row($sql) {
		$q = @db::query($sql);
		return $q && $q !== true ? mysqli_fetch_assoc($q) : null;
	}

	public static function load($cid) {
		self::$cid = (int)$cid; self::$sub = self::$tariff = null; self::$trial = false; self::$mods = []; self::$days = null;
		foreach (self::$lims as $k => $v) self::$lims[$k] = 0;
		try {
			if (self::$enf === null) { $e = self::row("select v from company_plan_conf where k = 'enforce'"); self::$enf = $e && (string)$e['v'] === '1'; }
			$s = self::row("select * from company_sub where company_id = '" . self::$cid . "' limit 1");
			if (!$s || empty($s['paid_until'])) return;
			self::$sub = $s;
			self::$days = (int)floor((strtotime($s['paid_until']) - strtotime(date('Y-m-d'))) / 86400);
			$p = self::row("select method from company_payment where company_id = '" . self::$cid . "' and arh = 0 order by id desc limit 1");
			self::$trial = $p && $p['method'] === 'trial';
			$tid = self::$trial ? 0 : (int)$s['tariff_id'];
			if ($tid) {
				self::$tariff = self::row("select * from company_tariff where id = '$tid'");
				foreach (self::$lims as $k => $v) self::$lims[$k] = (int)@self::$tariff['lim_' . $k];
			} else {
				$q = @db::query("select k, v from company_plan_conf where k like 'trial_lim_%'");
				if ($q && $q !== true) while ($r = mysqli_fetch_assoc($q)) {
					$k = substr($r['k'], 10);
					if (isset(self::$lims[$k])) self::$lims[$k] = (int)$r['v'];
				}
			}
			$q = @db::query("select module_code from company_tariff_module where tariff_id = '$tid'");
			if ($q && $q !== true) while ($r = mysqli_fetch_row($q)) self::$mods[$r[0]] = 1;
		} catch (Throwable $e) { self::$sub = null; } // кестелер әлі жоқ базада — 'none'
	}

	// Жабу қосулы ма
	public static function on() { return PLAN_ENFORCE || self::$enf; }

	public static function state() {
		if (!self::$sub) return 'none';
		$d = self::$days;
		if ($d > 5) return 'active';
		if ($d >= 0) return 'warn';
		if ($d >= -3) return 'grace';
		return 'expired';
	}

	// Жазылымы жоқ компанияға бәрі ашық
	public static function can($m) {
		if (!self::$sub) return true;
		return isset(self::$mods[$m]);
	}

	// plan::lim('dish') не plan::lim('lim_dish'); 0 = шексіз
	public static function lim($k) {
		$k = preg_replace('/^lim_/', '', (string)$k);
		return (int)(self::$lims[$k] ?? 0);
	}
	// Лимит толды ма: $n — қазіргі саны. Жабу өшік не жазылым жоқ болса — false
	public static function lim_full($k, $n) {
		if (!self::on() || !self::$sub) return false;
		$l = self::lim($k);
		return $l > 0 && (int)$n >= $l;
	}

	// Курьер (dlv) әрқашан кіріп жұмыс істейді: касса төленбесе тапсырыс оған бәрібір келмейді. Жолақ та, жабу да жоқ.
	public static $free = ['dlv'];
	public static function is_free() { return in_array(PLAN_SITE, self::$free, true); }

	public static function blocked($m = PLAN_SITE) {
		if (self::is_free() || !self::on() || !self::$sub) return false;
		return self::state() === 'expired' || !self::can($m);
	}

	// Осы беттің модулі (adm хостында бөлім бойынша), жоқ болса null
	public static function page_mod($self) {
		if (PLAN_SITE !== 'adm') return null;
		foreach (self::$pages as $p => $m) if (strpos($self, $p) === 0) return $m;
		return null;
	}

	// Бет жабық па: null — ашық, әйтпесе себебі ('expired' не модуль коды)
	public static function why($self = null) {
		if (self::is_free() || !self::on() || !self::$sub) return null;
		if ($self === null) $self = '/' . ltrim(str_replace('\\', '/', (string)@$_SERVER['SCRIPT_NAME']), '/');
		if (in_array($self, self::$open, true)) return null;
		if (self::state() === 'expired') return 'expired';
		if (!self::can(PLAN_SITE)) return PLAN_SITE;
		$m = self::page_mod($self);
		return $m && !self::can($m) ? $m : null;
	}

	// core.php шақырады (plan::load-тан кейін, адам кірген болса)
	public static function gate() {
		global $user_right;
		if ((int)@$user_right['positions_id'] === 1) return; // Создатель (платформа иесі) ешқашан жабылмайды
		$why = self::why();
		if ($why === null) return;
		$self = basename((string)@$_SERVER['SCRIPT_NAME']);
		if (!empty($_POST) || preg_match('~(^|_)get\.php$|^ai\.php$~', $self) || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
			http_response_code(402);
			exit('none');
		}
		http_response_code(402);
		exit(self::lock_html($why));
	}

	public static function mod_name($m) {
		$n = ['pos' => ['Cashbox', 'Касса'], 'adm' => ['Admin', 'Админ'], 'dst' => ['Dispatch', 'Раздача'], 'ktc' => ['Kitchen', 'Кухня экраны'],
			'online' => ['Online orders / QR menu', 'Онлайн тапсырыс / QR мәзір'], 'stock' => ['Stock / cost / waybills', 'Склад / себес / накладной'],
			'fin' => ['Finance (P&L, pulse)', 'Қаржы (ОПиУ, РНП)'], 'mkt' => ['Marketing (clients, promo)', 'Маркетинг (клиенттер, акциялар)'],
			'ai' => ['AI', 'ЖИ'], 'offline' => ['Offline cashbox', 'Офлайн касса'], 'agg' => ['Aggregators', 'Агрегаторлар'], 'net' => ['Network', 'Желі']];
		return isset($n[$m]) ? self::w($n[$m][0], $n[$m][1]) : $m;
	}

	public static function lock_html($why) {
		$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
		if ($why === 'expired') { $h = self::w('Plan expired', 'Жазылым мерзімі өтті'); $p = self::w('Plan expired text', 'Жұмысты жалғастыру үшін жазылымды төлеңіз. Деректеріңіз сақтаулы.'); }
		else { $h = self::w('Plan module missing', 'Бұл модуль тарифіңізге кірмейді'); $p = self::mod_name($why) . ' · ' . self::w('Plan upgrade text', 'Тарифті ауыстырсаңыз, бірден ашылады.'); }
		$home = PLAN_SITE === 'adm' && $why !== 'expired' && $why !== 'adm' ? '<a href="/" style="display:block;margin-top:14px;color:#545a56">' . $e(self::w('Back', 'Артқа')) . '</a>' : '';
		return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $e($h) . '</title></head>'
			. '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f7f8f6;font-family:Nunito,system-ui,sans-serif;color:#1c1f1d">'
			. '<div style="max-width:420px;margin:16px;padding:28px;background:#fff;border:1px solid #e6e8e4;border-radius:16px;text-align:center">'
			. '<div style="font-size:18px;font-weight:700;margin-bottom:8px">' . $e($h) . '</div>'
			. '<div style="font-size:14px;color:#767c78;margin-bottom:18px">' . $e($p) . '</div>'
			. '<a href="' . $e(self::pay_url()) . '" style="display:inline-block;padding:12px 22px;border-radius:12px;background:#0c8f59;color:#fff;font-weight:700;text-decoration:none">' . $e(self::w('Pay', 'Төлеу')) . '</a>'
			. $home
			. '<a href="/exit.php" style="display:block;margin-top:14px;color:#08794b;font-weight:600">' . $e(self::w('Sign out', 'Шығу')) . '</a></div></body></html>';
	}

	public static function pay_url() { return PLAN_PAY_URL !== '' ? PLAN_PAY_URL : '/pay/'; }

	private static function w($k, $kz) { return class_exists('t', false) && method_exists('t', 'w') ? t::w($k, $kz) : $kz; }

	// Жоғарыдағы жіңішке жолақ. Ештеңені жаппайды.
	public static function banner() {
		if (self::is_free()) return '';
		$st = self::state();
		$msg = '';
		if (self::$sub && !self::can(PLAN_SITE)) $msg = self::w('Plan module missing', 'Бұл модуль тарифіңізге кірмейді');
		if ($st === 'warn') $msg = (self::$days ? sprintf(self::w('Plan ends in %d days', 'Жазылым %d күнде бітеді'), self::$days) : self::w('Plan ends today', 'Жазылым бүгін бітеді')) . ($msg ? ' · ' . $msg : '');
		elseif ($st === 'grace') {
			// grace: жабуға дейін қалған күн (3 күн)
			$left = 3 + (int)self::$days;
			$msg = self::w('Plan expired', 'Жазылым мерзімі өтті') . (self::on() ? ' · ' . ($left ? sprintf(self::w('Plan closes in %d days', '%d күннен соң жабылады'), $left) : self::w('Plan closes tomorrow', 'Ертең жабылады')) : '') . ($msg ? ' · ' . $msg : '');
		}
		elseif ($st === 'expired') $msg = self::w('Plan expired', 'Жазылым мерзімі өтті') . ($msg ? ' · ' . $msg : '');
		if ($msg === '') return '';
		$bg = $st === 'warn' ? '#fff4d6' : ($st === 'active' ? '#e8f1fb' : '#fde4e4');
		$cl = $st === 'warn' ? '#7a5400' : ($st === 'active' ? '#1f4f7a' : '#8a1f1f');
		// Жолақ экранның үстінде бекітулі (30px). Бет пен fixed мәзірлер (.aheader, .pmenu) сонша төмен түседі.
		return '<style>body{padding-top:30px}.aheader,.pmenu{margin-top:30px}'
			. '.plan_bar{position:fixed;top:0;left:0;right:0;z-index:99990;height:30px;box-sizing:border-box;display:flex;gap:12px;align-items:center;justify-content:center;padding:0 12px;background:' . $bg . ';color:' . $cl . ';font:600 13px/30px system-ui,sans-serif;white-space:nowrap}'
			. '.plan_bar span{overflow:hidden;text-overflow:ellipsis}.plan_bar a{color:inherit;text-decoration:underline;flex:none}'
			. '@media(max-width:600px){.plan_bar{font-size:12px;justify-content:space-between}}</style>'
			. '<div class="plan_bar"><span>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</span>'
			. '<a href="' . htmlspecialchars(self::pay_url(), ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars(self::w('Pay', 'Төлеу'), ENT_QUOTES, 'UTF-8') . '</a></div>';
	}
}

}
