<? include "../config/core.php";

	// X-есеп (?x): ашық смена, жабусыз, қазіргі күйі. Z-есеп (?z=ID): жабылған смена, жабылғанда сақталған мәндер.
	// Чек тәрізді басу беті (58/80 мм): орналасуы orders/order_print.php-дағыдай, ені config/receipt.php баптауынан (?w=58 тексеру үшін).
	if (!$user_id) { header('location: /'); exit(); }
	include __DIR__.'/lib.php';
	if (!shl::ok()) { echo 'none'; exit(); }
	$h = function ($v) { return shl::h($v); };

	$is_z = isset($_GET['z']);
	if ($is_z) {
		$sh = stk::row("select * from retail_shifts where id = ? and company_id = ? and branch_id = ? and status = 'closed'", [(int)$_GET['z'], (int)$company, (int)$branch]);
		if (!$sh) { http_response_code(404); echo 'none'; exit(); }
		$end = $sh['close_dt'];
		$s = shl::ret_other($sh, $end) + [
			'cash' => (int)$sh['pay_cash'], 'qr' => (int)$sh['pay_qr'], 'transfer' => (int)$sh['pay_transfer'], 'my' => (int)$sh['totol'], 'cnt' => (int)$sh['orders_cnt'],
			'cash_ret' => (int)$sh['cash_ret'], 'opening' => (int)$sh['opening_cash'], 'in' => (int)$sh['cash_in'], 'out' => (int)$sh['cash_out'],
			'expected' => $sh['expected_cash'] === null ? (int)$sh['opening_cash'] + (int)$sh['pay_cash'] - (int)$sh['cash_ret'] + (int)$sh['cash_in'] - (int)$sh['cash_out'] : (int)$sh['expected_cash'],
		];
	} else {
		$sh = shl::cur($company, $branch, $user_id);
		if (!$sh) { header('location: /shift/'); exit(); }
		$end = date('Y-m-d H:i:s');
		$s = shl::snap($sh, $end);
	}
	$moves = shl::moves($sh['id']);
	$cashier = fun::user($sh['user_id']);
	$branch_d = fun::branch($sh['branch_id']);

	// Чек баптауы (ені, тақырып) — order_print.php-дағыдай
	require_once "../config/receipt.php";
	$rc = receipt::get($company, (int)$sh['branch_id']);
	$pw = (int)(@$_GET['w'] ?: ($rc['width'] ?: @$branch_d['print_width']));
	if ($pw != 58) $pw = 80;
	$ptitle = trim((string)$rc['rtitle']) ?: (trim((string)@$branch_d['print_title']) ?: 'Berik Duken');

	$m = function ($n) { return number_format((int)$n, 0, '', ' '); };
	$row = function ($name, $val, $bold = false) use ($h) {
		return '<tr class="tr" valign="top"><td align="left">'.($bold ? '<b>' : '').$h($name).($bold ? '</b>' : '').'</td><td align="right">'.($bold ? '<b>' : '').$val.($bold ? '</b>' : '').'</td></tr>';
	};
	$sep = '<tr class="tr_sep2"><td colspan="2"></td></tr><tr class="tr_sep1"><td colspan="2"></td></tr><tr class="tr_sep2"><td colspan="2"></td></tr>';
	$title = $h($is_z ? t::w('Z REPORT', 'Z-ЕСЕП') : t::w('i:X REPORT', 'X-ЕСЕП'));
	$diff = $is_z ? (int)$sh['diff'] : null;
?>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="/assets/css/print.css?v=<?=@filemtime('../assets/css/print.css')?>" />
<style>
	.rp_bar { display: flex; gap: 8px; margin-bottom: 8px }
	.rp_bar a, .rp_bar button { flex: 1; text-align: center; padding: 10px 6px; border: 1px solid #000; border-radius: 6px; background: #fff; color: #000; font: inherit; font-size: 14px; text-decoration: none; cursor: pointer }
	.rp_t td { padding: 2px 0 }
	.rp_sub { margin: 10px 0 2px; font-weight: 700; border-bottom: 1px dashed #000 }
	@media print { .rp_bar { display: none } .app { margin-bottom: 0 } }
</style>

<div class="rp_bar">
	<button type="button" class="rp_print" onclick="window.print()"><?=$h(t::w('Print', 'Басу'))?></button>
	<a href="/shift/"><?=$h(t::w('Back', 'Артқа'))?></a>
</div>

<div class="app p<?=$pw?> fs_<?=$h($rc['font'])?> ts_<?=$h($rc['title_size'])?>">
	<div class="head">
		<? if ($rc['logo_on'] && $rc['logo'] !== ''): ?><div class="rc_logo"><img src="<?=$h($rc['logo'])?>" style="width:<?=(int)$rc['logo_w']?>%"></div><? endif ?>
		<div class="branch_name"><?=$h($ptitle)?></div>
		<div class="pred_order"><div class="rp_title"><?=$title?></div><? if ($is_z): ?><p>Z № <?=(int)$sh['z_number']?></p><? endif ?></div>
	</div>

	<table class="rp_t">
		<tr class="tr_border"><td colspan="2"><b><?=$h(sprintf(t::w('Shift No. %d', 'Смена №%d'), (int)$sh['number']))?></b></td></tr>
		<?=$row(t::w('Cashier', 'Кассир'), $h(trim(@$cashier['name'].' '.@$cashier['surname'])))?>
		<?=$row(t::w('i:Opened', 'Ашылды'), $h(date('d.m.Y H:i', strtotime($sh['ins_dt']))))?>
		<?=$row($is_z ? t::w('Closed', 'Жабылды') : t::w('i:Now', 'Қазір'), $h(date('d.m.Y H:i', strtotime($end))))?>
		<?=$sep?>
		<?=$row(t::w('Receipts count', 'Чек саны'), (int)$s['cnt'])?>
		<?=$row(t::w('Cash', 'Қолма-қол'), $m($s['cash']))?>
		<?=$row('Kaspi QR', $m($s['qr']))?>
		<? if ($s['transfer']): ?><?=$row(t::w('Transfer', 'Аударым'), $m($s['transfer']))?><? endif ?>
		<?=$row(t::w('Grand total', 'Барлығы'), $m($s['my']), true)?>
		<?=$sep?>
		<tr><td colspan="2" class="rp_sub"><?=$h(t::w('Cash drawer', 'Кассадағы қолма-қол'))?></td></tr>
		<?=$row(t::w('Report opening cash', 'Бастапқы ақша'), $m($s['opening']))?>
		<?=$row('+ '.t::w('Cash sales', 'Қолма-қол сатылым'), $m($s['cash']))?>
		<?=$row('− '.t::w('Returns', 'Қайтарулар'), $m($s['cash_ret']))?>
		<? if (!empty($s['ret_qr'])): ?><?=$row(t::w('Return', 'Қайтару').': Kaspi QR', $m($s['ret_qr']))?><? endif ?>
		<? if (!empty($s['ret_transfer'])): ?><?=$row(t::w('Return: transfer', 'Қайтару: аударым'), $m($s['ret_transfer']))?><? endif ?>
		<?=$row('+ '.t::w('Cash in', 'Енгізілді'), $m($s['in']))?>
		<?=$row('− '.t::w('Cash out', 'Алынды'), $m($s['out']))?>
		<?=$row(t::w('Expected cash', 'Болуы тиіс'), $m($s['expected']), true)?>
		<? if ($is_z): ?>
			<?=$row(t::w('Counted', 'Санап тапсырылды'), $m($sh['counted_cash']), true)?>
			<?=$row($diff > 0 ? t::w('Difference (surplus)', 'Айырма (артық)') : ($diff < 0 ? t::w('Difference (shortage)', 'Айырма (кем)') : t::w('Difference', 'Айырма')), ($diff > 0 ? '+' : ($diff < 0 ? '−' : '')).$m(abs($diff)), true)?>
		<? endif ?>
		<? if ($moves): ?>
			<?=$sep?>
			<tr><td colspan="2" class="rp_sub"><?=$h(t::w('Cash in/out', 'Ақша енгізу / алу'))?></td></tr>
			<? foreach ($moves as $mv): ?>
				<?=$row(date('H:i', strtotime($mv['ins_dt'])).' '.shl::cat_name($mv['category']).($mv['comment'] !== '' ? ' · '.$mv['comment'] : ''), ($mv['type'] == 'in' ? '+' : '−').$m($mv['amount']))?>
			<? endforeach ?>
		<? endif ?>
		<? if ($is_z && trim((string)$sh['comment']) !== ''): ?>
			<?=$sep?>
			<tr class="tr"><td colspan="2"><?=$h($sh['comment'])?></td></tr>
		<? endif ?>
	</table>

	<? if ($is_z): ?>
		<div class="rc_foot"><?=$h(t::w('Cashier', 'Кассир'))?>: ____________</div>
	<? endif ?>
</div>
<script><? if ($pw == 58): ?>document.body.className += " b58"<? endif ?></script>
