<? // Сату тізімі: сүзгі, кесте жолдары, ақпарат панелі. БҰЛ ФАЙЛ adm.duken.c/orders/ және pos.duken.c/orders/ ішінде БІРДЕЙ (cmp).
	// Сайтқа тән нәрсе config/sl_site.php-де: SL_RETURN_URL (қайтару беті), SL_CAN_PAY (төленбегенді «Төледі» дегізу).
	require_once __DIR__.'/../config/sl_site.php';
	if (!class_exists('roles')) require_once __DIR__.'/../config/roles.php';
	require_once __DIR__.'/tot.php';
	require_once __DIR__.'/../config/unit.php';

	class sl {
		public static function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
		public static function m($v) { return or_money($v); }
		// Сан: 1,2 / 3
		public static function n($v, $d = 3) { return str_replace('.', ',', rtrim(rtrim(number_format((float)$v, $d, '.', ''), '0'), '.')) ?: '0'; }
		public static function pm_names() { return ['cash' => t::w('Cash', 'Қолма-қол'), 'qr' => 'Kaspi QR', 'transfer' => t::w('Card / transfer', 'Карта / аударым'), 'mixed' => t::w('Mixed', 'Аралас'), 'mix' => t::w('Mixed', 'Аралас'), 'red' => 'RED', 'unpaid' => t::w('Unpaid', 'Төленбеген'), 'debt' => t::w('Debt', 'Қарыз')]; }

		// Жұмыс күні (06:00-ден): бүгінгі күн
		public static function today() { return date('Y-m-d', time() - 6 * 3600); }

		// GET -> сүзгі мәндері + WHERE. $opt: company, paid_only (кассада тек төленгені), branch (мәжбүрлі точка)
		public static function where(array $get, array $opt) {
			$company = (int)$opt['company'];
			$dre = '/^\d{4}-\d{2}-\d{2}$/';
			$d1 = preg_match($dre, (string)@$get['d1']) ? $get['d1'] : '';
			$d2 = preg_match($dre, (string)@$get['d2']) ? $get['d2'] : '';
			if (!$d1 && !$d2) $d1 = $d2 = self::today();
			if (!$d1) $d1 = $d2; if (!$d2 || $d2 < $d1) $d2 = $d1;
			$f = ['d1' => $d1, 'd2' => $d2, 'cashier' => (int)@$get['cashier'], 'q' => trim(mb_substr(strip_tags((string)@$get['q']), 0, 30)),
				'pm' => in_array(@$get['pm'], ['cash', 'qr', 'transfer', 'mixed', 'debt', 'unpaid'], true) ? $get['pm'] : '',
				'ss' => in_array(@$get['ss'], ['paid', 'ret', 'returned', 'partial', 'debt', 'refused'], true) ? $get['ss'] : '',
				'status' => in_array((int)@$get['status'], [4, 5], true) ? (int)$get['status'] : 0,
				'branch' => (int)(@$opt['branch'] ?: @$get['branch'])];
			$s = date('Y-m-d 06:00:00', strtotime($d1)); $e = date('Y-m-d 06:00:00', strtotime($d2.' +1 day'));
			// Чек коды (032, 14 сан, 9-дан басталады): күн сүзгісі қолданылмайды — сканерлеген чек қай күні болса да табылады
			$q_rc = preg_replace('/\D+/', '', $f['q']);
			$q_rc = strlen($q_rc) == 14 && $q_rc[0] === '9' ? $q_rc : '';
			$w = ($q_rc !== '' ? "1" : "ins_dt BETWEEN '$s' and '$e'")." and company_id = '$company'";
			if ($f['status']) $w .= " and order_status = '".$f['status']."'";
			if ($f['branch']) $w .= " and branch_id = '".$f['branch']."'";
			// ашық (төленбеген) себет тауарсыз тізімде шықпайды; кассада тек төленгені
			$w .= !empty($opt['paid_only']) ? " and paid = 1" : " and (paid = 1 or exists (select 1 from retail_orders_products ep where ep.order_id = retail_orders.id))";
			$rr_sum = "(select ifnull(sum(rr.total), 0) from retail_return rr where rr.order_id = retail_orders.id)";
			$rr_open = "exists (select 1 from retail_orders_products op where op.order_id = retail_orders.id and op.quantity - ifnull((select sum(ri.qty) from retail_return_item ri where ri.order_product_id = op.id), 0) > 0.0001)"; // қайтарылмаған жол бар (саны бөлшек)
			if ($f['cashier']) $w .= " and user_id = '".$f['cashier']."'";
			if ($f['pm']) $w .= " and payment_method = '".$f['pm']."'";
			if ($f['ss'] == 'debt') $w .= " and debt_sum > 0";
			elseif ($f['ss'] == 'refused') $w .= " and order_status = 5";
			elseif ($f['ss'] == 'ret') $w .= " and $rr_sum > 0"; // кез келген қайтаруы бар сатылым (толық не жартылай)
			elseif ($f['ss'] == 'returned') $w .= " and $rr_sum > 0 and ($rr_sum >= total or not $rr_open)";
			elseif ($f['ss'] == 'partial') $w .= " and $rr_sum > 0 and $rr_sum < total and $rr_open";
			elseif ($f['ss'] == 'paid') $w .= " and paid = 1 and number is not null and debt_sum = 0 and (order_status is null or order_status <> 5) and $rr_sum = 0";
			if ($f['q'] !== '') {
				$qd = preg_replace('/\D+/', '', $f['q']);
				if (strlen($qd) == 11 && in_array($qd[0], ['7', '8'])) $qd = substr($qd, 1);
				$qc = [];
				if ($q_rc !== '') $qc[] = "rcode = '$q_rc'"; // чек коды
				elseif (preg_match('/^(\d{1,2})-(\d{1,4})$/', trim($f['q']), $qm)) $qc[] = "substr(rcode, 8, 6) = '".sprintf('%02d%04d', $qm[1], $qm[2])."'"; // қысқа түрі «07-0042» (сол күндер ішінде)
				elseif ($qd !== '' && strlen($qd) <= 9) $qc[] = "number = '".(int)$qd."'"; // ескі чек нөмірі (точка белгісі алынып тасталады)
				if (strlen($qd) >= 4 && $q_rc === '') $qc[] = "phone like '%$qd%'";
				$w .= $qc ? " and (".implode(' or ', $qc).")" : " and 0";
			}
			return [$f, $w];
		}

		// Тізім: жолдар + қайтарулар (order_id => ['t','rf']) + қайтарылмаған жолы барлар + тауар саны
		public static function load($w) {
			$rows = []; $q = db::query("select * from retail_orders where $w order by (number is null) desc, number desc, id desc limit 500");
			while ($q && $r = mysqli_fetch_assoc($q)) $rows[] = $r;
			$ret = []; $open = []; $cnt = [];
			if ($rows) {
				$ids = implode(',', array_map(function ($r) { return (int)$r['id']; }, $rows));
				$rq = db::query("select order_id, sum(total) t, sum(refund_sum) rf from retail_return where order_id in ($ids) group by order_id");
				while ($rq && $x = mysqli_fetch_assoc($rq)) $ret[(int)$x['order_id']] = $x;
				$oq = db::query("select op.order_id from retail_orders_products op where op.order_id in ($ids) and op.quantity - ifnull((select sum(ri.qty) from retail_return_item ri where ri.order_product_id = op.id), 0) > 0.0001 group by op.order_id");
				while ($oq && $x = mysqli_fetch_row($oq)) $open[(int)$x[0]] = true;
				$cq = db::query("select order_id, sum(if(weight > 0, 1, quantity)) c from retail_orders_products where order_id in ($ids) group by order_id");
				while ($cq && $x = mysqli_fetch_assoc($cq)) $cnt[(int)$x['order_id']] = (float)$x['c'];
			}
			return ['rows' => $rows, 'ret' => $ret, 'open' => $open, 'cnt' => $cnt];
		}

		// Чек нөмірі: жаңа чек коды болса қысқа түрі «07-0042», әйтпесе ескі нөмір (точка белгісі + нөмір)
		public static function nlbl($o) { $c = (string)@$o['rcode']; return strlen($c) == 14 ? substr($c, 7, 2).'-'.substr($c, 9, 4) : self::code($o['branch_id']).(int)$o['number']; }
		public static function is_open($o) { return $o['number'] === null || $o['number'] === '' || !(int)$o['paid']; }

		// Бір ғана белгі: қалдырылған / бас тарту / қайтарылды / жартылай қайтарылды / төленбеген / сатылды
		public static function badge($o, $rt, $has_open) {
			if (self::is_open($o)) return ['sl_b_w', t::w('Held', 'Қалдырылған')];
			if ((int)$o['order_status'] == 5) return ['sl_b_r', t::w('Refused', 'Бас тарту')];
			$rs = or_ret_state($rt, $o['total'], $has_open);
			if ($rs == 2) return ['sl_b_r', or_ret_name(2)];
			if ($rs == 1) return ['sl_b_p', or_ret_name(1)];
			if ((string)$o['payment_method'] === 'unpaid') return ['sl_b_d', t::w('Unpaid', 'Төленбеген')];
			return ['sl_b_ok', t::w('i:Sold', 'Сатылды')];
		}

		// Қайтаруға бола ма: рұқсат (роль), төленген, бас тартылмаған, қайтарылмаған жолы бар
		public static function can_return($o, $has_open) {
			global $user_right;
			if (!class_exists('roles') || !roles::has((int)@$user_right['positions_id'], 'return')) return false;
			return !self::is_open($o) && (int)$o['order_status'] != 5 && $has_open;
		}

		// Қайтару басқа сайтта (админ -> касса) болса жаңа қойындыда ашылады
		public static function tg() { return strpos(SL_RETURN_URL, 'http') === 0 ? ' target="_blank" rel="noopener"' : ''; }

		public static function code($bid) { return fun::onum_pfx($bid); }

		// Сүзгі жолағы (екі сайтта бірдей), Berik тапсырыстар жолағының үлгісімен:
		// [‹ кезең ›] [Қайтарулар] [Қарыз] [төлем: белгілер] [Кассир: барлығы] ............ [іздеу]
		// Батырмалар — сілтеме (қалған сүзгілер URL-да сақталады), кассир — Berik bsel тізімі, кезең — bdate.js
		public static function form(array $f, array $cashiers, array $hidden = [], $view = '') { // $view: 'list' | 'card' — көрініс ауыстырғыш (тек белгі), бос болса жоқ
			$base = array_filter(['d1' => $f['d1'], 'd2' => $f['d2'], 'cashier' => $f['cashier'] ?: '', 'pm' => $f['pm'], 'ss' => $f['ss'], 'q' => $f['q']] + $hidden, function ($v) { return (string)$v !== '' && (string)$v !== '0'; });
			$u = function (array $set) use ($base) { $q = array_filter(array_merge($base, $set), function ($v) { return (string)$v !== '' && (string)$v !== '0'; }); return self::h('?'.http_build_query($q)); };
			$days = (int)round((strtotime($f['d2']) - strtotime($f['d1'])) / 86400) + 1;
			$sh = function ($n) use ($f) { return ['d1' => date('Y-m-d', strtotime($f['d1'].' '.$n.' day')), 'd2' => date('Y-m-d', strtotime($f['d2'].' '.$n.' day'))]; };
			$nx = $f['d2'] < self::today();
			$h = '<form class="sl_f" method="get" action="">';
			foreach ($base as $k => $v) if (!in_array($k, ['d1', 'd2', 'cashier', 'q'], true)) $h .= '<input type="hidden" name="'.self::h($k).'" value="'.self::h($v).'">';
			$h .= '<div class="sl_dt_box"><a class="sl_dn" href="'.$u($sh(-$days)).'" title="'.self::h(t::w('Previous', 'Алдыңғы')).'" aria-label="'.self::h(t::w('Previous period', 'Алдыңғы кезең')).'"><i class="far fa-angle-left"></i></a>'
				.'<div class="bdr sl_per" data-submit><input type="date" name="d1" value="'.self::h($f['d1']).'" aria-label="'.self::h(t::w('From', 'Бастап')).'"><input type="date" name="d2" value="'.self::h($f['d2']).'" aria-label="'.self::h(t::w('To', 'Дейін')).'"></div>'
				.($nx ? '<a class="sl_dn" href="'.$u($sh('+'.$days)).'" title="'.self::h(t::w('Next (date)', 'Келесі')).'" aria-label="'.self::h(t::w('Next period', 'Келесі кезең')).'"><i class="far fa-angle-right"></i></a>' : '<span class="sl_dn sl_dn_off"><i class="far fa-angle-right"></i></span>').'</div>';
			$ret = in_array($f['ss'], ['ret', 'returned', 'partial'], true);
			$h .= '<a class="sl_tg'.($ret ? ' sl_tg_act' : '').'" href="'.$u(['ss' => $ret ? '' : 'ret']).'"><i class="fal fa-undo"></i> '.t::h('Returns', 'Қайтарулар').'</a>';
			$h .= '<a class="sl_tg sl_tg_r'.($f['ss'] == 'debt' ? ' sl_tg_act' : '').'" href="'.$u(['ss' => $f['ss'] == 'debt' ? '' : 'debt']).'"><i class="fal fa-wallet"></i> '.t::h('Debt', 'Қарыз').'</a>';
			$pms = ['' => ['fa-th-large', t::w('All', 'Барлығы')], 'cash' => ['fa-money-bill-wave', t::w('Cash', 'Қолма-қол')], 'qr' => ['fa-qrcode', 'Kaspi QR'], 'transfer' => ['fa-credit-card', t::w('Card', 'Карта')], 'mixed' => ['fa-layer-group', t::w('Mixed', 'Аралас')]];
			$pi = array_search($f['pm'], array_keys($pms), true);
			$h .= '<div class="sl_seg" style="--i:'.(int)($pi === false ? 0 : $pi).'" role="group" aria-label="'.self::h(t::w('Payment type', 'Төлем түрі')).'"><span class="sl_seg_sl"'.($pi === false ? ' hidden' : '').'></span>';
			foreach ($pms as $k => $p) $h .= '<a class="sl_seg_i'.((string)$f['pm'] === (string)$k ? ' sl_seg_act' : '').'" href="'.$u(['pm' => $k]).'" data-tip="'.self::h($p[1]).'" aria-label="'.self::h($p[1]).'"><i class="fal '.$p[0].'" aria-hidden="true"></i></a>';
			$h .= '</div>';
			$h .= '<select name="cashier" class="sl_sel" aria-label="'.self::h(t::w('Cashier', 'Кассир')).'"><option value="">'.self::h(t::w('Cashier: all', 'Кассир: барлығы')).'</option>';
			foreach ($cashiers as $k => $n) $h .= '<option value="'.(int)$k.'"'.((int)$f['cashier'] === (int)$k ? ' selected' : '').'>'.self::h($n).'</option>';
			$h .= '</select>';
			$on = $f['cashier'] || $f['pm'] || $f['ss'] || (string)$f['q'] !== '' || $f['d1'] !== self::today() || $f['d2'] !== self::today();
			if ($on) $h .= '<a class="sl_rs" href="?'.self::h(http_build_query(array_filter($hidden, function ($v) { return (string)$v !== '' && (string)$v !== '0'; }))).'" title="'.self::h(t::w('Clear filter', 'Сүзгіні тазалау')).'"><i class="far fa-times"></i><span>'.self::h(t::w('Clear', 'Тазалау')).'</span></a>';
			if ($view) $h .= '<div class="sl_seg sl_vw" style="--i:'.($view == 'card' ? 1 : 0).'" role="group" aria-label="'.self::h(t::w('View', 'Көрініс')).'"><span class="sl_seg_sl"></span>'
				.'<button type="button" class="sl_seg_i sl_vw_i'.($view == 'list' ? ' sl_seg_act' : '').'" data-v="list" data-tip="'.self::h(t::w('List', 'Тізім')).'" aria-label="'.self::h(t::w('List', 'Тізім')).'"><i class="far fa-list" aria-hidden="true"></i></button>'
				.'<button type="button" class="sl_seg_i sl_vw_i'.($view == 'card' ? ' sl_seg_act' : '').'" data-v="card" data-tip="'.self::h(t::w('Card view', 'Карточка')).'" aria-label="'.self::h(t::w('Card view', 'Карточка')).'"><i class="far fa-th-large" aria-hidden="true"></i></button></div>';
			$h .= '<label class="sl_q"><button type="submit" class="sl_qb" aria-label="'.self::h(t::w('c2 Search', 'Іздеу')).'"><i class="far fa-search"></i></button><input type="search" name="q" value="'.self::h($f['q']).'" placeholder="'.self::h(t::w('Receipt, phone', 'Чек, телефон')).'" aria-label="'.self::h(t::w('Receipt No. or phone', 'Чек № не телефон')).'"></label>';
			$h .= '</form>';
			return $h;
		}

		public static function cashiers($company) {
			$out = [];
			foreach (stk::all("select distinct u.id, u.name, u.surname from company_staff s join user u on u.id = s.user_id where s.company_id = ? order by u.name", [(int)$company]) as $cu) $out[(int)$cu['id']] = trim($cu['name'].' '.$cu['surname']) ?: '#'.(int)$cu['id'];
			return $out;
		}

		// Кесте. $d — load() нәтижесі, $cashiers — [id => ат]
		public static function table(array $d, array $cashiers) {
			$pm_n = self::pm_names(); $pm_short = ['cash' => t::w('Cash', 'Қолма-қол'), 'qr' => 'Kaspi QR', 'transfer' => t::w('Card', 'Карта')];
			$h = '<div class="sl_tw"><table class="sl_t"><thead><tr><th>№</th><th>'.t::h('Date', 'Күні').'</th><th>'.t::h('Cashier', 'Кассир').'</th><th>'.t::h('Client', 'Клиент').'</th><th>'.t::h('Payment', 'Төлем').'</th><th class="sl_r">'.t::h('Qty', 'Саны').'</th><th class="sl_r">'.t::h('Amount', 'Сома').'</th><th>'.t::h('State', 'Күйі').'</th><th class="sl_act"></th></tr></thead><tbody>';
			foreach ($d['rows'] as $o) {
				$id = (int)$o['id']; $draft = $o['number'] === null || $o['number'] === ''; $rt = (int)@$d['ret'][$id]['t']; $ho = isset($d['open'][$id]);
				$bd = self::badge($o, $rt, $ho);
				$pm = (string)$o['payment_method'];
				if ($pm == 'mixed' || $pm == 'mix') { $pp = []; foreach ($pm_short as $k => $n) if ((int)@$o['pay_'.$k] > 0) $pp[] = $n.' '.self::m($o['pay_'.$k]); $pm_t = implode(' · ', $pp); }
				else $pm_t = $pm_n[$pm] ?? $pm;
				if ((int)$o['debt_sum'] > 0 && $pm != 'debt') $pm_t = trim($pm_t.' · '.t::w('Debt', 'Қарыз').' '.self::m($o['debt_sum']), ' ·');
				$ph = trim((string)$o['phone']);
				$h .= '<tr class="sl_row_o" data-oid="'.$id.'" tabindex="0">'
					.'<td class="sl_n">'.($draft ? '<i class="fal fa-pen"></i>' : self::h(self::nlbl($o))).'</td>'
					.'<td class="sl_dt">'.self::h(date('d.m.Y', strtotime($o['ins_dt']))).' <b>'.self::h(date('H:i', strtotime($o['ins_dt']))).'</b></td>'
					.'<td>'.self::h($cashiers[(int)$o['user_id']] ?? '—').'</td>'
					.'<td>'.($ph !== '' ? '<span class="fr_phone">'.self::h($ph).'</span>' : '<span class="sl_mut">—</span>').'</td>'
					.'<td class="sl_pm">'.self::h($pm_t ?: '—').'</td>'
					.'<td class="sl_r">'.self::h(self::n(@$d['cnt'][$id])).'</td>'
					.'<td class="sl_r sl_sum">'.self::m($o['total']).'</td>'
					.'<td><span class="sl_b '.$bd[0].'">'.self::h($bd[1]).'</span></td>'
					.'<td class="sl_act"><span class="sl_acts">'
					.($draft ? '<span class="sl_a sl_a_off"></span>' : '<a class="sl_a" href="/orders/order_print.php?orderID='.$id.'" target="_blank" rel="noopener" title="'.t::h('Print the receipt', 'Чекті басу').'"><i class="far fa-print"></i></a>')
					.(self::can_return($o, $ho) ? '<a class="sl_a" href="'.self::h(SL_RETURN_URL.$id).'"'.self::tg().' title="'.t::h('Return', 'Қайтару').'"><i class="far fa-undo"></i></a>' : '<span class="sl_a sl_a_off"></span>')
					.'</span></td></tr>';
			}
			return $h.'</tbody></table></div>';
		}

		// Ақпарат панелінің мазмұны (оң жақ панель). Тапсырыс таба алмаса — бос жол
		public static function panel($id, $company) {
			$o = stk::row("select * from retail_orders where id = ? and company_id = ?", [(int)$id, (int)$company]);
			if (!$o) return '<p class="sp_empty">'.t::h('Not found', 'Табылмады').'</p>';
			$id = (int)$o['id']; $pm_n = self::pm_names();
			$lines = stk::all("select op.*, coalesce(nullif(p.name_kz, ''), p.name_ru) pname, p.unit punit from retail_orders_products op left join product p on p.id = op.product_id where op.order_id = ? order by op.id", [$id]);
			$cs = $o['user_id'] ? stk::row("select name, surname from user where id = ?", [(int)$o['user_id']]) : null;
			$rets = stk::all("select r.*, u.name uname from retail_return r left join user u on u.id = r.user_id where r.order_id = ? and r.company_id = ? order by r.id", [$id, (int)$company]);
			$ritems = [];
			if ($rets) {
				$rids = implode(',', array_map(function ($r) { return (int)$r['id']; }, $rets));
				foreach (stk::all("select i.return_id, i.qty, i.sum, coalesce(nullif(p.name_kz, ''), p.name_ru) pname, p.unit punit, if(ifnull(op.weight, 0) > 0, round(i.qty * op.weight, 3), null) kg
					from retail_return_item i left join product p on p.id = i.product_id left join retail_orders_products op on op.id = i.order_product_id where i.return_id in ($rids) order by i.id") as $ri) $ritems[(int)$ri['return_id']][] = $ri;
			}
			$rt = 0; foreach ($rets as $r) $rt += (int)$r['total'];
			$ho = (bool)stk::row("select 1 x from retail_orders_products op where op.order_id = ? and op.quantity - ifnull((select sum(ri.qty) from retail_return_item ri where ri.order_product_id = op.id), 0) > 0.0001 limit 1", [$id]);
			$bd = self::badge($o, $rt, $ho);
			$items_sum = 0; foreach ($lines as $l) $items_sum += (int)$l['price'] * (int)$l['quantity'];
			$num = self::is_open($o) && ($o['number'] === null || $o['number'] === '') ? t::w('Not saved', 'Сақталмаған') : '№ '.self::nlbl($o);
			$ph = trim((string)$o['phone']);
			$pm = (string)$o['payment_method'];

			$h = '<div class="sp" data-id="'.$id.'" data-title="'.self::h($num).'">';
			$h .= '<div class="sp_h"><span>'.self::h(date('d.m.Y H:i', strtotime($o['ins_dt']))).((string)@$o['rcode'] !== '' ? ' · <small class="sp_rc" title="'.t::h('Receipt code', 'Чек коды').'">'.self::h($o['rcode']).'</small>' : '').'</span><span class="sl_b '.$bd[0].'">'.self::h($bd[1]).'</span></div>';
			$h .= '<div class="sp_meta"><div><small>'.t::h('Cashier', 'Кассир').'</small><b>'.self::h($cs ? trim($cs['name'].' '.$cs['surname']) : '—').'</b></div>'
				.'<div><small>'.t::h('Client', 'Клиент').'</small><b>'.($ph !== '' ? '<span class="fr_phone">'.self::h($ph).'</span>' : '—').'</b></div>'
				.'<div><small>'.t::h('Payment', 'Төлем').'</small><b>'.self::h($pm_n[$pm] ?? ($pm ?: '—')).'</b></div></div>';
			$h .= '<div class="sp_sec">'.t::h('Receipt', 'Чек').'</div><div class="sp_lines">';
			foreach ($lines as $l) {
				$kg = (float)$l['weight'] > 0; $sum = (int)$l['price'] * (int)$l['quantity'];
				$ul = $kg ? un::lbl(un::frac(@$l['punit']) ? $l['punit'] : 'kg') : ''; $q = $kg ? self::n($l['weight']).' '.$ul : (int)$l['quantity'];
				$unit = $kg ? (int)round($l['price'] / (float)$l['weight']) : (int)$l['price'];
				$h .= '<div class="sp_l"><div class="sp_ln">'.self::h($l['pname'] ?: '#'.(int)$l['product_id']).'<small>'.$q.' × '.self::m($unit).($kg ? ' / '.$ul : '').'</small></div><div class="sp_ls">'.self::m($sum).'</div></div>';
			}
			if (!$lines) $h .= '<div class="sp_empty">'.t::h('No products', 'Тауар жоқ').'</div>';
			$h .= '</div><div class="sp_tot">'.or_tot_html(or_tot($o, $items_sum, $rt)).'</div>';
			if ((int)$o['debt_sum'] > 0) $h .= '<div class="sp_note">'.t::h('Amount given on credit', 'Қарызға берілген сома').': <b>'.self::m($o['debt_sum']).'</b></div>';
			if ((int)$o['order_status'] == 5 && trim((string)$o['refuse_reason']) !== '') $h .= '<div class="sp_note">'.t::h('Cancellation reason', 'Бас тарту себебі').': <b>'.self::h($o['refuse_reason']).'</b></div>';
			if ($rets) {
				$h .= '<div class="sp_sec">'.t::h('Returns', 'Қайтарулар').'</div>';
				foreach ($rets as $r) {
					$h .= '<div class="sp_ret"><div class="sp_rh"><b>№'.(int)$r['number'].'</b><span>'.self::h(date('d.m.Y H:i', strtotime($r['ins_dt']))).'</span><b class="sp_rs">−'.self::m($r['total']).'</b></div>';
					foreach ((array)@$ritems[(int)$r['id']] as $ri) $h .= '<div class="sp_ri"><span>'.self::h($ri['pname']).' × '.($ri['kg'] !== null ? self::n($ri['kg']).' '.un::lbl(un::frac(@$ri['punit']) ? $ri['punit'] : 'kg') : self::n($ri['qty'], 4)).'</span><span>'.self::m($ri['sum']).'</span></div>';
					$h .= '<div class="sp_rm">'.self::h($pm_n[$r['method']] ?? $r['method']).' · '.sprintf(t::h('returned %s', 'қайтарылды %s'), self::m($r['refund_sum'])).((int)$r['debt_off'] ? ' · '.sprintf(t::h('from debt %s', 'қарыздан %s'), self::m($r['debt_off'])) : '').($r['uname'] ? ' · '.self::h($r['uname']) : '').(trim((string)$r['reason']) !== '' ? ' · '.self::h($r['reason']) : '').'</div></div>';
				}
			}
			$h .= '<div class="sp_act">';
			if (!self::is_open($o)) $h .= '<a class="btn btn_cl" href="/orders/order_print.php?orderID='.$id.'" target="_blank" rel="noopener"><i class="far fa-print"></i> '.t::h('Print the receipt', 'Чекті басу').'</a>';
			if (self::can_return($o, $ho)) $h .= '<a class="btn" href="'.self::h(SL_RETURN_URL.$id).'"'.self::tg().'><i class="far fa-undo"></i> '.t::h('Return', 'Қайтару').'</a>';
			$h .= '</div>';
			if (SL_CAN_PAY && $pm === 'unpaid' && (int)$o['paid'] && (int)$o['order_status'] != 5) {
				$h .= '<div class="sp_sec">'.t::h('Mark paid', 'Төледі').'</div><div class="sp_pay" data-id="'.$id.'">'
					.'<button type="button" class="btn btn_cl sp_pm" data-m="cash">'.t::h('Cash', 'Қолма-қол').'</button><button type="button" class="btn btn_cl sp_pm" data-m="qr">Kaspi QR</button><button type="button" class="btn btn_cl sp_pm" data-m="transfer">'.t::h('Card / transfer', 'Карта / аударым').'</button></div>';
			}
			return $h.'</div>';
		}

		// Бет қабығы: панелдің бос қаңқасы (Berik pop_bl / pop_bl2 компоненті)
		public static function shell() {
			return '<div class="pop_bl pop_bl2 sl_pop" role="dialog" aria-modal="true"><div class="pop_bl_a sl_pop_x"></div><div class="pop_bl_c"><div class="head_c"><h4 class="sl_pt"></h4><div class="btn btn_dd sl_pop_x" title="'.t::h('Close', 'Жабу').'"><i class="fal fa-times"></i></div></div><div class="pop_bl_cl sl_pc"></div></div></div>';
		}
	}
