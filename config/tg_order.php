<?php
// Тапсырыс туралы Telegram хабары, базадағы жазбадан құрылады.
// Қазір Windows касса программасының (офлайн касса) заказдары үшін: api/sync/push.php серверге
// жаңа заказ алғаш келгенде шақырады. Программада Telegram токені жоқ (sys_setting кассаға тартылмайды),
// сондықтан хабар тек серверден, бір рет кетеді. Веб касса өз хабарын cashbox/get.php-да жібереді.
// Байланыс: mysqli db::$connect. PHP 7.4 және 8.1.
require_once __DIR__.'/sys_set.php';

if (!function_exists('tg_order_send')) {

	function tg_order_q($sql) { return mysqli_query(db::$connect, $sql); }
	function tg_order_row($sql) { $q = tg_order_q($sql); return $q ? mysqli_fetch_assoc($q) : null; }

	// $id — retail_orders.id (серверде). $note — хабар соңына қосымша жол (бос болуы мүмкін)
	function tg_order_text($id, $note = '') {
		$id = (int)$id;
		$o = tg_order_row("SELECT * FROM retail_orders WHERE id = '$id' LIMIT 1");
		if (!$o) return '';
		$tg = function ($v) { return htmlspecialchars(trim(strip_tags((string)$v)), ENT_QUOTES, 'UTF-8'); };
		$sum = function ($v) { return number_format((int)$v, 0, '', ' ').' тг'; };
		$g = function ($k) use ($o) { return array_key_exists($k, $o) ? $o[$k] : null; };
		$type_names = [1 => 'Жеткізу', 2 => 'Өзімен', 3 => 'Сервис', 4 => 'Кафе'];
		$pm_names = ['transfer' => 'Аударым', 'qr' => 'Kaspi QR', 'cash' => 'Қолма-қол', 'red' => 'RED', 'mix' => 'Аралас', 'mixed' => 'Аралас', 'unpaid' => 'Төленбеген'];

		$cmp = (int)$o['company_id'];
		$branch_name = '';
		$bc = tg_order_row("SELECT count(*) c FROM company_branch WHERE company_id = '$cmp'");
		if ((int)@$bc['c'] > 1) $branch_name = (string)@tg_order_row("SELECT name FROM company_branch WHERE id = '".(int)$o['branch_id']."'")['name'];

		$items = ''; $items_sum = 0;
		$q = tg_order_q("SELECT op.*, p.name_kz, p.name_ru FROM retail_orders_products op LEFT JOIN product p ON p.id = op.product_id WHERE op.order_id = '$id' ORDER BY op.ins_dt, op.id");
		if ($q) while ($p = mysqli_fetch_assoc($q)) {
			$line = (int)$p['price'] * (int)$p['quantity'];
			$items_sum += $line;
			$items .= "• ".$tg($p['name_kz'] ?: $p['name_ru']).": ".((float)@$p['weight'] > 0 ? rtrim(rtrim(number_format((float)$p['weight'], 3, ',', ''), '0'), ',')." кг" : (int)$p['quantity']." × ".$sum($p['price']))." = ".$sum($line)."\n";
		}

		$type = (int)$g('order_type');
		$phone = preg_replace('/\D+/', '', (string)$g('phone'));
		if (strlen($phone) == 10) $phone = '8'.$phone;
		// Точка белгісі «#Y-12» (ортақ нөмірде, order_num_mode = 1, белгі жоқ)
		$pfx = '';
		$br_c = tg_order_row("SELECT code FROM company_branch WHERE id = '".(int)$o['branch_id']."'");
		if ($br_c && trim((string)$br_c['code']) !== '') {
			$mcol = tg_order_q("SHOW COLUMNS FROM company LIKE 'order_num_mode'");
			$mode = ($mcol && mysqli_num_rows($mcol)) ? (int)@tg_order_row("SELECT order_num_mode m FROM company WHERE id = '$cmp'")['m'] : 0;
			if ($mode != 1) $pfx = trim((string)$br_c['code']);
		}
		$txt = "<b>Тапсырыс:</b> #".$tg($pfx.$o['number'])."\n";
		$info = [
			'Точка'     => $branch_name,
			'Формат'    => ($type_names[$type] ?? '').($type == 3 && trim((string)$g('service')) !== '' ? ' ('.$g('service').')' : ''),
			'Телефон'   => strlen($phone) > 4 ? $phone : '',
			'Адрес'     => $g('address'),
			'Этаж, кв'  => $g('floor_apt'),
			'Қосымша'   => $g('additional'),
			'Предзаказ' => $g('preorder_dt'),
		];
		foreach ($info as $k => $v) if (trim((string)$v) !== '' && $v !== '0') $txt .= "<b>$k:</b> ".$tg($v)."\n";

		if ($items) $txt .= "\n<b>Тауарлар:</b>\n".$items;
		if (trim((string)$g('gift_name')) !== '') $txt .= "🎁 <b>Сыйлық:</b> ".$tg($g('gift_name'))."\n";

		$txt .= "\n";
		if ($items_sum) $txt .= "<b>Тауар сомасы:</b> ".$sum($items_sum)."\n";
		if ((int)$g('pay_delivery')) $txt .= "<b>Жеткізу:</b> ".$sum($g('pay_delivery'))."\n";
		if ((int)$g('pay_red')) $txt .= "<b>RED:</b> ".$sum($g('pay_red'))."\n";
		if ((int)$g('promo_discount')) {
			$pct = rtrim(rtrim(number_format((float)$g('promo_percent'), 2, '.', ''), '0'), '.');
			$txt .= "<b>Акция (".$tg(trim((string)$g('promo_name')).' −'.$pct.'%')."):</b> −".$sum($g('promo_discount'))."\n";
		}
		if ((int)$g('gift_discount')) $txt .= "<b>Сыйлық жеңілдігі:</b> −".$sum($g('gift_discount'))."\n";
		if ((int)$g('pay_cashback')) $txt .= "<b>Кэшбэкпен:</b> −".$sum($g('pay_cashback'))."\n";
		$txt .= "<b>Жалпы:</b> ".$sum($o['total'])."\n";

		$pay = '';
		$pp = (string)$g('prepay_method');
		if ((int)$g('pay_prepay')) $pay .= "<b>Предоплата:</b> ".$sum($g('pay_prepay')).(isset($pm_names[$pp]) ? ' ('.$pm_names[$pp].')' : '')."\n";
		if ((int)$g('pay_transfer')) $pay .= "<b>Аударым:</b> ".$sum($g('pay_transfer'))."\n";
		if ((int)$g('pay_qr')) $pay .= "<b>Kaspi QR:</b> ".$sum($g('pay_qr'))."\n";
		if ((int)$g('pay_cash')) $pay .= "<b>Қолма-қол:</b> ".$sum($g('pay_cash'))."\n";
		$pm = (string)$g('payment_method');
		if (isset($pm_names[$pm])) $pay .= "<b>Төлем түрі:</b> ".$pm_names[$pm]."\n";
		if ($pay) $txt .= "\n".$pay;
		if ($note !== '') $txt .= "\n".$tg($note);
		return $txt;
	}

	// Компанияның тапсырыс тобына жібереді (company.chat_send = 1 болса). true — жіберілді
	function tg_order_send($id, $note = '') {
		$id = (int)$id;
		$o = tg_order_row("SELECT company_id, branch_id FROM retail_orders WHERE id = '$id' LIMIT 1");
		if (!$o) return false;
		$cmp = tg_order_row("SELECT id, chat_id, chat_send FROM company WHERE id = '".(int)$o['company_id']."' LIMIT 1");
		if ($cmp && class_exists('bt')) $cmp = bt::ot((int)$cmp['id'], (int)$o['branch_id'], $cmp); // 2+ точка: точканың тобы
		if (!$cmp || (int)$cmp['chat_send'] != 1 || trim((string)$cmp['chat_id']) === '') return false;
		$token = sys_set('tg_token');
		if ($token === '' || !function_exists('curl_init')) return false;
		$txt = tg_order_text($id, $note);
		if ($txt === '') return false;
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, "https://api.telegram.org/bot{$token}/sendMessage");
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
		curl_setopt($ch, CURLOPT_TIMEOUT, 15);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, ['chat_id' => $cmp['chat_id'], 'parse_mode' => 'html', 'text' => $txt]);
		$r = curl_exec($ch);
		$err = curl_errno($ch) ? curl_error($ch) : '';
		curl_close($ch);
		if ($err !== '') { error_log('telegram (tg_order): '.$err); return false; }
		$j = json_decode((string)$r, true);
		return is_array($j) && !empty($j['ok']);
	}
}
