<? include "../config/core.php";

	if (!$user_id) { header('location: /'); exit; }

	// Оплата: компанияның тарифі, мерзімі, төлем QR/сілтемесі, чекті WhatsApp-қа жіберу (config/pay.php).
	// Тарифтерді толық салыстыру — тек админде (adm /pay/).
	function pw($key, $kz) { return t::w($key, $kz); }
	$pay_qr = $pay_link = $pay_wa = '';
	@include "../config/pay.php";
	$cmp = (int)$company;
	$c = mysqli_fetch_assoc(db::query("select id, name from company where id = '$cmp'"));

	$st = plan::state();
	$sub = plan::$sub;
	$cur_name = (string)(plan::$tariff['name'] ?? '');
	if (plan::$trial) {
		$cur_name = pw('Plan free', 'Free') . ' · ' . sprintf(pw('Plan free days', t::w('k:%d күн тегін', '%d күн тегін')), 14);
	}
	$days = plan::$days;
	$st_txt = ['active' => pw('Active', t::w('k:Белсенді', 'Белсенді')), 'warn' => pw('Ends soon', t::w('k:Жақында бітеді', 'Жақында бітеді')), 'grace' => pw('Expired', t::w('k:Мерзімі өтті', 'Мерзімі өтті')),
		'expired' => pw('Expired', t::w('k:Мерзімі өтті', 'Мерзімі өтті')), 'none' => pw('Not connected', t::w('k:Қосылмаған', 'Қосылмаған'))][$st];
	if ($days === null) $days_txt = '—';
	elseif ($days > 0) $days_txt = sprintf(pw('%d days left', t::w('k:%d күн қалды', '%d күн қалды')), $days);
	elseif ($days == 0) $days_txt = pw('Last day today', t::w('k:Бүгін соңғы күн', 'Бүгін соңғы күн'));
	else $days_txt = sprintf(pw('%d days overdue', t::w('k:%d күн өтті', '%d күн өтті')), -$days);

	$qr_src = '';
	if ($pay_qr !== '' && (preg_match('~^https?://~i', $pay_qr) || is_file($_SERVER['DOCUMENT_ROOT'] . '/' . ltrim($pay_qr, '/')))) $qr_src = $pay_qr;
	$link_ok = $pay_link !== '' && preg_match('~^https?://~i', $pay_link);
	$wa = preg_replace('/\D/', '', (string)$pay_wa);
	if (strlen($wa) == 11 && $wa[0] == '8') $wa = '7' . substr($wa, 1);
	$wa_show = strlen($wa) == 11 ? '8 (' . substr($wa, 1, 3) . ') ' . substr($wa, 4, 3) . '-' . substr($wa, 7, 2) . '-' . substr($wa, 9, 2) : $wa;
	$wa_url = $wa ? 'https://wa.me/' . $wa . '?text=' . rawurlencode(t::w('k:Сәлеметсіз бе, Berik Duken төлемінің чегін жіберемін. Компания: ', 'Сәлеметсіз бе, Berik Duken төлемінің чегін жіберемін. Компания: ') . (string)@$c['name']) : '';
	$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

	// site setting
	$menu_name = 'pay';
	$page_name = pw('Plan payment', t::w('k:Тариф төлемі', 'Тариф төлемі'));
	$css = ['pay'];
	$js = [];
?>
<? include "../block/header.php"; ?>

	<div class="flex_clm_rev">
		<div class="bl_c">
			<div class="pay_page pay_st_<?=$st?>">
				<h1 class="pay_title"><?=$h($page_name)?></h1>

				<div class="pay_box">
					<div class="pay_box_h"><span><?=pw('Your plan', t::w('k:Сіздің тарифіңіз', 'Сіздің тарифіңіз'))?></span><span class="pay_badge"><?=$h($st_txt)?></span></div>
					<? if (!$sub): ?>
						<p class="pay_mut"><?=pw('The subscription is not connected yet. Pay and send the receipt, we will connect it.', t::w('k:Жазылым әлі қосылмаған. Төлеп, чекті жіберіңіз, біз қосып береміз.', 'Жазылым әлі қосылмаған. Төлеп, чекті жіберіңіз, біз қосып береміз.'))?></p>
					<? else: ?>
						<div class="pay_kpi">
							<div><small><?=pw('Tariff', t::w('k:Тариф', 'Тариф'))?></small><b><?=$h($cur_name ?: '—')?></b></div>
							<div><small><?=pw('Paid until', t::w('k:Төленген мерзім', 'Төленген мерзім'))?></small><b><?=date('d.m.Y', strtotime($sub['paid_until']))?></b></div>
							<div><small><?=pw('Days left', t::w('k:Қалған күн', 'Қалған күн'))?></small><b><?=$h($days_txt)?></b></div>
						</div>
					<? endif ?>
				</div>

				<div class="pay_box">
					<div class="pay_box_h"><span><?=pw('Payment', t::w('k:Төлем', 'Төлем'))?></span></div>
					<div class="pay_grid">
						<div class="pay_qr">
							<? if ($qr_src): ?><img src="<?=$h($qr_src)?>" alt="QR" loading="lazy">
							<? else: ?><div class="pay_ph"><i class="fal fa-qrcode"></i><span><?=pw('QR code will be added soon', t::w('k:QR код жақында қосылады', 'QR код жақында қосылады'))?></span></div><? endif ?>
						</div>
						<div class="pay_info">
							<p><?=pw('Scan the QR code or open the payment link. Specify your company name in the comment.', t::w('k:QR кодты сканерлеңіз не төлем сілтемесін ашыңыз. Түсініктемеге компания атауын жазыңыз.', 'QR кодты сканерлеңіз не төлем сілтемесін ашыңыз. Түсініктемеге компания атауын жазыңыз.'))?></p>
							<? if ($link_ok): ?><a class="pay_btn pay_kaspi" href="<?=$h($pay_link)?>" target="_blank" rel="noopener"><i class="fal fa-external-link"></i> <?=pw('Pay via Kaspi', t::w('k:Kaspi арқылы төлеу', 'Kaspi арқылы төлеу'))?></a>
							<? else: ?><span class="pay_btn pay_off"><i class="fal fa-link"></i> <?=pw('Payment link will be added soon', t::w('k:Төлем сілтемесі жақында қосылады', 'Төлем сілтемесі жақында қосылады'))?></span><? endif ?>
							<? if ($wa_url): ?>
								<div class="pay_wa">
									<p><b><?=pw('After paying, send the receipt to WhatsApp', t::w('k:Төлегеннен кейін чекті WhatsApp-қа жіберіңіз', 'Төлегеннен кейін чекті WhatsApp-қа жіберіңіз'))?>:</b> <?=$h($wa_show)?>. <?=pw('We will extend the subscription after checking it.', t::w('k:Тексерген соң жазылымды ұзартамыз.', 'Тексерген соң жазылымды ұзартамыз.'))?></p>
									<a class="pay_btn pay_wa_btn" href="<?=$h($wa_url)?>" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> <?=pw('Send receipt on WhatsApp', t::w('k:Чекті WhatsApp-қа жіберу', 'Чекті WhatsApp-қа жіберу'))?></a>
								</div>
							<? endif ?>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>

<? include "../block/footer.php"; ?>
